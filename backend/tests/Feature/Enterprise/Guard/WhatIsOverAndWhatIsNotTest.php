<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Guard;

use App\Domain\Access\Permissions as P;
use App\Domain\Fabric\Contracts\Covered;
use App\Jobs\Enterprise\LookForWhatIsOne;
use App\Models\StrategyGuardian;
use App\Models\StrategyIncident;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\LooksForAFigure;
use Tests\Support\MoneyOnItsWay;
use Tests\Support\WatchedByGuardians;
use Tests\TestCase;

/** A matter is over when it was looked for and not found, or when a person says so, and by nothing else. */
final class WhatIsOverAndWhatIsNotTest extends TestCase
{
    use LooksForAFigure;
    use MoneyOnItsWay;
    use RefreshDatabase;
    use WatchedByGuardians;

    public function test_what_was_judged_stays_judged_and_the_next_payout_and_movement_are_told_by_themselves(): void
    {
        $this->watchFrom();
        $this->everyDay('2026-05-20', '2026-06-20', fn (string $day) => $this->moved($this->of['bank'], 'n'.$day, '10', $day, 'x'));
        $this->moved($this->of['bank'], 'one', '900', '2026-06-01', 'who knows');
        $this->fails('bad', '125.500', '2026-06-10');
        $this->only('treasury');
        $this->look();
        $this->judge('money_unexplained');
        $this->judge('payout_late');
        $told = DB::table('notifications')->count();

        $this->morning('2026-06-16');
        self::assertSame(['found', 'closed'], [$this->checks('treasury')['payout_did_not_come'], $this->incident('payout_late')->state], 'The same payout is not back the next day.');
        self::assertSame($told, DB::table('notifications')->count());

        // Another one fails while the first is still among the days looked at. Only the new one is what it is about.
        $this->fails('worse', '88000', '2026-06-16');
        $this->moved($this->of['bank'], 'two', '-95000', '2026-06-10', 'somebody else');
        $this->morning('2026-06-19');
        [$payout, $movement] = [$this->incident('payout_late'), $this->incident('money_unexplained')];
        self::assertSame(['open', 'open'], [$payout->state, $movement->state]);
        self::assertSame('Money from Invented pay-1 did not come: 88000.000 KWD', $payout->titled['en']);
        self::assertStringContainsString('95', $movement->told['en']);
        self::assertFigureNowhere('900', $movement->told['en'], 'What was judged is not told again.');
        self::assertGreaterThan($told, DB::table('notifications')->count());

        // Judged again, neither of the two is back.
        $this->judge('payout_late');
        $this->morning('2026-06-20');
        self::assertSame('closed', $this->incident('payout_late')->state);
    }

    public function test_more_of_what_was_judged_is_told_again_once_there_is_twice_as_much(): void
    {
        $this->watchFrom();

        // This carrier hands over after two days. What it took on 20 May it still has.
        foreach (range(1, 12) as $at) {
            [$day, $later] = [CarbonImmutable::parse('2026-04-25')->addDays($at)->toDateString(), CarbonImmutable::parse('2026-04-27')->addDays($at)->toDateString()];
            $this->takeAtTheDoor('d'.$at, (string) (10 + $at), $day, ['cod_payout_key' => 'cod-'.$at]);
            $this->paidOut($this->of['carrier'], 'cod-'.$at, (string) (10 + $at), $later, [['cod', 'd'.$at, (string) (10 + $at), '1']], ['reference' => 'COD-'.$at, 'gross' => (string) (10 + $at), 'fees' => '0', 'expected_on' => $later]);
            $this->moved($this->of['bank'], 'm-'.$at, (string) (10 + $at), $later, 'COD-'.$at);
        }

        $this->sellsAtTheDoor('p1', '40');
        $this->only('treasury');
        $this->look();
        $this->judge('cod_overdue');

        $this->sellsAtTheDoor('p2', '25');
        $this->morning('2026-06-16');
        self::assertSame('closed', $this->incident('cod_overdue')->state, '65 is not twice 40.');
        $this->sellsAtTheDoor('p3', '15');
        $this->morning('2026-06-17');
        self::assertSame('open', $this->incident('cod_overdue')->state, '80 is.');
    }

