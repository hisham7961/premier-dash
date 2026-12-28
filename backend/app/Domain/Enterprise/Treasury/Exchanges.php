<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Liquidity\ExchangeCost;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use Illuminate\Support\Facades\DB;

/** Money that changed its currency at a bank: what was given, what it became, and what it would have been by the rate of the day. */
final readonly class Exchanges
{
    /** The last ones of the days that are asked for. */
    public const MOST = 500;

    public function __construct(private InOneCurrency $rates) {}

    /**
     * @param  array<int, LegalEntity>  $companies
     * @param  array<int, object>  $banks  as `Holdings::banks` gives them
     * @return array{exchanges: list<array{id: int, company: int, source: int, key: string, day: string, original: Money, became: Money, rate: ?string, at_the_day: Metric, rate_on: ?string, cost: Metric, percent: Metric}>, is_all: bool}
     */
    public function of(array $companies, array $banks, string $from, string $to): array
    {
        if ($banks === []) {
            return ['exchanges' => [], 'is_all' => true];
        }

        [$onTheirDays, $days] = Holdings::onTheirDays($banks);
        $rows = DB::select(<<<'SQL'
            select id, legal_entity_id, connect_source_id, key, on_day, amount, currency, original_amount, original_currency, rate from fabric_movements m
            where legal_entity_id = any(?::bigint[]) and connect_source_id = any(?::bigint[]) and gone_at is null and state = 'booked' and reverses_key is null and on_day between ? and ?
              and original_amount is not null and original_amount <> 0 and original_currency is not null and original_currency <> currency
            SQL.$onTheirDays.' order by on_day desc, id desc limit ?', ['{'.implode(',', array_keys($companies)).'}', '{'.implode(',', array_keys($banks)).'}', $from, $to, ...$days, self::MOST + 1]);
        $isAll = count($rows) <= self::MOST;
        $told = $seen = [];

        foreach (array_slice($rows, 0, self::MOST) as $row) {
            $became = Money::fromDatabase($row->amount, $row->currency);
            $original = Money::fromDatabase($row->original_amount, $row->original_currency)->abs();
            // An exchange between two accounts of the company stands in both of them. It is one, and is told once.
            $sides = [$became->currency => (string) $became->abs()->amount->strippedOfTrailingZeros(), $original->currency => (string) $original->amount->strippedOfTrailingZeros()];
            ksort($sides);
            $which = $row->legal_entity_id.json_encode([$row->on_day, $sides]);
            $side = $became->isNegative() ? 'out' : 'in';
            $times = $seen[$which][$side] = ($seen[$which][$side] ?? 0) + 1;

            if (($seen[$which][$side === 'in' ? 'out' : 'in'] ?? 0) >= $times) {
                continue;
            }

            $day = $this->rates->of($companies[(int) $row->legal_entity_id], Metric::ok($original), $became->currency, (string) $row->on_day);
            $told[] = [
                'id' => (int) $row->id, 'company' => (int) $row->legal_entity_id, 'source' => (int) $row->connect_source_id, 'key' => (string) $row->key, 'day' => (string) $row->on_day, 'original' => $original, 'became' => $became, 'rate' => $row->rate,
                'at_the_day' => $day['amount'], 'rate_on' => $day['rate_on'], ...ExchangeCost::of($day['amount'], $became, ! $became->isNegative()),
            ];
        }

        return ['exchanges' => $told, 'is_all' => $isAll];
    }
}
