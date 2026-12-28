<?php

declare(strict_types=1);

namespace Tests\Unit\World;

use App\Domain\Fabric\Datasets\Datasets;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use World\Book;
use World\Business;
use World\Calendar;
use World\Catalogue;
use World\Money;
use World\Plan;
use World\Stories;

require_once __DIR__.'/../../../../tools/v7/world/Book.php';

/** The world of the pictures and of the clock: every figure in it follows from the orders, and nothing in it is real. */
final class TheInventedBusinessAgreesWithItselfTest extends TestCase
{
    /** The order of the mirror that opens the shop, and one more. */
    private const IN_ODOO = [
        ['id' => 11, 'at' => 1762257600, 'goods' => 2_000_000, 'tax' => 100_000, 'total' => 2_100_000, 'customer' => 'person:900001', 'lines' => [['sku' => 'INV-0201', 'name' => 'Vitamin C', 'quantity' => 200, 'unit' => 10_000, 'total' => 2_000_000]]],
        ['id' => 12, 'at' => 1765200000, 'goods' => 450_000, 'tax' => 0, 'total' => 450_000, 'customer' => 'person:900002', 'lines' => [['sku' => 'INV-0203', 'name' => 'Hand cream', 'quantity' => 100, 'unit' => 4_500, 'total' => 450_000]]],
    ];

    /** @var array<string, array{0: Business, 1: array<string, array<string, array{0: int, 1: array<string, mixed>, 2: array<string, mixed>}>>}> */
    private static array $kept = [];

    /** @return iterable<string, array{0: string}> */
    public static function companies(): iterable
    {
        yield 'one that trades' => ['trades'];
        yield 'one that sells a service' => ['serves'];
        yield 'one whose orders stand in Odoo' => ['books'];
        yield 'another seed and another end' => ['other'];
    }

    private static function plan(string $which, string $seed = 'a seed'): Plan
    {
        $until = Calendar::of($which === 'other' ? '2026-03-31' : '2025-12-20');
        $from = Calendar::month($until - 14, -1);

        return match ($which) {
            'serves' => new Plan('Serves', $seed, 'USD', 'US', 0, $from, $until, 4, 2.5, Catalogue::of('USD', 3.25), [], false),
            'other' => new Plan('Other', 'another seed', 'AED', 'AE', 14_400, $from, $until, 25, 0, Catalogue::of('AED', 12.0)),
            default => new Plan('Trades', $seed, 'KWD', 'KW', 10_800, $from, $until, 30, 0, Catalogue::of('KWD'), $which === 'books' ? self::IN_ODOO : []),
        };
    }

    /** What is told, as it stands at the end. @return array{0: Business, 1: array<string, array<string, array{0: int, 1: array<string, mixed>, 2: array<string, mixed>}>>} */
    private static function lived(string $which): array
    {
        if (! isset(self::$kept[$which])) {
            $business = new Business(self::plan($which));
            $facts = [];

            foreach ($business->told() as [$source, $dataset, $key, $at, $fields, $below]) {
                if (($facts["{$source}.{$dataset}"][$key][0] ?? 0) <= $at) {
                    $facts["{$source}.{$dataset}"][$key] = [$at, $fields, $below];
                }
            }

            self::$kept[$which] = [$business, $facts];
        }

        return self::$kept[$which];
    }

    private static function read(?string $amount, string $currency): int
    {
        return Money::read((string) $amount, $currency);
    }

    #[Test]
    #[DataProvider('companies')]
    public function the_same_seed_is_the_same_business_and_another_seed_another_one(string $which): void
    {
        $digest = static function (Plan $plan): string {
            $hash = hash_init('sha256');

            foreach ((new Business($plan))->told() as $row) {
                hash_update($hash, json_encode($row, JSON_THROW_ON_ERROR));
            }

            return hash_final($hash);
        };

        $first = $digest(self::plan($which));
        self::assertSame($first, $digest(self::plan($which)));
        self::assertNotSame($digest(self::plan('trades')), $digest(self::plan('trades', 'one more seed')));
    }

