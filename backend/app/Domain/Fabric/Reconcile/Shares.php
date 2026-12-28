<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

use App\Domain\Fabric\Contracts\Reference;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Models\FabricTie;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * How much of what came belongs to whom, for the ties a person decided and those that share something with one of them.
 * The decision is about the pair. Its amounts are those the facts have now, and are worked out again whenever they are
 * looked at.
 *
 * What one of them took is not there for another: several share a payment, an invoice or a movement where it is their
 * sum, and otherwise nobody knows how much of it is whose.
 */
final class Shares
{
    /** What comes once and may be for several. */
    private const COMES_ONCE = ['charge', 'invoice', 'refund', 'movement'];

    /** Days around those that are looked at in which either side of a decided pair may lie. */
    private const DAYS_AROUND = 180;

    private const NOBODY_KNOWS = ['code' => 'part_not_known'];

    /**
     * @param  list<Side>  $from  all that share it
     * @return list<array{amount: ?string, currency: ?string, to_amount: ?string, to_currency: ?string, rate: ?string, rate_on: ?string}> of each its part, null where it is not known
     */
    public static function of(int $company, array $from, Side $to): array
    {
        if (count($from) === 1) {
            return [self::alone($company, $from[0], $to)];
        }

        $isTheirSum = $to->amount !== null && array_all($from, static fn (Side $one): bool => $one->amount !== null && $one->currency === $to->currency)
            && array_reduce($from, static fn (BigDecimal $sum, Side $one): BigDecimal => $sum->plus((string) $one->amount), BigDecimal::zero())->isEqualTo($to->amount);

        return array_map(static fn (Side $one): array => [
            'amount' => $isTheirSum ? $one->amount : null, 'currency' => $one->currency ?? $to->currency, 'to_amount' => $isTheirSum ? $one->amount : null, 'to_currency' => $to->currency ?? $one->currency, 'rate' => null, 'rate_on' => null,
        ], $from);
    }

    /**
     * What this one would have, beside those that stand. Nothing of what is paid out in full already is there for another.
     *
     * @return array{amount: ?string, currency: ?string, to_amount: ?string, to_currency: ?string, rate: ?string, rate_on: ?string}
     */
    public static function left(int $company, Side $one, Side $other): array
    {
        $beside = self::beside($company, $one->of, $other->of);

        if ($beside->isEmpty()) {
            return self::alone($company, $one, $other);
        }

        if ($other->of->kind === 'payout') {
            $left = self::notPaidOut($one, $beside);
            $left === null || $left->isPositive() || throw new DecisionRefused('pays_another_already', 409);

            return self::partOf(self::alone($company, $one, $other), $left);
        }

        $sides = Sides::read($company, $beside->map(static fn (FabricTie $tie): Reference => $tie->from())->all());
        $share = self::of($company, [$one, ...array_values($sides)], $other)[0];

        if ($share['amount'] === null && $other->amount !== null) {
            $taken = $beside->reduce(static function (BigDecimal $sum, FabricTie $tie) use ($sides): BigDecimal {
                $its = $sides[self::ref($tie->from())]->amount ?? null;
                $part = $tie->to_amount ?? null;

                return $its === null || $part === null ? $sum : $sum->plus(BigDecimal::min(BigDecimal::of($its)->abs(), BigDecimal::of($part)->abs()));
            }, BigDecimal::zero());
            $taken->isLessThan(BigDecimal::of($other->amount)->abs()) || throw new DecisionRefused('pays_another_already', 409);
        }

        return $share;
    }

    /** How many others stand beside a tie on what comes once, or on what is paid out once. */
    public static function countBeside(FabricTie $tie): int
    {
        return self::beside((int) $tie->legal_entity_id, $tie->from(), $tie->to())->count();
    }

