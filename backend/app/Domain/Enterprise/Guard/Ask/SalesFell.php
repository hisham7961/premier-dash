<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Guard\Ask;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Marketing\CountriesSoldTo;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\Seasons\Season;
use App\Domain\Intelligence\Seasons\Seasons;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * The stores sold less in the last week than they do on such days. A day is held against the same days of the week
 * before it, and a day of a season only against other days of that season: a quiet week after a feast is no fall,
 * and a feast is no rise.
 */
final class SalesFell extends OverACompany
{
    protected const USUAL = ['percent' => '25', 'urgent' => '50', 'orders' => '20'];

    protected const SCALES = ['percent'];

    private const WEEK = 7;

    /** So far back it is looked for what is usual. */
    private const USUAL_OVER = 63;

    /** The week that is judged and the nearer half of those before it: with these the middle of all nine is right. */
    public const RESTS_ON = 42;

    /** Fewer days of the last week that can be judged say nothing about it. */
    private const DAYS_LEAST = 4;

    private const ALIKE = 3;

    private const OF_A_SEASON = 6;

    public function __construct(string $key, string $right, private readonly FigureNow $figures)
    {
        parent::__construct($key, $right);
    }

    protected function look(LegalEntity $company, DateRange $days, MetricContext $context): array|Unavailable
    {
        $last = CarbonImmutable::parse($days->endDate());
        [$first, $from] = [$last->subDays(self::WEEK - 1), $last->subDays(self::WEEK - 1 + self::USUAL_OVER)];
        $currency = FigureNow::currencyOf($company);
        $rows = $this->figures->run((int) $company->id, ['metrics' => ['store_sales_net', 'store_orders_placed'], 'grain' => 'day', 'limit' => 200, 'totals' => false], $from->toDateString(), $last->toDateString(), $currency)->rows;
        [$sold, $orders] = [[], []];

        foreach ($rows as $row) {
            $day = substr((string) $row->bucket, 0, 10);
            $sold[$day] = self::number($row->metrics['store_sales_net'] ?? null);
            $orders[$day] = (int) (string) (self::number($row->metrics['store_orders_placed'] ?? null) ?? 0);
        }

        if ($sold === []) {
            return self::cannot('no_orders');
        }

        // A sum in a currency without a rate is no nought.
        if (array_any($sold, static fn (?BigDecimal $one): bool => $one === null)) {
            return self::cannot('no_rate');
        }

        $began = min(array_keys(array_filter($orders)) ?: [$last->toDateString()]);
        $seasons = Seasons::between($from->toDateString(), $last->toDateString(), CountriesSoldTo::in([(int) $company->id]));
        $kind = static fn (string $day): string => implode(',', array_map(static fn (Season $one): string => $one->key, array_filter($seasons, static fn (Season $one): bool => $one->has($day))));
        $before = [];

        for ($day = $from; $day->lessThan($first); $day = $day->addDay()) {
            $its = $day->toDateString();
            // Before the first order there was no usual, and not a day of nothing.
            $its < $began || $before[$kind($its)][] = [$day->dayOfWeek, $sold[$its] ?? BigDecimal::zero()];
        }

        [$is, $usual, $judged, $feasts] = [BigDecimal::zero(), BigDecimal::zero(), 0, []];

        for ($day = $first; $day->lessThanOrEqualTo($last); $day = $day->addDay()) {
            $its = $day->toDateString();
            $all = $before[$kind($its)] ?? [];
            $alike = array_column(array_filter($all, static fn (array $one): bool => $one[0] === $day->dayOfWeek), 1);
            $alike = count($alike) >= self::ALIKE ? $alike : ($kind($its) !== '' && count($all) >= self::OF_A_SEASON ? array_column($all, 1) : []);

            if ($alike === []) {
                $feasts[] = $its;

                continue;
            }

            $judged++;
            $is = $is->plus($sold[$its] ?? BigDecimal::zero());
            $usual = $usual->plus(self::middle($alike));
        }

        $many = array_sum(array_filter($orders, static fn (string $day): bool => $day >= $from->toDateString(), ARRAY_FILTER_USE_KEY));

        if ($judged < self::DAYS_LEAST) {
            return self::cannot(array_filter($feasts, static fn (string $one): bool => $kind($one) !== '') !== [] ? 'only_feast_days' : 'too_short', ['n' => self::DAYS_LEAST, 'weeks' => self::ALIKE]);
        }

        if ($many < (int) $this->at('orders')) {
            return self::cannot('too_few', ['n' => $this->at('orders')]);
        }

        $by = self::percent($usual, $is);

        if ($by === null || $by->negated()->isLessThan($this->at('percent'))) {
            return [];
        }

        $told = static fn (BigDecimal $one): string => self::amount(Money::of($one, $currency));

        return [$this->found('sales', ['percent' => self::short($by->abs()), 'is' => $told($is), 'usual' => $told($usual), 'n' => $judged, 'weeks' => intdiv(self::USUAL_OVER, 7)], $this->isGrave($by), ['change_percent' => (string) $by, 'now' => $told($is), 'usual' => $told($usual), 'days_judged' => $judged, 'orders' => $many],
            $usual->minus($is), ['/enterprise/commerce', ['view' => 'commerce.selling']], null, Insight::DOWN, $feasts === [] ? [] : [self::say('else.days_left_out', ['n' => count($feasts)])], DateRange::of($first->toDateString(), $last->toDateString()))];
    }

    /** @param  non-empty-list<BigDecimal>  $all */
    private static function middle(array $all): BigDecimal
    {
        usort($all, static fn (BigDecimal $one, BigDecimal $other): int => $one->compareTo($other));
        $half = intdiv(count($all), 2);

        return count($all) % 2 === 1 ? $all[$half] : $all[$half - 1]->plus($all[$half])->dividedBy(2, 6, RoundingMode::HalfUp);
    }
}
