<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyRemedy;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What a way costs, in the words of whoever wrote it down.
 *
 * No book holds it and no engine works it out. It stands beside what the way would bring under its
 * assumptions, and only where both are known in one currency do the ways stand in the order of what is
 * left. A price that no longer holds is shown as an old one and moves nothing.
 */
final readonly class CostOfAWay
{
    public const ONCE = 'once';

    public const MONTHLY = 'month';

    public const EVERY = [self::ONCE, self::MONTHLY];

    public const BASES = ['quoted', 'assumed'];

    /** A price of which nobody said how long it holds is an old one after a year. */
    public const HOLDS_FOR_DAYS = 365;

    /** What a way would leave, as the simulation tells it. */
    private const BRINGS = 'net_profit';

    public function __construct(private AuditLogger $audit, private EntityClock $clock) {}

    /**
     * Writes it down, or takes it back with null.
     *
     * @param  array{amount: string, currency: string, every: string, basis: string, from: string, on: string, holds_until: string|null}|null  $cost
     * @return list<string> what stands in the way
     */
    public function say(StrategyRemedy $remedy, User $by, ?array $cost): array
    {
        return DB::transaction(function () use ($remedy, $by, $cost): array {
            $incident = RemedyDesk::whileOpen($remedy);
            $held = StrategyRemedy::query()->lockForUpdate()->findOrFail($remedy->id);
            $problems = array_values(array_filter([
                $incident === null ? 'incident_is_closed' : null,
                $held->weight === StrategyRemedy::NOTHING ? 'nothing_has_no_cost' : null,
                // Whoever says yes says it to the cost that was asked with it, and the way goes on by that yes.
                self::isAskedWithIt($held) ? 'cost_was_asked_with_it' : null,
                in_array($held->state, [StrategyRemedy::DONE, StrategyRemedy::MEASURED, StrategyRemedy::DROPPED, StrategyRemedy::REFUSED], true) ? 'not_in_this_state' : null,
                $cost !== null && $cost['on'] > $this->today($held) ? 'cost_day_to_come' : null,
            ]));

            if ($problems !== [] || $incident === null) {
                return $problems;
            }

            // What it costs and from where is read beside the way, and not on the trail.
            $was = $held->cost;
            $held->forceFill($cost === null
                ? ['cost' => null, 'cost_by' => null, 'cost_at' => null]
                : ['cost' => ['amount' => Money::of($cost['amount'], $cost['currency'])->toDecimalString()] + $cost, 'cost_by' => $by->id, 'cost_at' => now()])->save();
            IncidentBook::step($incident, $cost === null ? 'remedy_cost_taken_back' : 'remedy_cost_said', ['way' => GuardWords::way($held->way)], $by);
            $this->audit->log('strategy.remedy.cost_said', $held, ['cost' => ['from' => self::onTheTrail($was), 'to' => self::onTheTrail($held->cost)]], [
                'amount_is_another' => $was !== null && $held->cost !== null && [$was['amount'], $was['currency']] !== [$held->cost['amount'], $held->cost['currency']],
            ], actor: $by);
            $remedy->setRawAttributes($held->refresh()->getAttributes(), true);

            return [];
        });
    }

    /** Whether it can be written down or changed while the way stands as it does. */
    public static function isOpen(StrategyRemedy $remedy): bool
    {
        return $remedy->weight !== StrategyRemedy::NOTHING && in_array($remedy->state, [StrategyRemedy::OFFERED, StrategyRemedy::UNDERWAY], true) && ! self::isAskedWithIt($remedy);
    }

    private static function isAskedWithIt(StrategyRemedy $remedy): bool
    {
        return in_array($remedy->state, [StrategyRemedy::WAITING, StrategyRemedy::APPROVED], true) || ($remedy->state === StrategyRemedy::UNDERWAY && $remedy->approval_id !== null);
    }

    /** @return array<string, mixed>|null */
    public function told(StrategyRemedy $remedy, User $reader): ?array
    {
        $cost = $remedy->cost;

        if ($cost === null) {
            return null;
        }

        return [
            'metric' => Metric::ok(self::money($cost)), 'every' => $cost['every'], 'every_said' => Said::of('strategy_guard.cost.every.'.$cost['every']),
            'basis' => $cost['basis'], 'basis_said' => Said::of('strategy_guard.cost.bases.'.$cost['basis']), 'from' => $cost['from'], 'on' => $cost['on'], 'holds_until' => $cost['holds_until'],
            'is_old' => $this->isOld($remedy), 'by' => $remedy->costBy?->name, 'written_at' => $remedy->cost_at?->toIso8601String(),
            'said' => $this->inWords($remedy),
            // What is left of the gain under the assumptions of the way. Known only where both sides are.
            'left' => $this->left($remedy, $reader),
        ];
    }

    /** For whoever is asked for a yes, and for anybody who reads it on its own. */
    public function inWords(StrategyRemedy $remedy): Said
    {
        $cost = $remedy->cost ?? [];
        $end = match (true) {
            $cost['holds_until'] === null => Said::of('strategy_guard.cost.'.($this->isOld($remedy) ? 'no_end_and_old' : 'no_end')),
            $this->isOld($remedy) => Said::of('strategy_guard.cost.held_until', ['day' => $cost['holds_until']]),
            default => Said::of('strategy_guard.cost.holds_until', ['day' => $cost['holds_until']]),
        };

        return Said::of('strategy_guard.cost.said.'.$cost['basis'], [
            'amount' => (string) self::money($cost), 'every' => Said::of('strategy_guard.cost.every.'.$cost['every']),
            'who' => $remedy->costBy === null ? Said::of('strategy_guard.cost.somebody') : $remedy->costBy->name, 'from' => $cost['from'], 'on' => $cost['on'], 'end' => $end,
        ]);
    }

    /**
     * The ways in the order to look at them, and what that order rests on where a cost was written down.
     *
     * Ways with both sides known change places among themselves, the one that leaves most first. Every
     * other one stays where it stood: what is not known is no reason to move it up or down.
     *
     * @param  Collection<int, StrategyRemedy>  $ways  as they were ranked
     * @return array{0: Collection<int, StrategyRemedy>, 1: Said|null}
     */
    public function ordered(Collection $ways, User $reader): array
    {
        $ways = $ways->values();
        $written = $ways->filter(static fn (StrategyRemedy $one): bool => $one->cost !== null);

        if ($written->isEmpty()) {
            return [$ways, null];
        }

        if ($ways->contains(fn (StrategyRemedy $one): bool => $one->cost !== null && $one->simulated !== [] && ! self::maySee($one, $reader))) {
            return [$ways, Said::of('strategy_guard.cost.order.withheld')];
        }

        $left = $written->reject($this->isOld(...))->map(fn (StrategyRemedy $one): ?Money => $this->leaves($one, $reader))->filter();
        $currency = $left->first()?->currency;

        if ($left->count() < 2 || $left->contains(static fn (Money $one): bool => $one->currency !== $currency)) {
            return [$ways, Said::of('strategy_guard.cost.order.not_taken_in')];
        }

        $places = $left->keys()->all();
        $byWhatIsLeft = $left->sort(static fn (Money $one, Money $other): int => $other->compareTo($one))->keys()->all();
        $ordered = $ways->all();

        foreach ($places as $at => $place) {
            $ordered[$place] = $ways[$byWhatIsLeft[$at]];
        }

        return [collect($ordered)->values(), Said::of('strategy_guard.cost.order.taken_in', ['ways' => $left->count()])];
    }

    private function left(StrategyRemedy $remedy, User $reader): Metric
    {
        if ($this->isOld($remedy)) {
            return Metric::unavailable('not_known', self::line('left_old', 'en'), detailAr: self::line('left_old', 'ar'));
        }

        $left = $this->leaves($remedy, $reader);

        return $left === null
            ? Metric::unavailable('not_known', self::line('left_unknown', 'en'), detailAr: self::line('left_unknown', 'ar'))
            : Metric::estimated($left, self::line('left_basis', 'en', self::days($remedy)), basisAr: self::line('left_basis', 'ar', self::days($remedy)));
    }

    /** What the way would bring over the days it was tried on, less what it costs over the same days. */
    private function leaves(StrategyRemedy $remedy, User $reader): ?Money
    {
        $line = collect($remedy->simulated['lines'] ?? [])->firstWhere('figure', self::BRINGS);

        if ($remedy->cost === null || $line === null || ! self::maySee($remedy, $reader)) {
            return null;
        }

        $brings = Metric::fromKept($line['change'])->value;
        $cost = self::money($remedy->cost);

        if (! $brings instanceof Money || $brings->currency !== $cost->currency) {
            return null;
        }

        return $brings->minus($remedy->cost['every'] === self::MONTHLY ? $cost->multipliedBy(12 * self::days($remedy))->dividedBy(365) : $cost)->rounded();
    }

    private static function days(StrategyRemedy $remedy): int
    {
        [$from, $to] = array_map(CarbonImmutable::parse(...), $remedy->simulated['days']);

        return (int) $from->diffInDays($to) + 1;
    }

    private static function maySee(StrategyRemedy $remedy, User $reader): bool
    {
        return array_filter($remedy->simulated['needs'] ?? [], static fn (string $permission): bool => ! CompanyAuthority::holdsForEntity($reader, $permission, (int) $remedy->legal_entity_id)) === [];
    }

    private function isOld(StrategyRemedy $remedy): bool
    {
        $cost = $remedy->cost;

        return $cost !== null && ($cost['holds_until'] ?? CarbonImmutable::parse($cost['on'])->addDays(self::HOLDS_FOR_DAYS)->toDateString()) < $this->today($remedy);
    }

    private function today(StrategyRemedy $remedy): string
    {
        return $this->clock->today(LegalEntity::query()->findOrFail($remedy->legal_entity_id))->toDateString();
    }

    /** @param  array{amount: string, currency: string}  $cost */
    private static function money(array $cost): Money
    {
        return Money::of($cost['amount'], $cost['currency']);
    }

    /**
     * @param  array<string, mixed>|null  $cost
     * @return array<string, mixed>|null
     */
    private static function onTheTrail(?array $cost): ?array
    {
        return $cost === null ? null : Arr::only($cost, ['every', 'basis', 'on', 'holds_until']);
    }

    private static function line(string $key, string $language, ?int $days = null): string
    {
        return Said::of('strategy_guard.cost.'.$key, $days === null ? [] : ['days' => $days])->in($language);
    }
}