    /**
     * After {@see Tying} wrote what the rules found: the amounts of what people decided, and of whatever shares with it.
     *
     * @param  list<int>  $found  ties a rule finds as well, whose amounts it has worked out
     * @return int how many are others now
     */
    public static function again(int $company, Span $days, array $found): int
    {
        [$since, $until] = [$days->from->subDays(self::DAYS_AROUND)->toDateString(), $days->to->addDays(self::DAYS_AROUND)->toDateString()];
        $held = self::standing($company)->whereNotNull('decided_by')->whereIn('state', [FabricTie::TIED, FabricTie::PROPOSED])
            ->where(static fn (Builder $either) => $either->whereBetween('from_day', [$since, $until])->orWhereBetween('to_day', [$since, $until]))->orderBy('id')->get()->toBase();
        $changed = 0;

        foreach ($held->chunk(200) as $some) {
            $sides = Sides::read($company, [...$some->map(static fn (FabricTie $one): Reference => $one->from())->all(), ...$some->map(static fn (FabricTie $one): Reference => $one->to())->all()]);
            $done = [];

            foreach ($some as $tie) {
                [$one, $other] = [$sides[self::ref($tie->from())] ?? null, $sides[self::ref($tie->to())] ?? null];

                if ($one === null || $other === null || isset($done[$tie->id])) {
                    continue;
                }

                $beside = self::beside($company, $one->of, $other->of);

                if ($other->of->kind === 'payout' || $beside->isEmpty()) {
                    if (! in_array((int) $tie->id, $found, true)) {
                        $changed += self::keep($tie, $one, $other, self::partOf(self::alone($company, $one, $other), $beside->isEmpty() ? null : self::notPaidOut($one, $beside)));
                    }

                    continue;
                }

                $theirs = Sides::read($company, $beside->map(static fn (FabricTie $by): Reference => $by->from())->all());
                $all = [[$tie, $one], ...$beside->filter(static fn (FabricTie $by): bool => isset($theirs[self::ref($by->from())]))->map(static fn (FabricTie $by): array => [$by, $theirs[self::ref($by->from())]])->values()->all()];

                foreach (self::of($company, array_column($all, 1), $other) as $at => $share) {
                    // One that still waits for a yes takes nothing from those that stand.
                    if ($at === 0 || $tie->state === FabricTie::TIED) {
                        $changed += self::keep($all[$at][0], $all[$at][1], $other, $share);
                        $done[$all[$at][0]->id] = true;
                    }
                }
            }
        }

        return $changed;
    }

    /** @return array{amount: ?string, currency: ?string, to_amount: ?string, to_currency: ?string, rate: ?string, rate_on: ?string} */
    private static function alone(int $company, Side $one, Side $other): array
    {
        $told = ['currency' => $one->currency ?? $other->currency, 'to_currency' => $other->currency ?? $one->currency, 'rate' => null, 'rate_on' => null];

        if ($other->of->kind === 'payout') {
            return ['amount' => self::signed($one, $one->amount), 'to_amount' => self::signed($one, $one->net ?? ($one->of->kind === 'charge' ? null : $one->amount))] + $told;
        }

        if ($one->currency === null || $other->currency === null || $one->currency === $other->currency || $one->amount === null || $other->amount === null) {
            // Over what came, and not over what should have come: the difference is what the case is about.
            $isOneMoney = $one->currency === $other->currency && in_array($other->of->kind, self::COMES_ONCE, true);

            return ['amount' => self::signed($one, $isOneMoney ? ($other->amount ?? $one->amount) : $one->amount), 'to_amount' => $other->amount] + $told;
        }

        [$due, $came] = [BigDecimal::of($one->amount), BigDecimal::of($other->amount)];
        $rate = null;

        if ($other->original !== null && $other->originalCurrency === $one->currency) {
            $due = BigDecimal::of($other->original)->abs()->multipliedBy($due->getSign());
        } elseif (! $due->isZero() && ($published = RateOfTheDay::on($company, $one->currency, $other->currency, $other->day)) !== null) {
            $isNear = $came->dividedBy($due, 12, RoundingMode::HalfUp)->dividedBy($published, 12, RoundingMode::HalfUp)->minus(1)->abs()->isLessThanOrEqualTo(RateOfTheDay::NEAR);
            $due = $isNear ? $due : $came->dividedBy($published, 6, RoundingMode::HalfUp);
        } else {
            // Neither says how much it is of the other, and what came does not prove it.
            return ['amount' => null, 'to_amount' => $other->amount] + $told;
        }

        $rate = $due->isZero() ? null : $came->dividedBy($due, 12, RoundingMode::HalfUp);
        $isRate = $rate !== null && $rate->isPositive();

        return ['amount' => self::signed($one, (string) $due->toScale(6, RoundingMode::HalfUp)), 'to_amount' => $other->amount, 'rate' => $isRate ? (string) $rate : null, 'rate_on' => $isRate ? $other->day : null] + $told;
    }