    public function test_what_was_judged_and_gone_for_weeks_is_another_time_when_it_comes_back(): void
    {
        $this->watchFrom();
        $this->everyDay('2026-05-18', '2026-06-14', fn (string $day) => $this->sells($day, 3, '10.000', '14.000'));
        $this->everyDay('2026-06-15', '2026-08-20', fn (string $day) => $this->sells($day, 3));
        $this->everyDay('2026-08-21', '2026-09-10', fn (string $day) => $this->sells($day, 2, '10.000', '12.000'));
        $this->only('commerce');
        $this->look();
        $this->judge('sold_below_cost');
        $this->morning('2026-08-20');
        self::assertSame(['nothing', 'closed'], [$this->checks('commerce')['sold_below_its_cost'], $this->incident('sold_below_cost')->state]);
        $this->morning('2026-09-11');
        $one = $this->incident('sold_below_cost');
        self::assertSame(['found', 'open', 1], [$this->checks('commerce')['sold_below_its_cost'], $one->state, $one->reopened_times]);
        self::assertCount(1, $one->judged_before, 'What was said of the first time is kept.');
    }

    public function test_money_that_did_not_come_and_a_movement_nobody_explains_stay_until_they_are_put_right_however_old(): void
    {
        $this->watchFrom();
        $this->everyDay('2026-05-20', '2026-06-14', fn (string $day) => $this->moved($this->of['bank'], 'n'.$day, '10', $day, 'x'));
        $this->moved($this->of['bank'], 'big', '9000', '2026-06-01', 'who knows');
        $this->fails('bad', '125.500', '2026-06-01');
        $this->only('treasury');
        $this->look();
        $this->morning('2026-07-20');
        self::assertSame(['open', 'open'], [$this->incident('money_unexplained')->state, $this->incident('payout_late')->state]);
        self::assertStringContainsString('125.500', $this->incident('payout_late')->titled['en']);

        $this->fails('bad', '125.500', '2026-06-01', 'cancelled');
        $this->morning('2026-07-21');
        self::assertSame(['open', 'settled'], [$this->incident('money_unexplained')->state, $this->incident('payout_late')->state], 'What was put right is over.');
    }

    public function test_a_lot_that_passed_its_day_unsold_is_the_same_matter_until_the_store_no_longer_counts_it(): void
    {
        $this->watchFrom();
        $lies = fn (string $day, int $pieces) => $this->takeIn($this->of['table'], 'stock', [[
            'key' => $day.'/L-1', 'on_day' => $day, 'place_key' => 'main', 'place_name' => 'Invented store', 'place_kind' => 'own', 'sku' => 'SKU-1', 'product_key' => 'p1', 'lot' => 'L-1', 'expires_on' => '2026-06-16', 'on_hand' => $pieces, 'free' => $pieces, 'unit_value' => '2.000', 'currency' => 'KWD',
        ]]);
        $this->everyDay('2026-04-15', '2026-06-13', fn (string $day) => $this->sells($day, 1));
        $lies('2026-06-14', 400);
        LookForWhatIsOne::dispatchSync((int) $this->ours->id);
        $this->only('supply');
        $this->look();
        self::assertStringContainsString('will not be sold in time', $this->incident('lot_expires')->titled['en']);

        foreach (['2026-06-17', '2026-06-20'] as $day) {
            $lies(CarbonImmutable::parse($day)->subDay()->toDateString(), 397);
            $this->morning($day);
            $one = $this->incident('lot_expires');
            self::assertSame(['open', 'Lot L-1 of Article 1 is past its day'], [$one->state, $one->titled['en']]);
            self::assertStringContainsString('397', $one->told['en']);
        }

        $lies('2026-06-20', 0);
        $this->morning('2026-06-21');
        self::assertSame('settled', $this->incident('lot_expires')->state, 'What is no longer there is over.');
    }