    #[Test]
    #[DataProvider('companies')]
    public function every_row_is_one_a_source_could_tell(string $which): void
    {
        [$business] = self::lived($which);
        $wrong = [];
        $end = $business->plan->end();
        $isWrong = static function (string $where, array $row, array $fields) use (&$wrong): void {
            foreach (array_diff(array_keys($row), array_keys($fields), ['key']) as $strange) {
                $wrong["{$where}.{$strange}"] = 'is no field';
            }

            foreach ($fields as $name => $field) {
                $value = $row[$name] ?? null;

                if ($field->isRequired && $value === null) {
                    $wrong["{$where}.{$name}"] = 'is missing';
                } elseif ($field->type === 'one_of' && $value !== null && ! in_array($value, $field->words, true)) {
                    $wrong["{$where}.{$name}"] = $value;
                } elseif (in_array($field->type, ['money', 'quantity'], true) && $value !== null && ! is_string($value)) {
                    $wrong["{$where}.{$name}"] = 'is no text';
                }
            }
        };

        foreach ((new Business(self::plan($which)))->told() as [$source, $dataset, $key, $at, $fields, $below]) {
            $definition = Datasets::get($dataset);
            $isWrong("{$source}.{$dataset}", $fields, $definition->fields);
            $at <= $end || $wrong["{$source}.{$dataset}.{$key}"] = 'is told before it is known';

            foreach ($below as $part => $rows) {
                $keys = array_column($rows, 'key');
                count(array_unique($keys)) === count($rows) || $wrong["{$source}.{$part} of {$key}"] = 'has a key twice';

                foreach ($rows as $row) {
                    $isWrong("{$source}.{$part}", $row, $definition->children[$part]->fields);
                }
            }
        }

        self::assertSame([], $wrong);
    }

    #[Test]
    #[DataProvider('companies')]
    public function an_order_is_the_sum_of_its_lines_and_is_paid_once(string $which): void
    {
        [$business, $facts] = self::lived($which);
        $charges = [];

        foreach (['pay.charges', 'later.charges'] as $of) {
            foreach ($facts[$of] ?? [] as [, $charge]) {
                $charge['state'] === 'captured' && $charge['order_key'] !== null && $charges[$charge['order_key']][] = $charge;
            }
        }

        $all = 0;

        foreach (['shop.orders', 'market.orders'] as $of) {
            foreach ($facts[$of] ?? [] as $key => [, $order, $below]) {
                $money = static fn (string $field): int => self::read($order[$field], $order['currency']);
                self::assertSame($money('goods'), array_sum(array_map(static fn (array $line): int => self::read($line['total'], $order['currency']), $below['order_lines'])), "{$key}: the lines");
                self::assertSame($money('total'), $money('goods') - $money('reduction') + $money('shipping') + ($order['is_tax_inside'] ? 0 : $money('tax')), "{$key}: the total");

                if ($of === 'shop.orders') {
                    $isPrepaid = $order['pay_way'] !== 'cod' && $order['state'] !== 'failed';
                    self::assertCount((int) $isPrepaid, $charges[$key] ?? [], "{$key}: how often it was paid");
                    $isPrepaid && self::assertSame($order['total'], $charges[$key][0]['captured'], "{$key}: what was paid");
                    $isPrepaid && self::assertSame($money('total') - self::read($charges[$key][0]['fee'], $order['currency']), self::read($charges[$key][0]['net'], $order['currency']));
                    self::assertLessThanOrEqual($money('total'), $isPrepaid ? self::read($charges[$key][0]['refunded'], $order['currency']) : 0);
                }

                $all++;
            }
        }

        self::assertGreaterThan(150, $all);
    }

    #[Test]
    #[DataProvider('companies')]
    public function a_payout_is_the_sum_of_its_items_and_stands_at_the_bank_two_days_later(string $which): void
    {
        [$business, $facts] = self::lived($which);
        $until = Calendar::told($business->plan->until);
        $atTheBank = [];

        foreach (['bank.movements', 'bank_two.movements'] as $of) {
            foreach ($facts[$of] ?? [] as [, $movement]) {
                $movement['kind'] === 'payout' && $atTheBank[$movement['reference']][] = $movement;
            }
        }

        $seen = 0;
        $late = 0;
        $told = [];

        foreach (['pay.payouts', 'later.payouts', 'carrier.payouts', 'market.payouts'] as $of) {
            foreach ($facts[$of] ?? [] as $key => [, $payout, $below]) {
                $money = static fn (?string $amount): int => self::read($amount, $payout['currency']);
                self::assertSame($money($payout['amount']), array_sum(array_map(static fn (array $item): int => $money($item['net']), $below['payout_items'])), "{$key}: its items");
                self::assertSame($money($payout['amount']), $money($payout['gross']) - $money($payout['fees']) - $money($payout['refunds']) + $money($payout['other']), "{$key}: its parts");

                foreach ($below['payout_items'] as $item) {
                    $name = $of.$item['kind'].$item['for_key'].($item['amount'][0] === '-' ? '-' : '+');
                    self::assertArrayNotHasKey($name, $item['for_key'] === null ? [] : $told, "{$name} is paid out twice");
                    $told[$name] = true;
                }

                if ($payout['arrived_on'] === null) {
                    self::assertArrayNotHasKey($payout['reference'], $atTheBank);
                    self::assertSame('on_the_way', $payout['state']);

                    continue;
                }

                self::assertCount(1, $atTheBank[$payout['reference']] ?? [], "{$key}: at the bank");
                self::assertSame([$payout['amount'], $payout['arrived_on']], [$atTheBank[$payout['reference']][0]['amount'], $atTheBank[$payout['reference']][0]['booked_on']]);
                $days = Calendar::of($payout['arrived_on']) - Calendar::of($payout['made_on']);
                $days === 2 ? $seen++ : $late += (int) ($days === 2 + Stories::LATE_BY);
                self::assertLessThanOrEqual($until, $payout['arrived_on']);
            }
        }

        self::assertGreaterThan(15, $seen);
        self::assertSame((int) $business->plan->trades, $late);
        // What the silent marketplace paid out since is the only money at the bank that no payer tells of.
        $references = array_merge(...array_map(static fn (string $of): array => array_column(array_column($facts[$of] ?? [], 1), 'reference'), ['pay.payouts', 'later.payouts', 'carrier.payouts', 'market.payouts']));
        self::assertSame([], array_filter(array_diff(array_keys($atTheBank), $references), static fn (string $one): bool => ! str_starts_with($one, 'MARKET')));
    }

