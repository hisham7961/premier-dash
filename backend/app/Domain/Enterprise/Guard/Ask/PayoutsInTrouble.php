<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Guard\Ask;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Treasury\Payout;
use App\Domain\Enterprise\Treasury\Payouts;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/** Money a payer said it sent did not come, came late or came short. What each payout is was concluded by the matching; payouts of one payer are one matter. */
final class PayoutsInTrouble extends OverACompany
{
    protected const USUAL = ['days' => '1', 'urgent_days' => '5', 'at_most' => '5'];

    /** @param  bool  $areShort  those that came short, and else those that did not come */
    public function __construct(string $key, string $right, private readonly bool $areShort, private readonly Payouts $payouts, private readonly EntityClock $clock)
    {
        parent::__construct($key, $right);
    }

    protected function look(LegalEntity $company, DateRange $days, MetricContext $context): array|Unavailable
    {
        $today = $this->clock->today($company)->toDateString();
        $all = $this->payouts->of([(int) $company->id], $days->startDate(), $days->endDate());
        $name = static fn (Payout $one): string => "payout:{$one->source}:{$one->key}";
        $stands = $this->stands();

        // What was not put right stays asked about, however long ago its day was.
        if (($since = $stands->since($days->startDate())) !== null) {
            $had = array_flip(array_map($name, $all));
            $earlier = $this->payouts->of([(int) $company->id], $since, CarbonImmutable::parse($days->startDate())->subDay()->toDateString());
            array_push($all, ...array_filter($earlier, static fn (Payout $one): bool => ! isset($had[$name($one)]) && array_key_exists($name($one), $stands->open)));
            count($earlier) < Payouts::MOST || $this->leftUnknown(...$stands->subjects);
        }

        // One the bank was not read for is not late: nobody can say.
        $its = array_filter($all, fn (Payout $one): bool => $this->areShort ? $one->state === Payout::SHORT : $one->state === Payout::FAILED || ($one->state === Payout::LATE && ($one->late($today) ?? 0) >= (int) $this->at('days')));
        $by = [];

        foreach ($its as $one) {
            $by[$one->source.'|'.($one->settled->expected->money()?->currency ?? '')][] = $one;
        }

        $found = [];

        foreach ($by as $payouts) {
            if (($payouts = $stands->stillToSay($payouts, $name)) === []) {
                continue;
            }

            $first = $payouts[0];
            $late = max(array_map(static fn (Payout $one): int => $one->late($today) ?? 0, $payouts));
            $sum = array_reduce($payouts, fn (?Money $all, Payout $one): ?Money => self::with($all, $this->areShort ? $one->settled->difference->money() : $one->settled->expected->money()));
            $isGrave = ! $this->areShort && ($late >= (int) $this->at('urgent_days') || array_any($payouts, static fn (Payout $one): bool => $one->state === Payout::FAILED));
            $found[] = $this->found($this->areShort ? 'payout_short' : 'payout_late', ['name' => $first->payer, 'n' => count($payouts), 'amount' => $sum === null ? '' : self::amount($sum), 'day' => min(array_filter(array_map(static fn (Payout $one): ?string => $one->due ?? $one->day, $payouts))), 'days' => $late],
                $isGrave ? Insight::URGENT : Insight::NOTABLE, ['days' => $late, 'payouts' => count($payouts), 'amount' => $sum === null ? null : self::amount($sum)], $sum?->amount ?? count($payouts),
                ['/enterprise/treasury', ['view' => 'treasury.payouts']], 'source:'.$first->source, Insight::DOWN,
                happened: array_map(static fn (Payout $one): array => ['id' => $name($one), 'on' => $one->day], $payouts));
        }

        usort($found, static fn (Insight $one, Insight $other): int => $other->weight <=> $one->weight);

        return array_slice($found, 0, (int) $this->at('at_most'));
    }

    private static function with(?Money $all, ?Money $one): ?Money
    {
        $one = $one === null ? null : Money::of(BigDecimal::of($one->amount)->abs(), $one->currency);

        return $all === null || $one === null ? $all ?? $one : $all->plus($one);
    }
}
