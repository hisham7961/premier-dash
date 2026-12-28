<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Value;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Treasury\InOneCurrency;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use App\Models\EnterpriseImprovement;
use App\Models\EnterpriseValue;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * What the improvements of some companies are worth. The five words stand beside each other and are never added: they are
 * names for the same money at different times. Only what was verified is realised. A sum over companies is the sum of theirs.
 */
final readonly class Ledger
{
    public function __construct(private InOneCurrency $rates) {}

    /**
     * Those that count over some days: whatever is open, and what was finished in them. One that was dropped or is part of
     * another one counts nowhere.
     *
     * @param  list<int>  $companies
     * @return Collection<int, EnterpriseImprovement>
     */
    public function of(array $companies, string $from, string $until): Collection
    {
        return EnterpriseImprovement::query()->whereIn('legal_entity_id', $companies)->where('stage', '<>', EnterpriseImprovement::DROPPED)
            ->where(static fn ($some) => $some->whereNull('ended_at')->orWhereRaw('(ended_at at time zone ?)::date between ? and ?', [BusinessTime::zone(), $from, $until]))
            ->with(['values' => static fn ($some) => $some->whereNull('ended_at'), 'owner', 'assignee'])->orderBy('id')->get();
    }

    /** How many are in the ledger that this reader may not see, so that a sum is not taken for all there is. */
    public function closed(array $companies): int
    {
        return EnterpriseImprovement::query()->whateverItNeeds()->whereIn('legal_entity_id', $companies)->whereNull('ended_at')->count() - EnterpriseImprovement::query()->whereIn('legal_entity_id', $companies)->whereNull('ended_at')->count();
    }

    /**
     * @param  Collection<int, EnterpriseImprovement>  $some
     * @param  array<int, LegalEntity>  $companies
     * @return array<string, Worth> by the word
     */
    public function worth(Collection $some, array $companies, string $currency): array
    {
        $overlaps = Overlaps::among(array_keys($companies));

        return array_combine(EnterpriseValue::KINDS, array_map(fn (string $word): Worth => $this->under($word, $some, $companies, $overlaps, $currency), EnterpriseValue::KINDS));
    }

    /** One amount as it stands, in its own currency: before what it cost. */
    public static function amount(?EnterpriseValue $value): Metric
    {
        return $value === null ? Metric::unavailable(Unavailable::NOBODY_RECORDED_IT) : self::metric($value->kind, BigDecimal::of($value->amount_from), BigDecimal::of($value->amount_to), $value->money());
    }

    /** After what it cost, or why nobody can say. */
    public static function net(?EnterpriseValue $value): Metric
    {
        return $value === null || $value->cost === null ? Metric::unavailable(Unavailable::NOBODY_RECORDED_IT) : self::metric($value->kind, BigDecimal::of($value->amount_from)->minus($value->cost), BigDecimal::of($value->amount_to)->minus($value->cost), $value->money());
    }

    /**
     * @param  Collection<int, EnterpriseImprovement>  $some
     * @param  array<int, LegalEntity>  $companies
     */
    private function under(string $word, Collection $some, array $companies, array $overlaps, string $currency): Worth
    {
        [$amounts, $cost, $costless, $moved, $noRate] = [[], BigDecimal::zero(), 0, 0, false];

        foreach ($some as $one) {
            /** @var EnterpriseValue|null $its */
            $its = $one->values->first(static fn (EnterpriseValue $value): bool => $value->kind === $word);

            if ($its === null) {
                continue;
            }

            $turned = array_map(fn (?string $amount): ?string => $amount === null ? null : $this->turned($companies[(int) $one->legal_entity_id], $amount, $its, $currency), [$its->amount_from, $its->amount_to, $its->cost]);
            $noRate = $noRate || $turned[0] === null || $turned[1] === null || ($its->cost !== null && $turned[2] === null);
            $amounts[(int) $one->id] = [$turned[0] ?? '0', $turned[1] ?? '0'];
            $costless += (int) ($its->cost === null);
            $moved += (int) ($its->moved_at !== null);
            $cost = $cost->plus($turned[2] ?? '0');
        }

        [$low, $high, $cut] = CountedOnce::sum($amounts, $overlaps);

        if ($noRate || $amounts === []) {
            $why = Metric::unavailable($noRate ? Unavailable::MISSING_EXCHANGE_RATE : Unavailable::NOBODY_RECORDED_IT);

            return new Worth($why, $why, $why, count($amounts), $costless, $moved, count($cut));
        }

        return new Worth(self::metric($word, $low, $high, $currency), $costless === count($amounts) ? Metric::unavailable(Unavailable::NOBODY_RECORDED_IT) : Metric::ok(Money::fromDatabase((string) $cost, $currency)),
            $costless > 0 ? Metric::unavailable(Unavailable::WORKED_OUT_FROM_AN_UNKNOWN) : self::metric($word, $low->minus($cost), $high->minus($cost), $currency), count($amounts), $costless, $moved, count($cut));
    }

    private function turned(LegalEntity $company, string $amount, EnterpriseValue $its, string $to): ?string
    {
        $money = $this->rates->of($company, Metric::ok(Money::fromDatabase($amount, $its->money())), $to, $its->until_day->toDateString())['amount']->money();

        return $money === null ? null : (string) $money->amount;
    }

    /** What was measured is a figure, and what was thought or agreed on is an estimate, whoever thought it. */
    private static function metric(string $word, BigDecimal $low, BigDecimal $high, string $currency): Metric
    {
        [$from, $to] = [Money::fromDatabase((string) $low, $currency), Money::fromDatabase((string) $high, $currency)];
        $basis = static fn (string $which, string $locale): string => Said::of('enterprise_assure.basis.'.$which)->in($locale);

        return match (true) {
            ! $low->isEqualTo($high) => Metric::range($from, $to, $basis('range', 'en'), basisAr: $basis('range', 'ar')),
            in_array($word, [EnterpriseValue::MEASURED, EnterpriseValue::VERIFIED], true) => Metric::ok($from),
            default => Metric::estimated($from, $basis('said', 'en'), basisAr: $basis('said', 'ar')),
        };
    }
}