    public function test_a_day_that_went_by_without_an_answer_is_told_as_that_until_the_other_side_says_what_became_of_it(): void
    {
        $this->watchFrom();
        $dispute = fn (string $state) => $this->takeIn($this->of['gateway'], 'disputes', [['key' => 'd-1', 'amount' => '40', 'currency' => 'KWD', 'state' => $state, 'opened_at' => '2026-06-10T08:00:00Z', 'answer_by' => '2026-06-17T08:00:00Z', 'seen_at' => now()->toIso8601String()]]);
        $server = fn (string $ends) => $this->takeIn($this->of['project'], 'resources', [['key' => 'srv-1', 'kind' => 'licence', 'name' => 'Invented licence', 'ends_on' => $ends, 'seen_at' => now()->toIso8601String()]]);
        $dispute('open');
        $server('2026-06-17');
        $this->only(['treasury', 'technology']);
        $this->look();
        $this->morning('2026-06-19');
        self::assertSame('A dispute of 40.000 KWD had to be answered by 17 June 2026', $this->incident('dispute_ends')->titled['en']);
        self::assertSame('Invented licence had to end on 17 June 2026', $this->incident('contract_ends')->titled['en']);
        self::assertSame(['open', 'open'], [$this->incident('dispute_ends')->state, $this->incident('contract_ends')->state]);

        $dispute('lost');
        $server('2027-06-17');
        $this->morning('2026-06-20');
        self::assertSame(['settled', 'settled'], [$this->incident('dispute_ends')->state, $this->incident('contract_ends')->state]);
    }

    public function test_what_rested_on_a_source_that_is_silent_for_months_stays_and_is_told_as_last_known(): void
    {
        $this->watchFrom();
        $this->takeIn($this->of['project'], 'incidents', [['key' => 'hole', 'kind' => 'security', 'severity' => 'critical', 'state' => 'open', 'opened_at' => '2026-05-01T01:00:00Z', 'count' => 2, 'seen_at' => '2026-06-14T06:00:00Z']]);
        $this->only('technology');
        $this->look();
        $said = fn (): string => $this->callAs($this->insider, 'GET', $this->guardAt('/incidents/'.$this->incident('warning_old')->id))->json('data.said.text');
        self::assertStringNotContainsString('Last known', $said());

        $this->reads(['project' => self::until('2026-06-15')]);

        foreach (['2026-06-20' => 'held', '2026-08-13' => 'does_not_apply', '2026-10-01' => 'does_not_apply'] as $day => $state) {
            $this->morning($day);
            self::assertSame([$state, 'open'], [$this->checks('technology')['warning_got_old'], $this->incident('warning_old')->state], $day);
        }

        self::assertStringStartsWith('Last known on 15 June 2026: ', $said());
    }

    public function test_what_one_store_told_before_it_fell_silent_is_not_over_because_another_is_still_read(): void
    {
        $this->watchFrom();
        $this->everyDay('2026-05-18', '2026-06-14', fn (string $day) => $this->sells($day, 2, '10.000', '14.000'));
        $this->everyDay('2026-05-18', '2026-10-10', fn (string $day) => $this->sells($day, 2, '10.000', '4.000', line: ['product_key' => 'p2', 'sku' => 'SKU-2', 'name' => 'Article 2'], in: $this->of['storeTwo']));
        $this->only('commerce');
        $this->look();
        self::assertSame('open', $this->incident('sold_below_cost')?->state, json_encode($this->checks('commerce')));
        $this->reads(['store' => self::until('2026-06-15')]);
        $this->morning('2026-10-11');
        self::assertSame(['nothing', 'open'], [$this->checks('commerce')['sold_below_its_cost'], $this->incident('sold_below_cost')->state]);
    }

    public function test_a_service_whose_watching_fell_silent_did_not_come_back_while_another_is_down(): void
    {
        $this->watchFrom();
        $down = fn (string $source, string $key, string $at): mixed => $this->takeIn($this->of[$source], 'incidents', [['key' => $key, 'service_key' => $key, 'kind' => 'outage', 'severity' => 'critical', 'state' => 'open', 'opened_at' => $at.'T01:00:00Z', 'seen_at' => $at.'T03:50:00Z']]);
        $down('project', 'api', '2026-06-15');
        $this->only('technology');
        $this->look();
        // Another source tells of its services from now on.
        $this->travelTo(CarbonImmutable::parse('2026-06-16 07:00', 'Asia/Kuwait'));
        $down('project', 'till', '2026-06-16');
        DB::table('fabric_incidents')->where('key', 'api')->update(['state' => 'unknown']);
        $this->look();
        self::assertSame('found', $this->checks('technology')['service_is_down']);
        self::assertSame(['open', 'open'], $this->unattended($this->ours, static fn (): array => StrategyIncident::query()->where('cause', 'service_down')->pluck('state')->all()));
    }

