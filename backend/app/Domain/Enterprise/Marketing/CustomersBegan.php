<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Told\Telling;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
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
     * @return array{rows: list<array{began: string, number: int, value: list<Metric>, again: Metric}>, few: int, since: ?string, monthly: Metric, first: Metric, people: int}
     */
    public function of(AdFigures $figures, string $today): array
    {
        $telling = Telling::of(ToldSources::STORE_ORDERS, $figures->context());
        $since = $telling->from();
        $none = Metric::unavailable(Unavailable::INSUFFICIENT_HISTORY);

        if ($since === null || $telling->heard() === []) {
            return ['rows' => [], 'few' => 0, 'since' => null, 'monthly' => $none, 'first' => $none, 'people' => 0];
        }

        $last = CarbonImmutable::parse(min($today, $figures->days()->endDate()));
        // The month it began in the middle of tells nobody's beginning. One that was read from its first day on does not either: who bought in it may have bought before.
        $first = max(CarbonImmutable::parse($since)->startOfMonth()->addMonth(), $last->startOfMonth()->subMonths(self::MONTHS));
        $rows = $this->read($telling, $figures, $first, $last);
        $months = [];

        foreach ($rows as $one) {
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
            'rows' => $told, 'few' => $few, 'since' => $since, 'people' => $people,
            'first' => $people === 0 ? $none : Metric::ok($begun->dividedBy($people)), 'monthly' => $later === null || $shown === 0 ? $none : Metric::ok($later->dividedBy($shown)),
        ];
    }

    /** Who bought in the chosen days: for the first time, again, or nobody can say. @return array{new: int, again: int, unknown: int, unnamed: int} */
    public function who(AdFigures $figures): array
    {
        $telling = Telling::of(ToldSources::STORE_ORDERS, $figures->context());

        if ($telling->heard() === []) {
            return ['new' => 0, 'again' => 0, 'unknown' => 0, 'unnamed' => 0];
        }

        [$from, $to] = [$figures->days()->startDate(), $figures->days()->endDate()];
        $orders = DB::table('fabric_orders as f')->whereIn('f.legal_entity_id', $figures->companies())->where('f.on_day', '<=', $to)->whereRaw($telling->counts()->isAnOrder('f'))->whereRaw('f.state not in '.ToldSources::SOLD)
            ->groupBy('f.legal_entity_id', 'f.customer')->havingRaw('max(f.on_day) >= ?', [$from])
            ->selectRaw('f.customer is null as is_unnamed, count(*) filter (where f.on_day >= ?) as orders', [$from])
            ->selectRaw('coalesce(bool_or(f.is_first_order) filter (where f.on_day >= ?), false) as is_new', [$from])
            ->selectRaw('min(f.on_day) < ? or coalesce(bool_or(not f.is_first_order), false) as is_known', [$from]);
        $one = DB::query()->fromSub($orders, 'o')->selectRaw('count(*) filter (where not is_unnamed and is_new) as new, count(*) filter (where not is_unnamed and not is_new and is_known) as again, count(*) filter (where not is_unnamed and not is_new and not is_known) as unknown, coalesce(sum(orders) filter (where is_unnamed), 0) as unnamed')->first();

        return ['new' => (int) $one->new, 'again' => (int) $one->again, 'unknown' => (int) $one->unknown, 'unnamed' => (int) $one->unnamed];
    }

    /** @return list<stdClass> one row of each month people began in, and one of each day and currency since */
    private function read(Telling $telling, AdFigures $figures, CarbonImmutable $first, CarbonImmutable $last): array
    {
        $companies = implode(',', array_map(intval(...), $figures->companies()));
        $isOne = $telling->counts()->isAnOrder('f').' and f.state not in '.ToldSources::SOLD.' and f.customer is not null';
        $far = $last->toDateString();

        return DB::select("with bought as (
                select f.legal_entity_id, f.customer, f.on_day, f.currency, f.total - coalesce(f.tax, 0) as net, f.is_first_order,
                    min(f.on_day) over whose as began, row_number() over (partition by f.legal_entity_id, f.customer order by f.on_day, f.id) as turn, count(*) over whose as orders
                from fabric_orders as f where f.legal_entity_id in ({$companies}) and f.on_day <= date '{$far}' and {$isOne}
                window whose as (partition by f.legal_entity_id, f.customer)
            ), begun as (
                select legal_entity_id, customer, date_trunc('month', began)::date as began, orders from bought where turn = 1 and began >= date '{$first->toDateString()}' and is_first_order is not false
            )
            select to_char(began, 'YYYY-MM-DD') as began, null::int as month, null as currency, null::date as on_day, null::numeric as net, null::bigint as company, count(*) as number, count(*) filter (where orders > 1) as again from begun group by began
            union all
            select to_char(b.began, 'YYYY-MM-DD'), (extract(year from o.on_day) * 12 + extract(month from o.on_day) - extract(year from b.began) * 12 - extract(month from b.began))::int, o.currency, o.on_day, sum(o.net), o.legal_entity_id, null, null
            from begun as b join bought as o on o.legal_entity_id = b.legal_entity_id and o.customer = b.customer group by b.began, 2, o.currency, o.on_day, o.legal_entity_id");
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
                $sum = $sum->plus($one['amount']->currency === $currency ? $one['amount'] : $this->rates->convertRaw($one['amount']->toDecimalString(), $one['amount']->currency, $currency, CarbonImmutable::parse($one['day']), ...$this->bookOf($one['company'])));
            }
        } catch (MissingExchangeRateException) {
            return null;
        }

        return $sum;
    }

    /** The rates are those of the first book of the company, as everywhere else. @return array{0: ?int, 1: ?int} */
    private function bookOf(int $company): array
    {
        $entity = LegalEntity::query()->find($company);
        $book = $entity === null ? null : EntityBooks::verifiedCompanies($entity)->sortBy('id')->first();

        return [$book === null ? null : (int) $book->id, $book?->odoo_connection_id === null ? null : (int) $book->odoo_connection_id];
    }
}
