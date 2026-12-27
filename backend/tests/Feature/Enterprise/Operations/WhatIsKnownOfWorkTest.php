<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Operations;

use App\Models\ConnectSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\WorkThatRuns;
use Tests\TestCase;

/** What is told of work is what somebody recorded: what has not happened yet is open, what nobody tells is not known, and nothing is counted twice. */
final class WhatIsKnownOfWorkTest extends TestCase
{
    use RefreshDatabase;
    use WorkThatRuns;

    private ConnectSource $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-16 09:00:00');
        $this->openTheEnterprise(self::SEES_WORK);
        $this->shop = $this->giveSource($this->accountOf($this->ownBooks), $this->ownBooks);
    }

    public function test_an_order_is_open_until_its_parcel_arrives_also_where_none_arrived_yet(): void
    {
        ['gateway' => $pay, 'carrier' => $van] = $this->sources($this->ownBooks);

        foreach (range(1, 10) as $n) {
            $this->ordered($this->shop, "o{$n}", '40', '2026-05-04', ['state' => 'shipped']);
            $this->charged($pay, "c{$n}", '40', '2026-05-04', ['order_key' => "o{$n}", 'order_number' => "o{$n}"]);
            $this->parcel($van, "p{$n}", "o{$n}", '2026-05-05T08:00:00Z', null);
        }

        $this->tied($this->ownBooks, '2026-05-01', '2026-05-15');
        $look = $this->lookedAt($this->ownBooks, 'order_to_cash');
        self::assertSame([10, 10, 0], [$look->mined->cases(), $look->mined->cases('open'), $look->mined->cases('ended')]);
        self::assertNotContains('delivered', $look->mined->told['unseen']);
        self::assertSame([10, 0], [($its = $this->lookedAt($this->ownBooks, 'fulfilment')->mined)->cases('open'), count(array_intersect(['delivered'], $its->told['unseen']))]);

        $this->parcel($van, 'p1', 'o1', '2026-05-05T08:00:00Z', '2026-05-07T08:00:00Z');
        $look = $this->lookedAt($this->ownBooks, 'order_to_cash');
        self::assertSame([9, 1], [$look->mined->cases('open'), $look->mined->cases('ended')]);
    }

    public function test_an_order_is_paid_with_its_last_part_and_delivered_with_its_last_parcel(): void
    {
        ['gateway' => $pay, 'carrier' => $van] = $this->sources($this->ownBooks);

        foreach (['part' => ['partly_paid', ['10']], 'whole' => ['paid', ['10', '90']]] as $key => [$state, $paid]) {
            $this->ordered($this->shop, $key, '100', '2026-05-04', ['state' => 'shipped', 'payment_state' => $state]);

            foreach ($paid as $i => $amount) {
                $this->charged($pay, "{$key}-{$i}", $amount, '2026-05-0'.(4 + $i), ['order_key' => $key, 'order_number' => $key]);
            }

            $this->parcel($van, "{$key}-a", $key, '2026-05-05T08:00:00Z', '2026-05-06T08:00:00Z');
            $this->parcel($van, "{$key}-b", $key, '2026-05-05T09:00:00Z', $key === 'part' ? null : '2026-05-08T08:00:00Z');
        }

        $this->tied($this->ownBooks, '2026-05-01', '2026-05-15');
        $look = $this->lookedAt($this->ownBooks, 'order_to_cash');

        self::assertSame(['ordered' => 1, 'ordered paid delivered' => 1], self::ways($look));
        self::assertSame([1, 1, 4 * 86_400], [$look->mined->cases('open'), $look->mined->cases('ended'), $look->mined->told['time']['median']]);
    }

    public function test_a_purchase_is_open_while_its_bill_is_not_paid_or_a_part_of_the_goods_is_to_come(): void
    {
        $company = $this->books['ours'];
        $of = ['odoo_connection_id' => $company->odoo_connection_id, 'company_id' => $company->id];

        foreach ([601 => ['not_paid', 'done'], 602 => ['in_payment', 'assigned'], 603 => ['not_paid', 'done']] as $id => [$payment, $second]) {
            $this->bought($of, $id, '2026-05-02 08:00', '2026-05-03 08:00');
            DB::table('invoices')->insert([...$of, 'odoo_id' => $id, 'name' => "BILL-{$id}", 'move_type' => 'in_invoice', 'state' => 'posted', 'payment_state' => $payment, 'date' => '2026-05-06', 'invoice_date' => '2026-05-06', 'invoice_origin' => "PO-{$id}", 'currency_code' => 'KWD', 'company_currency_code' => 'KWD', 'created_at' => now(), 'updated_at' => now()]);

            foreach (['done', $second] as $i => $state) {
                DB::table('shipments')->insert([...$of, 'odoo_id' => $id * 10 + $i, 'name' => "IN-{$id}-{$i}", 'picking_type_code' => 'incoming', 'state' => $state, 'date_done' => $state === 'done' ? '2026-05-05 08:00' : null, 'purchase_order_odoo_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        $look = $this->lookedAt($this->ours, 'procure_to_pay');

        self::assertSame(['asked approved billed' => 1, 'asked approved received billed' => 2], self::ways($look));
        self::assertSame([3, 0, []], [$look->mined->cases('open'), $look->mined->cases('ended'), $look->mined->told['unseen']]);
    }

    public function test_what_one_costs_is_what_the_finished_ones_cost(): void
    {
        $cases = [];

        foreach (range(1, 10) as $n) {
            $cases["done{$n}"] = [['in', '2026-05-04T08:00', ['cost' => '1', 'currency' => 'KWD']], ['out', '2026-05-05T08:00', ['cost' => '9', 'currency' => 'KWD', 'is_end' => true]]];
            $cases["new{$n}"] = [['in', '2026-05-12T08:00', ['cost' => '1', 'currency' => 'KWD']]];
        }

        $this->logged($this->shop, 'repair', ['before' => [['in', '2026-04-01T08:00'], ['out', '2026-04-02T08:00', ['is_end' => true]]], ...$cases]);

        self::assertSame('10 KWD', self::tiles($this->look('process', $this->ownBooks, ['process' => 'told:repair']), 'cost')['cost_each']);
        self::assertSame(['20', '10 KWD'], array_values(self::rows($this->look('today', $this->ownBooks), 'processes', 'cases', 'cost_each'))[0]);
    }

    public function test_a_parcel_told_as_tried_again_was_not_delivered_at_the_first_try_and_silence_is_not_a_success(): void
    {
        $this->doesBusiness($this->ownBooks, ['ecommerce']);
        $part = fn (string $key): array => self::rows($this->look('score', $this->ownBooks), 'parts-'.$this->ownBooks->id, 'value')[$key];
        $this->takeIn($this->shop, 'supplies', [['key' => 's1', 'state' => 'received', 'ordered_on' => '2026-05-01', 'received_on' => '2026-05-09']]);
        $this->parcel($this->shop, 'quiet', null, '2026-05-04T08:00:00Z', '2026-05-05T10:00:00Z');
        self::assertSame([['-'], ['-']], [$part('at_first_try'), $part('right_first')], 'Nobody tells of tries, and an order to a supplier cannot show that something was done again.');
        self::assertSame(['-', '-'], array_column(array_values(self::rows($this->look('today', $this->ownBooks), 'processes', 'done_again')), 0));

        $van = $this->giveSource($this->accountOf($this->ownBooks, 'invented_pay'), $this->ownBooks, 'carrier', 'van-1');

        foreach (range(1, 4) as $n) {
            $this->parcel($van, "again{$n}", null, '2026-05-04T08:00:00Z', '2026-05-08T10:00:00Z', [], ['tries' => 3, 'first_try_at' => '2026-05-06T10:00:00Z', 'failure' => 'Nobody at home']);
        }

        self::assertSame([['~0'], ['~0']], [$part('at_first_try'), $part('right_first')]);
        $this->parcel($van, 'once', null, '2026-05-04T08:00:00Z', '2026-05-06T10:00:00Z', [], ['tries' => 1, 'first_try_at' => '2026-05-06T10:00:00Z']);
        self::assertSame(['~20'], $part('at_first_try'), 'One of the five of which the tries are told.');
        self::assertSame(['made delivered' => 2, 'made failed_try delivered' => 4], self::ways($this->lookedAt($this->ownBooks, 'fulfilment')));
    }

    public function test_a_parcel_is_one_by_its_order_and_never_by_its_number_alone(): void
    {
        ['carrier' => $van] = $this->sources($this->ownBooks);
        $other = $this->giveSource($this->accountOf($this->ownBooks, 'invented_pay'), $this->ownBooks, 'carrier', 'van-2');
        $this->ordered($this->shop, '1', '40', '2026-05-04');
        $this->ordered($this->shop, '900', '40', '2026-05-09');
        $this->parcel($van, '77', '1', '2026-05-04T08:00:00Z', '2026-05-06T08:00:00Z');
        $this->parcel($other, '77', '900', '2026-05-10T08:00:00Z', null);
        $this->tied($this->ownBooks, '2026-05-01', '2026-05-15');
        self::assertSame(['made' => 1, 'made delivered' => 1], self::ways($this->lookedAt($this->ownBooks, 'fulfilment')));

        // The shop tells of two parcels of the first order, and the carrier of the first of them so far.
        $this->parcel($this->shop, 'shipment-1', '1', '2026-05-04T07:00:00Z', null);
        $this->parcel($this->shop, 'shipment-2', '1', '2026-05-05T07:00:00Z', null);
        $this->tied($this->ownBooks, '2026-05-01', '2026-05-15');
        self::assertSame(['made' => 2, 'made delivered' => 1], self::ways($this->lookedAt($this->ownBooks, 'fulfilment')));

        // Without an order nothing says whether they are one: both stand, and that is said.
        $this->parcel($van, '88', null, '2026-05-04T08:00:00Z', '2026-05-06T08:00:00Z');
        $this->parcel($other, '88', null, '2026-05-04T08:00:00Z', null);
        self::assertSame(['made' => 3, 'made delivered' => 2], self::ways($this->lookedAt($this->ownBooks, 'fulfilment')));
        self::assertContains('Parcels that two sources tell under one number and that may be one: 1.', self::sentences($this->look('process', $this->ownBooks, ['process' => 'fulfilment']), 'not_whole'));
    }

    public function test_what_began_long_ago_is_among_the_cases_while_it_is_open_or_ends_now(): void
    {
        ['gateway' => $pay, 'carrier' => $van] = $this->sources($this->ownBooks);

        foreach (['old' => '2026-01-05', 'late' => '2026-01-06', 'over' => '2026-01-07', 'new' => '2026-05-04'] as $key => $day) {
            $this->ordered($this->shop, $key, '40', $day, ['state' => 'shipped']);
            $this->charged($pay, "c-{$key}", '40', $day, ['order_key' => $key, 'order_number' => $key]);
            $this->parcel($van, "p-{$key}", $key, $day.'T10:00:00Z', ['old' => null, 'late' => '2026-05-06T08:00:00Z', 'over' => '2026-01-09T08:00:00Z', 'new' => '2026-05-06T08:00:00Z'][$key]);
        }

        $this->takeIn($this->shop, 'supplies', [['key' => 's1', 'state' => 'received', 'ordered_on' => '2026-01-01', 'received_on' => '2026-05-01'], ['key' => 's2', 'state' => 'ordered', 'ordered_on' => '2026-01-03']]);
        $this->tied($this->ownBooks, '2026-01-01', '2026-05-15');

        foreach (['order_to_cash' => 120 * 86_400, 'fulfilment' => 119 * 86_400 + 79_200, 'supplier_orders' => 120 * 86_400] as $process => $longest) {
            $its = $this->lookedAt($this->ownBooks, $process)->mined;
            self::assertSame([1, $longest], [$its->cases('open'), $its->told['time']['longest']], $process);
            self::assertSame($process === 'supplier_orders' ? 2 : 3, $its->cases(), 'What was over before these days is not among them.');
        }

        // A log cannot be looked through for what fell silent long ago, and that is said.
        $this->logged($this->shop, 'visit', ['v0' => [['came', '2026-01-05T08:00']], 'v1' => [['came', '2026-05-04T08:00'], ['left', '2026-05-04T09:00', ['is_end' => true]]]]);
        self::assertContains('A case nobody told anything of for more than 90 days before these days is not looked for.', self::sentences($this->look('process', $this->ownBooks, ['process' => 'told:visit']), 'not_whole'));
    }

    public function test_a_case_is_cut_off_by_the_first_day_of_its_own_log(): void
    {
        $second = $this->giveSource($this->accountOf($this->ownBooks, 'invented_pay'), $this->ownBooks, 'system', 'sys-2');
        $this->logged($this->shop, 'repair', ['m1' => [['in', '2026-03-02T08:00'], ['repaired', '2026-03-03T08:00'], ['handed_over', '2026-03-04T08:00', ['is_end' => true]]]]);
        $this->logged($second, 'repair', array_fill_keys(array_map(static fn (int $n): string => "x{$n}", range(1, 6)), [['repaired', '2026-05-10T08:00'], ['handed_over', '2026-05-10T10:00', ['is_end' => true]]]));
        $look = $this->lookedAt($this->ownBooks, 'told:repair');

        self::assertSame([6, 6, null], [$look->mined->cases(), $look->mined->cases('cut_start'), $look->mined->told['time']['median']]);
    }

    public function test_two_months_are_compared_only_where_both_were_read_whole(): void
    {
        $lines = static fn (string $from, int $days): array => array_map(static fn (int $n): array => ['key' => 'l'.($day = date('Y-m-d', strtotime($from.' +'.$n.' days'))), 'seen_at' => $day.'T08:00:00Z', 'service' => 'Invented hosting', 'category' => 'compute', 'on_day' => $day, 'amount' => '10', 'currency' => 'USD', 'kind' => 'usage'], range(0, $days - 1));
        $this->takeIn($this->shop, 'cost_lines', $lines('2026-03-31', 31));
        $of = fn (): array => array_values(self::rows($this->look('recurring', $this->ownBooks), 'by_service', 'last_month', 'month_before', 'grew'))[0];

        self::assertSame(['300 USD', '~10 USD', '-'], $of());
        $this->takeIn($this->shop, 'cost_lines', $lines('2026-03-01', 30));
        self::assertSame(['300 USD', '310 USD', '-3.2'], $of());
    }

    public function test_one_plan_told_by_two_sources_makes_the_sum_a_range(): void
    {
        $second = $this->giveSource($this->accountOf($this->ownBooks, 'invented_pay'), $this->ownBooks, 'system', 'sys-2');
        $plan = ['key' => 'r1', 'kind' => 'seat_plan', 'name' => 'Desk Tool', 'state' => 'on', 'seats' => 10, 'seats_used' => 2, 'price_month' => '50', 'currency' => 'USD'];
        $this->takeIn($this->shop, 'resources', [$plan, ['key' => 'r2', 'kind' => 'server', 'name' => 'old-box', 'state' => 'off', 'price_month' => '12', 'currency' => 'USD']]);
        $this->takeIn($second, 'resources', [$plan]);
        $tile = $this->look('unused', $this->ownBooks)['blocks']['sums']['tiles'][0]['value'];

        self::assertSame(['range', 52.0, 92.0], [$tile['state'], (float) $tile['low'], (float) $tile['high']], 'Eight free seats at 5 once or twice, and one box at 12.');
    }

    public function test_what_goes_with_a_long_time_is_told_in_words(): void
    {
        $cases = ['before' => [['in', '2026-04-01T08:00'], ['out', '2026-04-02T08:00', ['is_end' => true]]]];

        foreach (range(1, 40) as $n) {
            $cases["c{$n}"] = $n <= 20 ? [['in', '2026-05-04T08:00'], ['out', '2026-05-04T10:00', ['is_end' => true]]] : [['in', '2026-05-04T08:00'], ['in', '2026-05-06T08:00'], ['out', '2026-05-09T08:00', ['is_end' => true]]];
        }

        $this->logged($this->shop, 'repair', $cases);
        self::assertSame(['back' => ['A step was done again']], self::rows($this->look('process', $this->ownBooks, ['process' => 'told:repair']), 'goes_with', 'trait'));

        foreach (['en', 'ar'] as $locale) {
            foreach (['back', 'skipped', 'strange', 'out_of_place'] as $trait) {
                self::assertTrue(trans()->hasForLocale('enterprise_ops.traits.'.$trait, $locale), "{$trait} in {$locale}");
            }
        }
    }
}
