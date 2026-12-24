<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Group;

use App\Domain\Access\EntityClock;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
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
     * @param  bool  $amongThem  whether only what stands between these companies counts, and not what else the reader may know of
     * @return array<string, mixed> as {@see CapitalBeside::weigh()}, with the day of the rates and what could not be weighed any more
     */
    public function worked(Collection $companies, array $content, User $reader, bool $amongThem = false): array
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
                $amongThem ? $companies->modelKeys() : null,
            ),
            'rates_on' => $on, 'over' => $over->values(), 'is_cut' => $open->count() > CapitalBeside::MOST,
        ];
    }

    /**
     * What is proposed, with what each option was when it was. It is kept as it was, whatever changes.
     *
     * Everybody who holds the companies of the record reads it, so it rests on what stands between those and on
     * nothing else its writer knows of.
     *
     * @param  Collection<int, LegalEntity>  $companies
     * @return array{0: array<string, mixed>, 1: list<string>} and what its reader has to hold for each of the companies
     */
    public function proposal(StrategyGroupView $record, Collection $companies, User $by): array
    {
        $worked = $this->worked($companies, $record->content, $by, amongThem: true);

        return [[
            'at' => now()->utc()->toIso8601ZuluString(), 'by' => (int) $by->id, 'currency' => $record->content['currency'], 'available' => $record->content['available'] ?? null, 'rates_on' => $worked['rates_on'],
            'weights' => ($record->content['weights'] ?? []) ?: CapitalScore::WEIGHTS,
            'order' => array_map(static fn (array $row): array => [
                'option_id' => (int) $row['option']->id, 'company_id' => (int) $row['option']->legal_entity_id, 'version' => $row['option']->version, 'digest' => $row['option']->digest, 'title' => $row['option']->title,
                'state' => $row['laid']->state, 'place' => $row['laid']->place, 'because' => $row['laid']->because,
                'need' => $row['laid']->need->decimal(), 'score' => $row['score']->value, 'coverage' => $row['score']->coverage,
            ], $worked['rows']),
        ], $worked['needs']];
    }

    /**
     * What is not as it was when it was proposed. The order is worked out again as it was then, over the companies of
     * the record alone, so that what else a reader knows of is not told as a change.
     *
     * @param  Collection<int, LegalEntity>  $companies
     * @param  array<string, mixed>  $content
     * @param  array<string, mixed>  $worked  the order as it comes out now for this reader
     * @return list<array{option_id: int, what: string}> `changed`, `over`, `gone`, `stands_otherwise`, or `new` for one that was not in it
     */
    public function since(Collection $companies, array $content, array $worked, User $reader): array
    {
        $order = $content['proposal']['order'];
        $now = StrategyCapitalOption::query()->whereKey(array_column($order, 'option_id'))->get()->keyBy('id');
        $isAmongThem = array_diff(array_column($worked['outside'], 'company_id'), $companies->modelKeys()) === [];
        $rows = ($isAmongThem ? $worked : $this->worked($companies, $content, $reader, amongThem: true))['rows'];
        // Where the law did not answer it is not known how one stands, which is no change of it.
        $stands = collect($rows)->reject(static fn (array $row): bool => $row['law'] instanceof Said)
            ->mapWithKeys(static fn (array $row): array => [(int) $row['option']->id => $row['laid']->state])->all();
        $found = [];

        foreach ($order as $one) {
            $is = $now->get($one['option_id']);
            $what = match (true) {
                $is === null => 'gone',
                ! in_array($is->state, StrategyCapitalOption::OPEN, true) => 'over',
                $is->digest !== $one['digest'] => 'changed',
                ($stands[$one['option_id']] ?? $one['state']) !== $one['state'] => 'stands_otherwise',
                default => null,
            };
            $what === null || $found[] = ['option_id' => $one['option_id'], 'what' => $what];
        }

        foreach ($rows as $row) {
            in_array((int) $row['option']->id, array_column($order, 'option_id'), true) || $found[] = ['option_id' => (int) $row['option']->id, 'what' => 'new'];
        }

        return $found;
    }
}