    public function test_work_that_waits_is_not_done_because_the_source_of_that_process_is_silent(): void
    {
        $this->watchFrom();
        $this->takeIn($this->of['carrier'], 'parcels', array_map(static function (int $n): array {
            $day = CarbonImmutable::parse('2026-05-20')->addDays($n % 12)->toDateString();

            return ['key' => 'p'.$n, 'direction' => 'out', 'state' => $n % 2 ? 'delivered' : 'in_transit', 'made_at' => $day.'T06:00:00Z', 'picked_at' => $day.'T08:00:00Z', ...($n % 2 ? ['delivered_at' => $day.'T12:00:00Z'] : [])];
        }, range(1, 24)));
        $this->takeIn($this->of['table'], 'supplies', array_map(static fn (int $n): array => [
            'key' => 's'.$n, 'number' => 'S-'.$n, 'supplier_key' => 'v1', 'supplier_name' => 'Invented mill', 'state' => 'ordered', 'ordered_on' => '2026-05-25', 'promised_on' => '2026-06-28', 'currency' => 'KWD',
            'children' => ['supply_lines' => [['key' => 'l1', 'sku' => 'SKU-1', 'name' => 'Article 1', 'quantity' => 5, 'unit_price' => '2', 'total' => '10']]],
        ], range(1, 12)));
        $this->only('excellence');
        $this->unattended($this->ours, static fn () => StrategyGuardian::query()->where('guardian', 'excellence')->update(['cadence' => 'daily']));
        $this->look();
        $waits = fn (): array => $this->unattended($this->ours, static fn (): array => StrategyIncident::query()->where('cause', 'work_waits')->orderBy('subject')->pluck('state', 'subject')->all());
        self::assertSame(['operations|waiting|fulfilment|picked_up' => 'open', 'operations|waiting|supplier_orders|ordered' => 'open'], $waits());

        $this->reads(['carrier' => self::until('2026-06-15')]);
        $this->morning('2026-06-18');
        self::assertSame('found', $this->checks('excellence')['work_waits'], 'The suppliers are still read.');
        self::assertSame(['open', 'open'], array_values($waits()));
    }

    public function test_a_store_that_is_not_read_any_more_is_no_fall_however_few_days_the_guardian_looks_at(): void
    {
        $this->watchFrom();
        $this->everyDay('2026-03-20', '2026-06-14', fn (string $day) => $this->sells($day, 2));
        $this->everyDay('2026-03-20', '2026-05-25', fn (string $day) => $this->sells($day, 4, in: $this->of['storeTwo']));
        $this->reads(['storeTwo' => self::until('2026-05-25')]);
        $this->only('commerce');
        $this->turnOn('commerce', as: ['look_back_days' => 7]);
        $this->look();
        self::assertSame('held', $this->checks('commerce')['store_sales_fell']);
        self::assertNull($this->incident('sales_fall'));

        // By then the middle of the weeks before is of the store that is read, and the question has an answer again.
        $this->everyDay('2026-06-15', '2026-07-10', fn (string $day) => $this->sells($day, 2));
        $this->morning('2026-07-11');
        self::assertSame('nothing', $this->checks('commerce')['store_sales_fell']);
    }

    public function test_what_nobody_took_and_nobody_can_see_now_is_told_as_what_was_last_known(): void
    {
        $this->watchFrom();
        $this->takeIn($this->of['project'], 'incidents', [['key' => 'api', 'service_key' => 'api', 'kind' => 'outage', 'severity' => 'critical', 'state' => 'open', 'opened_at' => '2026-06-15T01:00:00Z', 'seen_at' => '2026-06-15T03:50:00Z']]);
        $this->only(['technology', 'enterprise']);
        $this->look();
        $this->reads(['project' => self::until('2026-06-14')]);
        $this->morning('2026-06-18');
        $told = DB::table('notifications')->where('level', 2)->orderByDesc('id')->first();
        self::assertSame('Nobody took this yet, and nobody can say whether it still is so: api is down', $told->title);
        self::assertStringStartsWith('Last known on 15 June 2026: ', $told->body);
        self::assertStringEndsWith('so nobody can say whether it still is so.', $told->body);
    }