    #[Test]
    #[DataProvider('companies')]
    public function the_bank_adds_up_from_the_first_movement_to_the_last(string $which): void
    {
        [, $facts] = self::lived($which);

        foreach (['bank', 'bank_two'] as $account) {
            $before = null;
            $ofTheDay = [];

            foreach ($facts[$account.'.movements'] ?? [] as $key => [, $movement]) {
                $after = self::read($movement['balance_after'], $movement['currency']);
                $amount = self::read($movement['amount'], $movement['currency']);
                $before === null || self::assertSame($before + $amount, $after, "{$account} {$key}");
                self::assertGreaterThan(0, $after, "{$account} {$key}: nothing is left");
                [$before, $ofTheDay[$movement['booked_on']]] = [$after, $movement['balance_after']];

                if (isset($movement['rate'])) {
                    $apart = abs((float) $movement['original_amount'] * (float) $movement['rate'] - (float) $movement['amount']);
                    self::assertLessThanOrEqual(0.5 / 10 ** Money::places($movement['currency']) + 0.000001, $apart, $key);
                }
            }

            foreach ($ofTheDay as $day => $balance) {
                self::assertSame($balance, $facts[$account.'.balances']['bal-booked-'.$day][1]['amount']);
            }
        }
    }

    #[Test]
    #[DataProvider('companies')]
    public function every_piece_that_came_in_went_out_or_lies_there(string $which): void
    {
        [$business, $facts] = self::lived($which);
        $counted = $business->counted;
        $last = Calendar::told($business->plan->until);
        $there = 0;
        $broken = 0;

        foreach ($facts['warehouse.stock'] as [, $row]) {
            self::assertGreaterThanOrEqual(0, (int) $row['free']);

            if ($row['on_day'] === $last) {
                $there += (int) $row['free'];
                $broken += (int) $row['damaged'];
            }
        }

        self::assertSame($counted['opening'] + $counted['received'] + $counted['back'] - $counted['sold'] - $counted['broken'], $there);
        self::assertSame($counted['broken'], $broken);

        if ($business->plan->trades) {
            $received = array_sum(array_map(static fn (array $one): int => array_sum(array_map(intval(...), array_column($one[2]['supply_lines'], 'received'))), $facts['purchasing.supplies']));
            self::assertSame($counted['received'], $received);
        }
    }

    #[Test]
    public function cash_at_the_door_is_handed_over_once_and_what_is_not_yet_is_still_owed(): void
    {
        [, $facts] = self::lived('trades');
        $collected = 0;
        $owed = 0;

        foreach ($facts['carrier.parcels'] as [, $parcel]) {
            if (($parcel['cod_collected_at'] ?? null) !== null) {
                $collected += self::read($parcel['cod_amount'], 'KWD');
                $owed += ($parcel['cod_payout_key'] ?? null) === null ? self::read($parcel['cod_amount'], 'KWD') : 0;
            }
        }

        self::assertGreaterThan(0, $owed);
        self::assertSame($collected - $owed, array_sum(array_map(static fn (array $one): int => self::read($one[1]['gross'], 'KWD'), $facts['carrier.payouts'])));
    }