    /**
     * @param  array{amount: ?string, currency: ?string, to_amount: ?string, to_currency: ?string, rate: ?string, rate_on: ?string}  $whole
     * @return array{amount: ?string, currency: ?string, to_amount: ?string, to_currency: ?string, rate: ?string, rate_on: ?string}
     */
    private static function partOf(array $whole, ?BigDecimal $left): array
    {
        return $left === null ? $whole : ['amount' => $left->isPositive() ? (string) $left->toScale(6) : null, 'to_amount' => null] + $whole;
    }

    /** @param  Collection<int, FabricTie>  $beside */
    private static function notPaidOut(Side $one, Collection $beside): ?BigDecimal
    {
        return $one->amount === null || $beside->contains(static fn (FabricTie $by): bool => $by->amount === null) ? null
            : $beside->reduce(static fn (BigDecimal $left, FabricTie $by): BigDecimal => $left->minus(BigDecimal::of((string) $by->amount)->abs()), BigDecimal::of($one->amount)->abs());
    }

    /** @return Collection<int, FabricTie> what else is tied to what comes once, or is paid out by which other payout */
    private static function beside(int $company, Reference $from, Reference $to): Collection
    {
        $side = $to->kind === 'payout' ? ['from', $from, 'to', $to] : ['to', $to, 'from', $from];

        if ($to->kind !== 'payout' && ! in_array($to->kind, self::COMES_ONCE, true)) {
            return collect();
        }

        [$here, $it, $there, $other] = $side;

        return self::standing($company)->where('state', FabricTie::TIED)->where($here.'_kind', $it->kind)->where($here.'_origin', $it->origin)->where($here.'_key', $it->key)->where($there.'_kind', $other->kind)
            ->where(static fn (Builder $not) => $not->where($there.'_origin', '<>', $other->origin)->orWhere($there.'_key', '<>', $other->key))->orderBy('id')->get()->toBase();
    }

    /** @return Builder<FabricTie> */
    private static function standing(int $company): Builder
    {
        return FabricTie::query()->where('legal_entity_id', $company)->whereNull('valid_to');
    }

    /** @param  array{amount: ?string, currency: ?string, to_amount: ?string, to_currency: ?string, rate: ?string, rate_on: ?string}  $share */
    private static function keep(FabricTie $tie, Side $one, Side $other, array $share): int
    {
        $against = array_values(array_filter($tie->against ?? [], static fn (array|string $said): bool => $said !== self::NOBODY_KNOWS));
        $tie->fill($share + ['from_day' => $one->day, 'to_day' => $other->day, 'against' => $share['amount'] === null && $one->amount !== null && $other->amount !== null ? [...$against, self::NOBODY_KNOWS] : $against]);

        return $tie->isDirty() && $tie->save() ? 1 : 0;
    }

    private static function signed(Side $one, ?string $amount): ?string
    {
        return $amount !== null && in_array($one->of->kind, ['refund', 'dispute'], true) ? (string) BigDecimal::of($amount)->abs()->negated() : $amount;
    }

    private static function ref(Reference $one): string
    {
        return "{$one->kind}|{$one->origin}|{$one->key}";
    }
}
