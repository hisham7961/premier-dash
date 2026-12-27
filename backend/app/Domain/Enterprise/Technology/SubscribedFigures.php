<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Intelligence\Economics\UnitEconomics;
use App\Domain\Intelligence\Technology\Moved;
use App\Domain\Intelligence\Technology\Recurring;
use App\Domain\Intelligence\Technology\Subscribed;
use App\Domain\Intelligence\Told\Reach;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
use App\Domain\Money\Money;
use App\Domain\Support\ReadOnce;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * What is subscribed to one company by the month, who subscribes, and how both moved in some days: figures with what is
 * not known of each. A day is one of the company's own clock.
 */
final readonly class SubscribedFigures
{
    public function __construct(private DayRates $exchange, private EntityClock $clock, private SaysHowFarItIsRead $read) {}

    /** The currency they are told in: the one asked for, or the one all prices are in, or that of the company. */
    public function currency(LegalEntity $company, ?string $asked): string
    {
        $theirs = $asked === null ? Subscriptions::currencies(Subscriptions::of((int) $company->id)) : [];

        return $asked ?? (count($theirs) === 1 ? $theirs[0] : FigureNow::currencyOf($company));
    }

    /** The first moment of a day of the company. */
    public function dawn(LegalEntity $company, string $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day, $this->zone($company))->utc();
    }

    public function zone(LegalEntity $company): string
    {
        return $this->clock->zoneOf($company)['zone'];
    }

    /** What was, just before the first of these days, and is after the last of them or now. */
    public function moved(LegalEntity $company, DateRange $days, string $currency, ?int $project = null): ?Moved
    {
        $all = Subscriptions::of((int) $company->id);

        return $all === [] ? null : ReadOnce::of("how what {$company->id} is subscribed went {$days->key()} {$currency} {$project}", fn (): Moved => Recurring::between($all, $this->dawn($company, $days->startDate()), $this->close($company, $days->endDate()),
            $this->exchange->rates($company, Subscriptions::currencies($all), $currency, min($days->endDate(), now()->toDateString())), $project));
    }

    /**
     * @return array{monthly: Metric, yearly: Metric, subscribers: Metric, subscriptions: Metric, per_subscriber: Metric, trials: Metric, churn: Metric, kept: Metric, kept_with_more: Metric}
     */
    public function figures(LegalEntity $company, DateRange $days, string $currency, ?int $project = null): array
    {
        $moved = $this->moved($company, $days, $currency, $project);

        if ($moved === null) {
            return array_fill_keys(['monthly', 'yearly', 'subscribers', 'subscriptions', 'per_subscriber', 'trials', 'churn', 'kept', 'kept_with_more'], Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT));
        }

        $monthly = $this->amount($moved->closing, $currency, $moved, $moved->counts['closing']);
        $subscribers = self::people($moved->people['closing'], $moved);
        $before = $this->whyNotBefore($company, $days);
        // Where a rate is missing the amounts are short, and a share of them would be one of something else.
        $share = static fn (?BigDecimal $share, ?BigDecimal $atMost): Metric => Unit::on($before ?? match (true) {
            $share === null => Metric::unavailable(Unavailable::NO_ACTIVITY),
            $moved->unknown['unturned'] > 0 => Metric::missingAs($monthly),
            default => self::between($share, $atMost, $moved, static fn (Metric $its): Metric => $its->asSureAs($monthly)),
        }, Unit::PERCENT);

        return [
            'monthly' => $monthly, 'yearly' => $monthly->money() === null ? $monthly : Metric::ok($monthly->money()->multipliedBy(12))->asSureAs($monthly),
            'subscribers' => $subscribers, 'subscriptions' => Metric::ok($moved->counts['closing'] + $moved->unknown['unpriced']), 'per_subscriber' => $this->perSubscriber($moved, $monthly, $subscribers),
            'trials' => Metric::ok($moved->counts['trials']),
            'churn' => Unit::on($before ?? ($moved->churn() === null ? Metric::missing(Unavailable::NO_ACTIVITY, __('enterprise_tech.nobody_at_first', locale: 'en'), __('enterprise_tech.nobody_at_first', locale: 'ar')) : self::between($moved->churn(), $moved->churn(true), $moved, static fn (Metric $its): Metric => self::inferred($its, $moved))), Unit::PERCENT),
            'kept' => $share($moved->keptOfRevenue(), $moved->keptOfRevenue(true)), 'kept_with_more' => $share($moved->keptWithMore(), $moved->keptWithMore(true)),
        ];
    }

    /** Whoever subscribes at a price nobody tells is in neither the amount nor the number it is divided by. */
    private function perSubscriber(Moved $moved, Metric $monthly, Metric $subscribers): Metric
    {
        $isWhole = $moved->priced['people'] === $moved->people['closing'] || $monthly->money() === null;

        return $isWhole ? UnitEconomics::perOne($monthly, $subscribers)
            : UnitEconomics::perOne(Metric::ok(Money::of($moved->priced['amount'], $monthly->money()->currency))->asSureAs($monthly), Metric::ok($moved->priced['people'])->asSureAs($subscribers));
    }

    /** How many of those who were there are gone, or what they still pay: one number, or two ends where nobody tells of some of them any more. */
    public static function between(BigDecimal|int $one, BigDecimal|int $other, Moved $moved, ?callable $as = null): Metric
    {
        [$en, $ar] = self::said('no_longer_told', ['n' => max($moved->unclear, $moved->counts['unclear'])]);

        return BigDecimal::of($one)->isEqualTo($other) ? ($as === null ? Metric::ok($one) : $as(Metric::ok($one))) : Metric::range($one, $other, $en, basisAr: $ar);
    }

    /** @return array<string, ?string> what one of each currency of the prices is worth today */
    public function ratesToday(LegalEntity $company, string $currency): array
    {
        return $this->exchange->rates($company, Subscriptions::currencies(Subscriptions::of((int) $company->id)), $currency, now()->toDateString());
    }

    /** An amount of what is subscribed, no surer than what was told of it. */
    public function amount(BigDecimal $amount, string $currency, Moved $moved, int $priced): Metric
    {
        if ($moved->unknown['unturned'] > 0) {
            return Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE);
        }

        if ($moved->unknown['unpriced'] === 0) {
            return self::inferred(Metric::ok(Money::of($amount, $currency)), $moved);
        }

        [$en, $ar] = self::said('without_a_price', ['n' => $moved->unknown['unpriced']]);

        return $priced === 0 ? Metric::missing(Unavailable::RECURRING_AMOUNT_NOT_RECORDED, $en, $ar) : Metric::ok(Money::of($amount, $currency))->doubted($en, $ar);
    }

    /** Why nothing is told of how it stood before these days, or null where it is known. */
    public function whyNotBefore(LegalEntity $company, DateRange $days): ?Metric
    {
        $reach = array_filter($this->read->of([(int) $company->id], 'subscriptions'), static fn (Reach $one): bool => $one->company === (int) $company->id && ! $one->isNothingYet());
        $since = $reach === [] ? null : max(array_map(static fn (Reach $one): string => $one->from, $reach));

        return $since === null || $since < $days->startDate() ? null : Metric::missing(Unavailable::BEFORE_COVERAGE, ...self::said('told_since', ['day' => $since]));
    }

    /** The moment these days are over, or now where they are not. */
    public function close(LegalEntity $company, string $lastDay): CarbonImmutable
    {
        return $this->dawn($company, CarbonImmutable::parse($lastDay)->addDay()->toDateString())->min(CarbonImmutable::now('UTC'));
    }

    /**
     * What becomes due to be renewed after a day.
     *
     * @return list<array{at: CarbonImmutable, one: Subscribed}> the first first
     */
    public function renewals(LegalEntity $company, int $days, ?int $project = null): array
    {
        $from = CarbonImmutable::now('UTC');
        $until = $from->addDays($days);
        $found = [];

        foreach (Subscriptions::of((int) $company->id) as $one) {
            $last = array_last($one->states);

            if ($one->renews !== null && $one->renews >= $from && $one->renews < $until && in_array($last->state, ['active', 'overdue'], true) && ($project === null || $last->project === $project)) {
                $found[] = ['at' => $one->renews, 'one' => $one];
            }
        }

        usort($found, static fn (array $a, array $b): int => $a['at'] <=> $b['at']);

        return $found;
    }

    private static function people(int $people, Moved $moved): Metric
    {
        return $moved->unknown['nameless'] === 0 ? Metric::ok($people) : Metric::ok($people)->doubted(...self::said('without_a_name', ['n' => $moved->unknown['nameless']]));
    }

    private static function inferred(Metric $figure, Moved $moved): Metric
    {
        return $moved->unknown['inferred'] === 0 ? $figure : $figure->doubted(...self::said('from_dates', ['n' => $moved->unknown['inferred']]));
    }

    /**
     * @param  array<string, int|string>  $with
     * @return array{0: string, 1: string}
     */
    private static function said(string $what, array $with): array
    {
        return [(string) __('enterprise_tech.untold.'.$what, $with, 'en'), (string) __('enterprise_tech.untold.'.$what, $with, 'ar')];
    }
}