    #[Test]
    public function the_platforms_claim_more_orders_than_there_are_and_each_counts_by_its_own_rule(): void
    {
        [, $facts] = self::lived('trades');
        $windows = [];
        $claimed = 0;

        foreach (['search', 'social'] as $account) {
            foreach ($facts[$account.'.ad_days'] as [, , $below]) {
                $claimed += (int) $below['ad_claims'][0]['number'];
                $windows[$account][$below['ad_claims'][0]['window']] = true;
            }
        }

        $paid = count(array_filter($facts['shop.orders'], static fn (array $one): bool => $one[1]['state'] !== 'failed'));
        self::assertGreaterThan($paid, $claimed);
        self::assertSame(['search' => ['30d_click' => true], 'social' => ['7d_click_1d_view' => true]], $windows);
    }

    #[Test]
    #[DataProvider('companies')]
    public function every_story_is_there_and_once(string $which): void
    {
        [$business] = self::lived($which);
        $all = $business->stories->all();
        $expected = array_diff($business->stories->ofThisCompany(), array_keys(Stories::ALL['books']));
        self::assertEqualsCanonicalizing($expected, array_keys($all));

        foreach ($all as $name => $story) {
            foreach ($story['days'] as $day) {
                self::assertGreaterThanOrEqual(Calendar::told($business->plan->from), $day, $name);
            }
        }
    }

    #[Test]
    public function the_book_of_stories_is_what_the_business_tells(): void
    {
        self::assertStringEqualsFile(__DIR__.'/../../../../tools/v7/world/STORIES.md', Book::page());
    }

    #[Test]
    public function the_figure_of_each_story_is_what_a_person_works_out_of_the_rows(): void
    {
        [$business, $facts] = self::lived('trades');
        $told = $business->stories->all();
        $sum = static fn (array $amounts, string $currency = 'KWD'): string => (string) Money::told(array_sum(array_map(static fn (string $one): int => self::read($one, $currency), $amounts)), $currency);

        [$payout, $charge] = $told['payout_short']['keys'];
        self::assertSame($payout, $facts['pay.charges'][$charge][1]['payout_key']);
        self::assertSame($told['payout_short']['figures']['missing'], $facts['pay.charges'][$charge][1]['net']);
        $named = array_column(array_filter(array_column($facts['pay.charges'], 1), static fn (array $one): bool => ($one['payout_key'] ?? null) === $payout), 'net');
        self::assertCount(count(array_filter($facts['pay.payouts'][$payout][2]['payout_items'], static fn (array $one): bool => $one['kind'] === 'charge')) + 1, $named);

        [$sold, $loss] = [0, 0];

        foreach ($facts['shop.orders'] as [, , $below]) {
            foreach ($below['order_lines'] as $line) {
                if ($line['cost'] !== null && self::read($line['unit_price'], 'KWD') < self::read($line['cost'], 'KWD')) {
                    $sold += (int) $line['quantity'];
                    $loss += (int) $line['quantity'] * (self::read($line['cost'], 'KWD') - self::read($line['unit_price'], 'KWD'));
                }
            }
        }

        self::assertGreaterThan(0, $sold);
        self::assertSame([(string) $sold, Money::told($loss, 'KWD')], [$told['below_cost']['figures']['sold'], $told['below_cost']['figures']['loss']]);

        [$from, $to] = $told['empty_shelf']['days'];
        [, $sku] = $told['empty_shelf']['keys'];
        $days = array_filter(array_column($facts['search.ad_days'], 1), static fn (array $one): bool => $one['campaign_key'] === 's-one' && $one['on_day'] >= $from && $one['on_day'] <= $to);
        self::assertSame($told['empty_shelf']['figures']['spent'], $sum(array_column($days, 'spend')));
        $left = array_sum(array_map(static fn (array $one): int => $one[1]['sku'] === $sku && $one[1]['on_day'] >= $from && $one[1]['on_day'] <= $to ? (int) $one[1]['free'] : 0, $facts['warehouse.stock']));
        self::assertSame(0, $left);
        self::assertGreaterThan(0, array_sum(array_map(static fn (array $one): int => $one[1]['sku'] === $sku && $one[1]['on_day'] < $from ? (int) $one[1]['free'] : 0, $facts['warehouse.stock'])));

        $back = array_filter(array_column($facts['warehouse.defects'], 1), static fn (array $one): bool => $one['lot'] === $told['bad_lot']['keys'][0]);
        self::assertSame($told['bad_lot']['figures']['came_back'], (string) count($back));
        self::assertGreaterThanOrEqual(5, count($back));

        $kept = $facts['carrier.payouts'][$told['cod_kept']['keys'][0]];
        self::assertSame($told['cod_kept']['figures']['kept'], $kept[1]['gross']);
        $collected = array_map(static fn (array $one): string => gmdate('Y-m-d', strtotime((string) $facts['carrier.parcels'][$one['for_key']][1]['cod_collected_at']) + 10_800), $kept[2]['payout_items']);
        self::assertSame(19, Calendar::of($kept[1]['made_on']) - Calendar::of(min($collected)));

        $freight = $facts['purchasing.freights'][$told['freight_spread']['keys'][0]][2];
        self::assertSame(['freight' => 'quantity'], array_column(array_filter($freight['freight_costs'], static fn (array $one): bool => $one['by'] === 'quantity' && $one['kind'] === 'freight'), 'by', 'kind'));
        self::assertGreaterThan(10 * (float) $freight['freight_lines'][0]['weight_kg'], (float) $freight['freight_lines'][1]['weight_kg']);

        self::assertSame('10.000', $told['table_contradicts']['figures']['apart']);
        $wrong = array_filter($facts['table.orders'], static fn (array $one): bool => $one[1]['total'] !== $facts['shop.orders']['ord-'.$one[1]['number']][1]['total']);
        self::assertSame([str_replace('ord-', 'row-', $told['table_contradicts']['keys'][0])], array_keys($wrong));

        foreach (['shop.orders' => 'ord-1001', 'pay.charges' => 'chg-1001', 'carrier.parcels' => 'par-1001'] as $where => $key) {
            self::assertArrayHasKey($key, $facts[$where]);
        }

        [, $service] = self::lived('serves');
        [$one, $other, $of] = self::lived('serves')[0]->stories->all()['billed_twice']['keys'];
        self::assertSame([$of, 'paid', $of, 'paid'], [$service['billing.bills'][$one][1]['subscription_key'], $service['billing.bills'][$one][1]['state'], $service['billing.bills'][$other][1]['subscription_key'], $service['billing.bills'][$other][1]['state']]);
        self::assertSame($service['billing.bills'][$one][1]['from_day'], $service['billing.bills'][$other][1]['from_day']);
        self::assertSame(['captured', 'captured'], [$service['pay.charges']['chg-'.$one][1]['state'], $service['pay.charges']['chg-'.$other][1]['state']]);
    }

