<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Group;

use App\Domain\Access\EntityClock;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use App\Models\StrategyCapitalOption;
use App\Models\StrategyGroupView;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Options of several companies as one record holds them: worked out for whoever reads it now, beside what was proposed then. */
final readonly class Comparison
{
    public function __construct(private CapitalBeside $capital, private EntityClock $clock) {}

    /**
     * @param  Collection<int, LegalEntity>  $companies
     * @param  array<string, mixed>  $content  `option_ids` (none for every one that is asked for), `currency`, `available`, `rates_on`, `weights`
     * @return array<string, mixed> as {@see CapitalBeside::weigh()}, with the day of the rates and what could not be weighed any more
     */
    public function worked(Collection $companies, array $content, User $reader): array
    {
        $chosen = $content['option_ids'] ?? [];
        $found = StrategyCapitalOption::query()->with('legalEntity')->whereIn('legal_entity_id', $companies->modelKeys())
            ->when($chosen !== [], static fn ($those) => $those->whereKey($chosen), static fn ($all) => $all->where('state', StrategyCapitalOption::ASKED))
            ->orderBy('id')->limit(CapitalBeside::MOST + 1)->get();
        [$open, $over] = $found->partition(static fn (StrategyCapitalOption $one): bool => in_array($one->state, StrategyCapitalOption::OPEN, true));
        $on = $content['rates_on'] ?? null;
        $on = $on === null ? $companies->map(fn (LegalEntity $one): string => $this->clock->today($one)->toDateString())->min() : $on;

        return [
            ...$this->capital->weigh(
                $open->take(CapitalBeside::MOST), $reader, $content['currency'],
                ($content['available'] ?? null) === null ? null : Money::of($content['available'], $content['currency']), CarbonImmutable::parse($on), ($content['weights'] ?? []) ?: null,
            ),
            'rates_on' => $on, 'over' => $over->values(), 'is_cut' => $open->count() > CapitalBeside::MOST,
        ];
    }

    /**
     * What is proposed, with what each option was when it was. It is kept as it was, whatever changes.
     *
     * @param  Collection<int, LegalEntity>  $companies
     * @return array{0: array<string, mixed>, 1: list<string>} and what its reader has to hold for each of the companies
     */
    public function proposal(StrategyGroupView $record, Collection $companies, User $by): array
    {
        $worked = $this->worked($companies, $record->content, $by);

        return [[
            'at' => now()->utc()->toIso8601ZuluString(), 'by' => (int) $by->id, 'currency' => $record->content['currency'], 'available' => $record->content['available'] ?? null, 'rates_on' => $worked['rates_on'],
            'weights' => ($record->content['weights'] ?? []) ?: CapitalScore::WEIGHTS,
            'order' => array_map(static fn (array $row): array => [
                'option_id' => (int) $row['option']->id, 'company_id' => (int) $row['option']->legal_entity_id, 'version' => $row['option']->version, 'digest' => $row['option']->digest, 'title' => $row['option']->title,
                'state' => $row['laid']->state, 'place' => $row['laid']->place, 'because' => $row['laid']->because,
                'need' => $row['laid']->need->money()?->toDecimalString(), 'score' => $row['score']->value, 'coverage' => $row['score']->coverage,
            ], $worked['rows']),
        ], $worked['needs']];
    }

    /**
     * What is not as it was when it was proposed.
     *
     * @param  array<string, mixed>  $proposal
     * @return list<array{option_id: int, what: string}> `changed`, `over` or `gone`
     */
    public static function since(array $proposal): array
    {
        $now = StrategyCapitalOption::query()->whereKey(array_column($proposal['order'], 'option_id'))->get()->keyBy('id');

        return array_values(array_filter(array_map(static function (array $one) use ($now): ?array {
            $is = $now->get($one['option_id']);
            $what = match (true) {
                $is === null => 'gone',
                ! in_array($is->state, StrategyCapitalOption::OPEN, true) => 'over',
                $is->digest !== $one['digest'] => 'changed',
                default => null,
            };

            return $what === null ? null : ['option_id' => $one['option_id'], 'what' => $what];
        }, $proposal['order'])));
    }
}
