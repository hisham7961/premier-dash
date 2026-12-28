<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Told\Telling;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Legal\EntityBooks;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Customers by the month they began, and what they ordered since. A customer is the sealed mark a shop's orders carry: it
 * is counted here and never leaves this class. What was before the first day read is not known, so whoever is seen in
 * that month may have begun long before, and that month begins no row.
 */
final readonly class CustomersBegan
{
    /** Fewer people than these and a row could be read as one of them. */
    public const LEAST = 20;

    /** The months a row is followed for, and the rows that are told. */
    public const MONTHS = 12;

    public function __construct(private CurrencyConverter $rates) {}

    /**
     * @return array{rows: list<array{began: string, number: int, value: list<Metric>, again: Metric}>, few: int, since: ?string, monthly: Metric, first: Metric, people: int, who: array{new: int, again: int, unknown: int, unnamed: int}} where `who` is who bought in the chosen days: for the first time, again, nobody can say, or without a mark
     */
    public function of(AdFigures $figures, string $today): array
    {
        $telling = Telling::of(ToldSources::STORE_ORDERS, $figures->context());
        $since = $telling->from();
        $none = Metric::unavailable(Unavailable::INSUFFICIENT_HISTORY);

        if ($since === null || $telling->heard() === []) {
            return ['rows' => [], 'few' => 0, 'since' => null, 'monthly' => $none, 'first' => $none, 'people' => 0, 'who' => ['new' => 0, 'again' => 0, 'unknown' => 0, 'unnamed' => 0]];
        }

        $last = CarbonImmutable::parse(min($today, $figures->days()->endDate()));
        // The month it began in the middle of tells nobody's beginning. One that was read from its first day on does not either: who bought in it may have bought before.
        $first = max(CarbonImmutable::parse($since)->startOfMonth()->addMonth(), $last->startOfMonth()->subMonths(self::MONTHS));
        $rows = $this->read($telling, $figures, $first, $last);
        $months = $who = [];

        foreach ($rows as $one) {
            if ($one->began === null) {
                $who = ['new' => (int) $one->number, 'again' => (int) $one->again, 'unknown' => (int) $one->unknown];

                continue;
            }

            $months[$one->began] ??= ['number' => 0, 'again' => 0, 'by' => []];

            if ($one->month === null) {
                $months[$one->began]['number'] = (int) $one->number;
                $months[$one->began]['again'] = (int) $one->again;

                continue;
            }

            $months[$one->began]['by'][(int) $one->month][] = $one;
        }

        ksort($months);
        $told = [];
        [$few, $people, $later, $shown] = [0, 0, null, 0];
        $begun = Money::zero($figures->currency());

        foreach ($months as $began => $its) {
            if ($its['number'] < self::LEAST) {
                $few++;

                continue;
            }

            $so = Money::zero($figures->currency());
            $values = [];
            // The month that is still running is left out: it would look as if they had stopped.
            $whole = (int) CarbonImmutable::parse($began)->diffInMonths($last->addDay()->startOfMonth()) - 1;

            for ($month = 0; $month <= min($whole, self::MONTHS); $month++) {
                $sum = $so === null ? null : $this->together($its['by'][$month] ?? [], $figures->currency());
                $so = $sum === null ? null : $so->plus($sum);
                $values[] = $so === null ? Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE) : Metric::ok($so->dividedBy($its['number']));

                if ($sum !== null && $begun !== null) {
                    $begun = $month === 0 ? $begun->plus($sum) : $begun;
                    $later = $month === 0 ? $later : ($later ?? Money::zero($figures->currency()))->plus($sum);
                    $shown += $month === 0 ? 0 : $its['number'];
                }
            }

            $people += $whole >= 0 ? $its['number'] : 0;
            $told[] = ['began' => $began, 'number' => $its['number'], 'value' => $values, 'again' => Metric::ok(BigDecimal::of($its['again'])->multipliedBy(100)->dividedBy($its['number'], 1, RoundingMode::HalfUp))];
        }

        return [
            'who' => [...$who, 'unnamed' => $this->unnamed($telling, $figures)], 'rows' => $told, 'few' => $few, 'since' => $since, 'people' => $people,
            'first' => $people === 0 ? $none : Metric::ok($begun->dividedBy($people)), 'monthly' => $later === null || $shown === 0 ? $none : Metric::ok($later->dividedBy($shown)),
        ];
    }

    /**
     * Who bought, part by part. A part of a few people is not told, and one more is held back with it where it stands
     * alone: whoever knows the sum would have it by taking the others away.
     *
     * @param  array{new: int, again: int, unknown: int, unnamed: int}  $who
     * @return array{new: Metric, again: Metric, unknown: Metric}
     */
    public static function inGroups(array $who): array
    {
        $parts = array_diff_key($who, ['unnamed' => 0]);
        $isAll = array_sum($parts) < self::LEAST;
        $few = array_filter($parts, static fn (int $one): bool => $isAll || ($one > 0 && $one < self::LEAST));
        $rest = array_filter(array_diff_key($parts, $few));
        $beside = count($few) === 1 && $rest !== [] ? array_search(min($rest), $rest, true) : null;

        return array_combine(array_keys($parts), array_map(static fn (string $of, int $one): Metric => match (true) {
            isset($few[$of]) => self::kept('few'), $of === $beside => self::kept('beside_few'), default => Metric::ok($one)
        }, array_keys($parts), $parts));
    }

    /**
     * What was spent on one new customer, for no fewer of them than are a group: beside what was spent it would tell how many.
     *
     * @param  array<string, Metric>  $totals  `store_new_customers` among them
     */
    public static function costOfOne(array $totals): Metric
    {
        $new = (int) ($totals['store_new_customers']->decimal() ?? 0);

        return $new > 0 && $new < self::LEAST ? self::kept('few') : $totals['ad_cost_per_new_customer'];
    }

    private static function kept(string $why): Metric
    {
        $said = Said::of('enterprise_marketing.customers.'.$why, ['n' => self::LEAST]);

        return Metric::missing(Unavailable::INSUFFICIENT_HISTORY, $said->in('en'), $said->in('ar'));
    }

    private function unnamed(Telling $telling, AdFigures $figures): int
    {
        return DB::table('fabric_orders as f')->whereIn('f.legal_entity_id', $figures->companies())->whereBetween('f.on_day', [$figures->days()->startDate(), $figures->days()->endDate()])->whereNull('f.customer')
            ->whereRaw($telling->counts()->isAnOrder('f'))->whereRaw('f.state not in '.ToldSources::SOLD)->count();
    }

    /** @return list<stdClass> one row of each month people began in, one of each day and currency since, and one without a month for the chosen days */
    private function read(Telling $telling, AdFigures $figures, CarbonImmutable $first, CarbonImmutable $last): array
    {
        $isOne = $telling->counts()->isAnOrder('f').' and f.state not in '.ToldSources::SOLD.' and f.customer is not null';
        [$far, $from] = [$last->toDateString(), $figures->days()->startDate()];

        // Each order carries what is known of its customer, so that they are put in order once and never held against each other.
        // The mark is a digest, and a number of 64 bits made of it still tells everybody apart. Put in order whole, the marks would cost more than all the rest.
        return DB::select("with told as materialized (
                select legal_entity_id, on_day, currency, net, row_number() over whose as nth, count(*) over whose as orders, min(on_day) over whose as began, max(on_day) over whose as last_day,
                    min(on_day) filter (where is_first_order) over whose as said, min(on_day) filter (where not is_first_order) over whose as denied
                from (
                    select f.legal_entity_id, hashtextextended(f.customer, 0) as customer, f.on_day, f.currency, f.total - coalesce(f.tax, 0) as net, f.is_first_order
                    from fabric_orders as f where f.legal_entity_id = any(?) and f.on_day <= date '{$far}' and {$isOne}
                ) as bought window whose as (partition by customer, legal_entity_id rows between unbounded preceding and unbounded following)
            ), begun as not materialized (
                select date_trunc('month', began::timestamp)::date as began, on_day, currency, legal_entity_id, net, nth, orders from told
                where began >= date '{$first->toDateString()}' and (denied is null or denied > began or said = began)
            ), days as (
                select began, on_day, currency, legal_entity_id as company, sum(net) as net from begun group by began, on_day, currency, legal_entity_id
            )
            select to_char(began, 'YYYY-MM-DD') as began, null::int as month, null as currency, null::date as on_day, null::numeric as net, null::bigint as company, count(*) as number, count(*) filter (where orders > 1) as again, null::bigint as unknown from begun where nth = 1 group by began
            union all
            select to_char(began, 'YYYY-MM-DD'), (extract(year from on_day) * 12 + extract(month from on_day) - extract(year from began) * 12 - extract(month from began))::int, currency, on_day, net, company, null, null, null from days
            union all
            select null, null, null, null, null, null, count(*) filter (where is_new), count(*) filter (where not is_new and is_known), count(*) filter (where not is_new and not is_known)
            from (select coalesce(began >= date '{$from}' and began = said, false) as is_new, began < date '{$from}' or denied is not null as is_known from told where nth = 1 and last_day >= date '{$from}') as now", ['{'.implode(',', array_map(intval(...), $figures->companies())).'}']);
    }

    /** @param  list<stdClass>  $rows */
    private function together(array $rows, string $currency): ?Money
    {
        $by = [];

        foreach ($rows as $one) {
            $amount = Money::fromDatabase($one->net, trim($one->currency));
            $at = $amount->currency.($amount->currency === $currency ? '' : $one->on_day.'/'.$one->company);
            $by[$at] = ['day' => $one->on_day, 'company' => (int) $one->company, 'amount' => isset($by[$at]) ? $by[$at]['amount']->plus($amount) : $amount];
        }

        $sum = Money::zero($currency);

        try {
            foreach ($by as $one) {
                $sum = $sum->plus($one['amount']->currency === $currency ? $one['amount'] : $this->rates->convertRaw($one['amount']->toDecimalString(), $one['amount']->currency, $currency, CarbonImmutable::parse($one['day']), ...self::bookOf($one['company'])));
            }
        } catch (MissingExchangeRateException) {
            return null;
        }

        return $sum;
    }

    /** The rates are those of the first book of the company, as everywhere else. @return array{0: ?int, 1: ?int} */
    public static function bookOf(int $company): array
    {
        $entity = LegalEntity::query()->find($company);
        $books = $entity === null ? [] : EntityBooks::verifiedCompanies($entity);
        $book = $books === [] ? null : min($books);
        $account = $book === null ? null : DB::table('companies')->where('id', $book)->value('odoo_connection_id');

        return [$book, $account === null ? null : (int) $account];
    }
}