    public function test_a_guardian_that_is_off_or_does_not_ask_any_more_holds_nothing_open(): void
    {
        $this->watchFrom();
        $this->less('2026-05-18', '2026-06-14', '2026-04-20', '5.500', '3');
        $this->only(['commerce', 'marketing']);
        $this->look();
        self::assertSame(['critical', ['commerce', 'marketing']], [$this->incident('margin_erodes')->severity, array_keys($this->incident('margin_erodes')->parts)]);

        $this->only('marketing');
        $this->less('2026-05-18', '2026-06-15', '2026-06-15', '5.500', '3');
        $this->morning('2026-06-16');
        self::assertSame(['marketing'], array_keys($this->incident('margin_erodes')->parts), 'Whoever is off tells nothing of today.');

        // Commerce sees it once more, and is then not asked about it. With advertising as before it is over.
        $this->only(['commerce', 'marketing']);
        $this->less('2026-05-18', '2026-06-16', '2026-06-16', '5.500', '3');
        $this->morning('2026-06-17');
        self::assertArrayHasKey('commerce', $this->incident('margin_erodes')->parts);
        $this->unattended($this->ours, static fn () => StrategyGuardian::query()->where('guardian', 'commerce')->update(['left_out' => json_encode(['less_is_left_of_a_sale'])]));
        $this->less('2027-01-01', '2026-09-06', '2026-07-01', '4.000', '1');
        $this->morning('2026-09-07');
        self::assertSame('settled', $this->incident('margin_erodes')->state);
    }

