<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Group;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Feasibility\CapitalAsk;
use App\Domain\Intelligence\Feasibility\CapitalOrder;
use App\Domain\Intelligence\Feasibility\LaidCapital;
use App\Domain\Intelligence\ShareOfTotal;
use App\Domain\Money\Money;
use App\Domain\Strategy\Center\CompaniesInReach;
use App\Domain\Strategy\Center\InTurn;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Ports\ReadsTheLaw;
use App\Domain\Strategy\Said;
use App\Models\StrategyCapitalOption;
use App\Models\StrategyCapitalTie;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Options of several companies weighed by the same criteria and laid in an order: what waits for what, what
 * stands in the way of what, what is one investment written down twice, and how far a sum somebody named goes.
 *
 * A proposal with its reasons. It is worked out again each time it is read, for whoever reads it, and moves nothing.
 */
final readonly class CapitalBeside
{
    public const MOST = 60;

    public function __construct(private CapitalOrder $order, private ReadsTheLaw $law, private InTurn $inTurn, private LegalEntityContext $entities, private StrategySwitch $switch) {}

    /**
     * @param  Collection<int, StrategyCapitalOption>  $options  read by the reader
     * @param  array<string, string>|null  $weights
     * @return array{rows: list<array<string, mixed>>, ties: Collection<int, StrategyCapitalTie>, outside: array<int, array<string, mixed>>, may_be: list<array<string, mixed>>, taken: Metric, spread: array<string, list<array<string, mixed>>>, needs: list<string>}
     */
    public function weigh(Collection $options, User $reader, string $currency, ?Money $available, CarbonImmutable $ratesOn, ?array $weights = null): array
    {
        $options = $options->keyBy('id');
        $ids = $options->keys()->map(intval(...))->all();
        [$ties, $outside] = $this->ties($ids, $reader);
        $ahead = static fn (int $id): array => $ties->filter(static fn (StrategyCapitalTie $one): bool => $one->kind === StrategyCapitalTie::DEPENDS_ON && (int) $one->option_id === $id)
            // What went ahead is there already, and nothing waits for it any more.
            ->reject(static fn (StrategyCapitalTie $one): bool => $one->other_state === StrategyCapitalOption::WENT_AHEAD)
            ->map(static fn (StrategyCapitalTie $one): int => (int) $one->other_option_id)->values()->all();
        $beside = static fn (int $id, array $kinds): array => $ties->filter(static fn (StrategyCapitalTie $one): bool => in_array($one->kind, $kinds, true) && in_array($id, [(int) $one->option_id, (int) $one->other_option_id], true))
            ->map(static fn (StrategyCapitalTie $one): int => (int) $one->option_id === $id ? (int) $one->other_option_id : (int) $one->option_id)->values()->all();
        $in = $law = $scores = $asks = [];

        foreach ($options as $id => $option) {
            $in[$id] = OptionInFigures::of($option);
            $law[$id] = $this->lawOf($option, $reader);
            $scores[$id] = CapitalScore::of($option, $in[$id], $law[$id], $weights);
            $asks[] = new CapitalAsk(
                $id, $in[$id]->need, $in[$id]->most, CompanyAuthority::companiesBehind((int) $option->legal_entity_id)[0] ?? null, $scores[$id]->value, $in[$id]->beginsIn($option),
                $ahead($id), $beside($id, [StrategyCapitalTie::CONFLICTS, StrategyCapitalTie::INSTEAD]), $beside($id, [StrategyCapitalTie::SAME]), $law[$id] instanceof LegalStanding && $law[$id]->state === LegalStanding::BLOCKED,
            );
        }

        $laid = $this->order->lay($asks, $currency, $available, $ratesOn);
        $fit = array_values(array_filter($laid, static fn (LaidCapital $one): bool => $one->state === LaidCapital::FITS));

        return [
            'rows' => array_map(static fn (LaidCapital $one): array => ['option' => $options[$one->key], 'in' => $in[$one->key], 'law' => $law[$one->key], 'score' => $scores[$one->key], 'laid' => $one], $laid),
            'ties' => $ties, 'outside' => $outside, 'may_be' => self::mayBe($options, $ties),
            'taken' => $taken = CapitalOrder::together(array_map(static fn (LaidCapital $one) => $one->need, $fit), $currency),
            'spread' => self::spread($fit, $options, $currency, $taken),
            'needs' => [
                Permissions::STRATEGY_VIEW_FINANCE,
                ...(array_filter($law, static fn (LegalStanding|Said|null $one): bool => $one instanceof LegalStanding && ! in_array($one->state, [LegalStanding::NOT_PERMITTED, LegalStanding::OFF], true)) === [] ? [] : [Permissions::LEGAL_VIEW]),
            ],
        ];
    }

    /**
     * The ties of these options, also those that lead to an option of a company that was not chosen but may be
     * known. One that leads to a company the reader may not know of is not told, not even as one that is missing.
     *
     * @param  list<int>  $ids
     * @return array{0: Collection<int, StrategyCapitalTie>, 1: array<int, array<string, mixed>>}
     */
    private function ties(array $ids, User $reader): array
    {
        if ($ids === []) {
            return [collect(), []];
        }

        return $this->entities->runOverThese($reader, $this->allOfTheirs($reader), static function () use ($ids): array {
            $ties = StrategyCapitalTie::query()->whereNull('ended_at')
                ->where(static fn ($any) => $any->whereIn('option_id', $ids)->orWhereIn('other_option_id', $ids))->orderBy('id')->get();
            $ends = StrategyCapitalOption::query()->whereKey($ties->pluck('option_id')->merge($ties->pluck('other_option_id'))->unique())->get()->keyBy('id');
            $ties->each(static fn (StrategyCapitalTie $one) => $one->setAttribute('other_state', $ends[$one->other_option_id]->state));

            return [$ties, $ends->except($ids)->map(static fn (StrategyCapitalOption $one): array => [
                'id' => (int) $one->id, 'company_id' => (int) $one->legal_entity_id, 'title' => $one->title, 'state' => $one->state,
            ])->all()];
        });
    }

    /** @return list<int> every company this person could have chosen */
    private function allOfTheirs(User $reader): array
    {
        return array_values(array_filter(
            $this->switch->among(CompaniesInReach::of($reader)),
            static fn (int $id): bool => CompanyAuthority::holdsForEntity($reader, Permissions::STRATEGY_VIEW_PORTFOLIO, $id) && CompanyAuthority::holdsForEntity($reader, Permissions::REPORTS_VIEW_COMBINED, $id),
        ));
    }

    /** Null where the option names no country, and a sentence where the law did not answer. */
    private function lawOf(StrategyCapitalOption $option, User $reader): LegalStanding|Said|null
    {
        $company = $option->legalEntity;

        return $option->country === null ? null : $this->inTurn->orElse(
            $company, $reader, fn (): LegalStanding => $this->law->standing($company, $option->country, $option->activity), static fn (): Said => Said::of('strategy_group.did_not_answer'),
        );
    }

    /**
     * Pairs that look like one investment or like two that undo each other, for a person to say which. Nothing is
     * concluded from them.
     *
     * @param  Collection<int, StrategyCapitalOption>  $options
     * @param  Collection<int, StrategyCapitalTie>  $ties
     * @return list<array{kind: string, option_ids: array{0: int, 1: int}, said: Said}>
     */
    private static function mayBe(Collection $options, Collection $ties): array
    {
        $said = $ties->map(static fn (StrategyCapitalTie $one): string => min($one->option_id, $one->other_option_id).'-'.max($one->option_id, $one->other_option_id))->flip();
        $all = $options->sortKeys()->values()->all();
        $found = [];

        foreach ($all as $at => $one) {
            foreach (array_slice($all, $at + 1) as $other) {
                if ($one->country === null || $one->country !== $other->country || isset($said[$one->id.'-'.$other->id])) {
                    continue;
                }

                $isOneThing = $one->activity !== null && $other->activity !== null ? WhereItStands::fold($one->activity) === WhereItStands::fold($other->activity) : $one->subject === $other->subject;
                $stops = ($one->act === StrategyCapitalOption::STOP) !== ($other->act === StrategyCapitalOption::STOP);

                if ($isOneThing) {
                    $kind = $stops ? 'undoes' : 'one_investment';
                    $found[] = ['kind' => $kind, 'option_ids' => [(int) $one->id, (int) $other->id], 'said' => Said::of('strategy_group.capital.may_be.'.$kind)];
                }
            }
        }

        return $found;
    }

    /**
     * On what the capital that fits would rest: which company, which country, which kind of step.
     *
     * @param  list<LaidCapital>  $fit
     * @param  Collection<int, StrategyCapitalOption>  $options
     * @return array<string, list<array<string, mixed>>>
     */
    private static function spread(array $fit, Collection $options, string $currency, Metric $taken): array
    {
        $spread = [];

        foreach (['company' => 'legal_entity_id', 'country' => 'country', 'act' => 'act'] as $by => $column) {
            $spread[$by] = collect($fit)->groupBy(static fn (LaidCapital $one): string => (string) ($options[$one->key]->{$column} ?? ''))
                ->map(static function (Collection $its, string|int $key) use ($currency, $taken): array {
                    $amount = CapitalOrder::together($its->map(static fn (LaidCapital $one) => $one->need)->values()->all(), $currency);

                    return ['key' => $key === '' ? null : (string) $key, 'option_ids' => $its->pluck('key')->all(), 'amount' => $amount, 'share' => ShareOfTotal::of($amount, $taken)];
                })->sortKeys()->values()->all();
        }

        return $spread;
    }
}
