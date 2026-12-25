<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Group;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Feasibility\CapitalOrder;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Contracts\Found;
use App\Domain\Strategy\Contracts\IsFoundBySearch;
use App\Domain\Strategy\Contracts\PortfolioFact;
use App\Domain\Strategy\Contracts\PortfolioRow;
use App\Domain\Strategy\Contracts\PutOff;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Contracts\StandsInThePortfolio;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Contracts\TowerCard;
use App\Domain\Strategy\Contracts\Waiting;
use App\Domain\Strategy\Figures\Figure;
use App\Domain\Strategy\Planning\Needed;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyCapitalOption;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What a company asks capital for, where the center speaks about that company.
 *
 * A record of several companies is not told here: whoever looks at one of them would learn that there is another.
 */
final readonly class GroupInTheCenter implements IsFoundBySearch, SaysWhatWaits, SpeaksInABrief, StandsInThePortfolio, TellsTheTower
{
    public const OPTIONS = '/strategy/capital-options';

    private const MOST = 20;

    public function __construct(private EntityClock $clock, private LegalEntityContext $entities) {}

    public function cards(TowerAsk $ask): array
    {
        $company = $ask->who->company;

        if (! self::maySee($company, $ask->reader)) {
            return [];
        }

        $asked = $this->asked($company);
        $unknown = $asked->filter(static fn (StrategyCapitalOption $one): bool => OptionInFigures::of($one)->need->money() === null)->count();

        return [new TowerCard(
            'group.capital', Said::of('strategy_group.tower.capital'), $unknown > 0 ? TowerCard::WATCH : TowerCard::PLAIN,
            Said::of('strategy_group.tower.'.match (true) {
                $asked->isEmpty() => 'nothing_asked',
                $unknown > 0 => 'asked_and_not_known',
                default => 'asked',
            }, ['count' => $asked->count(), 'unknown' => $unknown]),
            count: $asked->count(), asOf: $this->clock->today($company)->toDateString(), link: self::OPTIONS,
        )];
    }

    public function waiting(LegalEntity $company, User $reader, PutOff $putOff): array
    {
        if (! self::maySee($company, $reader)) {
            return [];
        }

        $decides = CompanyAuthority::holdsForEntity($reader, Permissions::STRATEGY_PREPARE, (int) $company->id);
        $zone = $this->clock->zoneOf($company)['zone'];

        $asked = $this->asked($company)->map(static function (StrategyCapitalOption $one) use ($decides, $zone): Waiting {
            $begins = OptionInFigures::of($one)->beginsIn($one);

            return new Waiting(
                'group.capital_option', (int) $one->id, Said::of('strategy_group.waits.option', ['title' => $one->title]), $one->act === StrategyCapitalOption::STOP ? Severity::MEDIUM : Severity::LOW,
                CarbonImmutable::parse($one->asked_at)->setTimezone($zone)->toDateString(), self::OPTIONS.'/'.$one->id, $begins === null ? null : $begins.'-01', $decides,
            );
        });

        return Waiting::atMost(self::MOST, $asked, $putOff);
    }

    public function find(LegalEntity $company, User $reader, string $words, int $limit): array
    {
        $like = '%'.addcslashes($words, '%_\\').'%';

        return ! self::maySee($company, $reader) ? [] : StrategyCapitalOption::query()->where('legal_entity_id', $company->id)->where('title', 'ilike', $like)->orderByDesc('id')->limit($limit)->get()
            ->map(static fn (StrategyCapitalOption $one): Found => new Found('capital_option', (int) $one->id, $one->title, self::OPTIONS.'/'.$one->id, Said::of('strategy_group.capital.option_states.'.$one->state)))->all();
    }

    public function part(BriefAsk $ask): ?BriefPart
    {
        $company = $ask->who->company;

        if (! self::maySee($company, $ask->reader)) {
            return null;
        }

        $zone = $this->clock->zoneOf($company)['zone'];
        $in = [CarbonImmutable::parse($ask->days->startDate(), $zone)->startOfDay()->utc(), CarbonImmutable::parse($ask->days->endDate(), $zone)->endOfDay()->utc()];
        $rows = StrategyCapitalOption::query()->where('legal_entity_id', $company->id)
            ->where(static fn (Builder $any): Builder => $any->where(static fn (Builder $its): Builder => $its->where('state', StrategyCapitalOption::ASKED)->whereBetween('asked_at', $in))
                // One that is over is not written any more, so the day it was last touched is the day it ended.
                ->orWhere(static fn (Builder $its): Builder => $its->whereIn('state', [StrategyCapitalOption::WENT_AHEAD, StrategyCapitalOption::TURNED_DOWN])->whereBetween('updated_at', $in)))
            ->orderBy('id')->limit($ask->most(self::MOST))->get();

        return $rows->isEmpty() ? null : BriefPart::of('group', Said::of('strategy_group.brief.title'), $rows->map(static fn (StrategyCapitalOption $one): BriefFact => new BriefFact(
            Said::of('strategy_group.brief.'.$one->state, ['title' => $one->title]), Severity::LOW,
            CarbonImmutable::parse($one->state === StrategyCapitalOption::ASKED ? $one->asked_at : $one->updated_at)->setTimezone($zone)->toDateString(), needs: $one->needs, link: self::OPTIONS.'/'.$one->id,
        ))->all());
    }

    public function row(LegalEntity $company, User $reader): PortfolioRow
    {
        // Told by what they hold and never by whether there is something, which would be half of the answer.
        if (! self::maySee($company, $reader)) {
            return new PortfolioRow($company, [], true);
        }

        $today = $this->clock->today($company)->toDateString();
        $asked = $this->asked($company);
        $currencies = $asked->map(static fn (StrategyCapitalOption $one): ?string => isset($one->plan['currency']) ? strtoupper($one->plan['currency']) : $one->currency)->unique()->values();
        $title = Said::of('strategy_group.capital.asked_for');
        $fact = static fn (?Figure $figure, ?Said $why): PortfolioFact => new PortfolioFact('group.capital_asked', $title, $figure, whyNone: $why, asOf: $today, link: self::OPTIONS);

        return new PortfolioRow($company, [
            new PortfolioFact('group.capital_options', Said::of('strategy_group.capital.options_asked'), value: (string) $asked->count(), asOf: $today, link: self::OPTIONS),
            match (true) {
                $asked->isEmpty() => $fact(null, Said::of('strategy_group.tower.nothing_asked')),
                $currencies->count() !== 1 || $currencies[0] === null => $fact(null, Said::of('strategy_group.capital.several_currencies')),
                default => $fact(...$this->together($company, $reader, $asked->keyBy('id'), $currencies[0], $today)),
            },
        ]);
    }

    /**
     * What the options of one company come to, each investment once. It rests on what stands between its own options
     * alone: a figure of this company is no place to learn of another.
     *
     * @param  Collection<int, StrategyCapitalOption>  $asked  by its number
     * @return array{0: Figure|null, 1: Said|null} the sum and what has to be known beside it, or why there is none
     */
    private function together(LegalEntity $company, User $reader, Collection $asked, string $currency, string $today): array
    {
        $ids = $asked->keys()->all();
        $tied = $this->entities->runOverThese($reader, [(int) $company->id], static fn (): TiesOfOptions => TiesOfOptions::around($ids));
        [$counted, $instead] = $tied->once($ids);
        $needs = $asked->map(static fn (StrategyCapitalOption $one): Metric => OptionInFigures::of($one)->need);

        if ($tied->pairAgainst($counted) !== null) {
            return [null, Said::of('strategy_group.capital.not_all_together')];
        }

        foreach ($instead as $id => $twin) {
            // Two amounts for one investment: which of them holds is for whoever wrote them to say.
            if ($needs->has($twin) && $needs[$id]->decimal() !== $needs[$twin]->decimal()) {
                return [null, Said::of('strategy_group.capital.one_with_two_amounts')];
            }
        }

        return [
            new Figure('group.capital_asked', CapitalOrder::together($needs->only($counted)->values()->all(), $currency), DateRange::of($today, $today), needs: [Permissions::STRATEGY_VIEW_FINANCE]),
            $instead === [] ? null : Said::of('strategy_group.capital.counted_once'),
        ];
    }

    private static function maySee(LegalEntity $company, ?User $reader): bool
    {
        return Needed::holds($reader, [Permissions::STRATEGY_VIEW_FINANCE], (int) $company->id);
    }

    /** @return Collection<int, StrategyCapitalOption> */
    private function asked(LegalEntity $company): Collection
    {
        return StrategyCapitalOption::query()->where('legal_entity_id', $company->id)->where('state', StrategyCapitalOption::ASKED)->orderBy('asked_at')->orderBy('id')->get();
    }
}