    public function test_among_equals_whoever_sells_tells_the_whole_and_keeps_the_matter(): void
    {
        $this->watchFrom();
        $this->less('2026-05-18', '2026-06-14', '2026-04-20', '4.400', '1.8');
        $seller = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_COMMERCE, P::FINANCE_VIEW_PROFIT], [$this->books['ours']->id]));
        $this->only('commerce');
        $this->look();
        $this->only(['commerce', 'marketing']);
        $this->less('2026-05-18', '2026-06-15', '2026-06-15', '4.400', '1.8');
        $this->morning('2026-06-16');
        $one = $this->incident('margin_erodes');
        self::assertSame(['medium', 'medium'], array_values(array_map(static fn (array $part): string => $part['severity'], $one->parts)));
        self::assertStringStartsWith('Of a sale ', $one->titled['en']);
        $this->callAs($seller, 'GET', $this->guardAt('/incidents/'.$one->id))->assertOk();
    }

    public function test_a_bill_of_which_nothing_is_known_before_is_neither_new_nor_dearer(): void
    {
        $this->watchFrom();
        $line = fn (string $source, string $name, string $from, string $amount): mixed => $this->everyDay($from, '2026-06-14', fn (string $day) => $this->takeIn($this->of[$source], 'cost_lines', [['key' => $name.$day, 'on_day' => $day, 'seen_at' => $day.'T06:00:00Z', 'service' => $name, 'category' => 'compute', 'kind' => 'usage', 'amount' => $amount, 'currency' => 'KWD', 'project_key' => 'L']]));
        $line('table', 'Old hosting', '2026-04-15', '2');
        $line('project', 'Cloud that ran for years', '2026-06-01', '9');
        $this->only('technology');
        $since = static fn (string $day): Closure => static fn (int $source, string $dataset): Covered => new Covered($source, $dataset, Covered::WHOLE, CarbonImmutable::parse($day), CarbonImmutable::now(), wholeAt: CarbonImmutable::now());
        $this->reads(['project' => $since('2026-06-01')]);
        $this->look();
        self::assertNull($this->incident('cloud_cost_jumps'));
        self::assertNotSame('nothing', $this->checks('technology')['tool_costs_jump']);

        // Where the days before are known and empty, it is new.
        $this->reads();
        $this->morning('2026-06-16');
        self::assertSame('open', $this->incident('cloud_cost_jumps')?->state);
    }

    public function test_advertising_of_which_nothing_is_known_before_takes_nothing_from_a_sale(): void
    {
        $this->watchFrom();
        $this->less('2026-05-18', '2026-06-14', '2026-04-20', '4.000', '6');
        $this->only(['commerce', 'marketing']);
        $this->reads(['ads' => static fn (int $source, string $dataset): Covered => new Covered($source, $dataset, Covered::WHOLE, CarbonImmutable::parse('2026-05-18'), CarbonImmutable::now(), wholeAt: CarbonImmutable::now())]);
        $this->look();
        self::assertSame(['nothing', 'held'], [$this->checks('commerce')['less_is_left_of_a_sale'], $this->checks('marketing')['less_is_left_by_advertising']]);
        self::assertNull($this->incident('margin_erodes'));
    }

    private function morning(string $day): void
    {
        $this->travelTo(CarbonImmutable::parse($day.' 07:00', 'Asia/Kuwait'));
        $this->look();
    }

    private function judge(string $cause): void
    {
        $this->callAs($this->insider, 'POST', $this->guardAt('/incidents/'.$this->incident($cause)->id.'/close'), ['verdict' => 'known', 'note' => 'Known to us.'])->assertOk();
    }

    private function fails(string $key, string $amount, string $day, string $state = 'failed'): void
    {
        $this->paidOut($this->of['gateway'], $key, $amount, $day, as: ['state' => $state, 'reference' => 'R-'.$key, 'expected_on' => CarbonImmutable::parse($day)->addDay()->toDateString(), 'seen_at' => now()->toIso8601String()]);
    }

    /** A parcel paid at the door on 20 May whose carrier still has the money. */
    private function sellsAtTheDoor(string $key, string $amount): void
    {
        $this->takeAtTheDoor($key, $amount, '2026-05-20');
        $this->reconciled($this->ours, '2026-04-20', '2026-06-14');
    }

    /** @param  array<string, mixed>  $as */
    private function takeAtTheDoor(string $key, string $amount, string $day, array $as = []): void
    {
        $this->takeIn($this->of['carrier'], 'parcels', [['key' => $key, 'direction' => 'out', 'order_number' => 'N-'.$key, 'state' => 'delivered', 'made_at' => $day.'T06:00:00Z', 'delivered_at' => $day.'T08:00:00Z', 'cod_collected_at' => $day.'T08:00:00Z', 'seen_at' => '2026-06-14T08:00:00Z', 'cod_amount' => $amount, 'cod_currency' => 'KWD', 'currency' => 'KWD', ...$as]]);
    }

    /** What is left of a sale, dearer goods and dearer advertising from a day on. */
    private function less(string $since, string $until, string $from, string $cost, string $spend): void
    {
        $this->everyDay($from, $until, function (string $day) use ($since, $spend, $cost): void {
            $isDear = $day >= $since;
            $this->sells($day, 2, cost: $isDear ? $cost : '4.000');
            $this->spends($day, $day, $isDear ? $spend : '1');
        });
    }

    private static function until(string $day): Closure
    {
        $end = CarbonImmutable::parse($day.' 23:59:59', 'Asia/Kuwait');

        return static fn (int $source, string $dataset): Covered => new Covered($source, $dataset, Covered::HALTED, CarbonImmutable::parse('2025-01-01'), $end, wholeAt: $end, why: 'needs_authority');
    }

    /** The goods cost more and advertising twice as much, a quarter came back, and the price of a piece stayed. */
    public function test_a_fall_of_what_is_left_is_laid_to_what_moved_and_not_to_what_came_back(): void
    {
        $this->watchFrom();
        $with = ['tax' => '1.500', 'is_tax_inside' => true];
        $this->everyDay('2026-04-20', '2026-05-17', fn (string $day) => $this->sells($day, 2, '11.500', '4.000', $with, ['tax' => '1.500']));
        $this->everyDay('2026-05-18', '2026-06-14', fn (string $day) => $this->sells($day, 2, '11.500', '6.000', $with, ['tax' => '1.500']));
        $this->spends('2026-04-20', '2026-05-17', '2');
        $this->spends('2026-05-18', '2026-06-14', '4');
        $this->everyDay('2026-05-18', '2026-06-14', function (string $day): void {
            if ((int) substr($day, -2) % 2 === 0) {
                $this->takeIn($this->of['store'], 'returns', [['key' => 'r-'.$day, 'order_key' => $day.'-1', 'kind' => 'return', 'stage' => 'refunded', 'currency' => 'KWD', 'amount' => '11.500', 'is_restocked' => true, 'made_at' => $day.'T15:00:00Z', 'closed_at' => $day.'T15:00:00Z',
                    'children' => ['return_lines' => [['key' => 'a', 'line_key' => 'l1', 'sku' => 'SKU-1', 'quantity' => 1, 'amount' => '11.500', 'condition' => 'sellable']]]]]);
            }
        });

        [$found] = $this->ask('less_is_left_of_a_sale');
        // 15 are kept of 20 a day on half the days: 40 went for the goods and 10 for advertising out of a hundred, and it is 60 and 26.7 now.
        self::assertSame('Of a sale 36.7 points less are left', $found->title['en']);
        self::assertStringContainsString('Neither the price nor what the stores keep is the reason.', $found->body['en']);
    }
}