    #[Test]
    public function an_order_of_the_books_is_told_as_the_books_hold_it_and_opens_the_shop(): void
    {
        [$business, $facts] = self::lived('books');
        self::assertSame('1001', $business->numbersOfTheMirror[11]);
        self::assertSame(['1001', '2100.000', '100.000', '2025-11-04T12:00:00Z', 'person:1'], [$facts['shop.orders']['ord-1001'][1]['number'], $facts['shop.orders']['ord-1001'][1]['total'], $facts['shop.orders']['ord-1001'][1]['tax'], $facts['shop.orders']['ord-1001'][1]['placed_at'], $facts['shop.orders']['ord-1001'][1]['customer']]);
        self::assertSame('450.000', $facts['shop.orders']['ord-'.$business->numbersOfTheMirror[12]][1]['total']);
        self::assertSame('2025-11-04T12:00:00Z', min(array_map(static fn (array $one): string => $one[1]['placed_at'], $facts['shop.orders'])));
        $items = array_merge(...array_map(static fn (array $one): array => array_column($one[2]['payout_items'], 'for_key'), array_values($facts['pay.payouts'])));
        self::assertContains('chg-1001', $items);
    }

    #[Test]
    #[DataProvider('companies')]
    public function nothing_in_it_looks_like_somebody_or_leads_anywhere(string $which): void
    {
        [$business, $facts] = self::lived($which);
        $all = json_encode([$facts, $business->plan->sources()], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        self::assertStringNotContainsString('@', $all);
        self::assertStringNotContainsString('://', $all);
        self::assertDoesNotMatchRegularExpression('/\+\d{8,}|\b[A-Z]{2}\d{2}[A-Z0-9]{12,}\b/', $all);
        preg_match_all('/"customer":"([^"]+)"/', $all, $people);
        self::assertSame([], preg_grep('/^person:\d+$/', $people[1], PREG_GREP_INVERT));
        preg_match_all('/\b[a-z0-9-]+\.(?:com|net|org|io|kw|ae|sa|shop|app)\b/i', $all, $hosts);
        self::assertSame([], $hosts[0]);

        foreach ($business->plan->sources() as $source) {
            self::assertStringEndsWith(' example', $source['name']);
        }
    }
}
