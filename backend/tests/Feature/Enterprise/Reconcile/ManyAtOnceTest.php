<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Reconcile;

use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Reconcile\Cases;
use App\Domain\Fabric\Reconcile\Reconciling;
use App\Domain\Fabric\Reconcile\Tying;
use App\Jobs\Enterprise\HearWhatHappened;
use App\Jobs\Enterprise\TieWhatFollows;
use App\Models\ConnectSource;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\MoneyOnItsWay;
use Tests\TestCase;

/** One payout of a thousand orders in three currencies, a month of a hundred thousand orders, and what is looked at when something new comes in. */
final class ManyAtOnceTest extends TestCase
{
    use EnterpriseWorld;
    use MoneyOnItsWay;
    use RefreshDatabase;

    private const MOST_MS = 700;

    private const MOST_SECONDS = 120;

    /** @var array<string, ConnectSource> */
    private array $at;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-25 09:00:00');
        $this->openTheEnterprise();
        $this->at = $this->sources($this->ours);
        $this->allWasRead();
    }

    #[Test]
    public function a_payout_of_a_thousand_orders_in_three_currencies_is_three_answers_and_the_one_that_is_missing_is_found(): void
    {
        [$orders, $charges, $items] = [[], [], []];

        for ($n = 1; $n <= 1000; $n++) {
            $currency = ['KWD', 'SAR', 'AED'][$n % 3];
            $orders[] = ['key' => 'o-'.$n, 'number' => (string) (5000 + $n), 'placed_at' => '2026-05-10T08:00:00Z', 'state' => 'confirmed', 'payment_state' => 'paid', 'currency' => $currency, 'total' => '10'];
            $charges[] = ['key' => 'p-'.$n, 'order_number' => (string) (5000 + $n), 'made_at' => '2026-05-10T09:00:00Z', 'state' => 'captured', 'amount' => '10', 'captured' => '10', 'fee' => '0.5', 'currency' => $currency];
            $items[] = ['key' => 'i-'.$n, 'kind' => 'charge', 'for_kind' => 'charge', 'for_key' => 'p-'.$n, 'amount' => $currency === 'KWD' ? '10' : ($currency === 'SAR' ? '0.82' : '0.84'), 'fee' => $currency === 'KWD' ? '0.5' : '0', 'currency' => 'KWD'];
        }

        foreach (array_chunk($orders, 250) as $some) {
            $this->takeIn($this->at['store'], 'orders', $some);
        }

        foreach (array_chunk($charges, 250) as $some) {
            $this->takeIn($this->at['gateway'], 'charges', $some);
        }

        // 333 of 9.5, 334 of 0.82, 333 of 0.84: 3,717.10. The payer says two less.
        $this->paidOut($this->at['gateway'], 'po-1', '3715.1', '2026-05-14', [], ['children' => ['payout_items' => $items]]);
        $this->reconciled($this->ours, '2026-05-01', '2026-05-25');

        $this->assertSame([['order', 'charge', 1000], ['charge', 'payout', 1000]], [['order', 'charge', $this->pairs('order', 'charge')], ['charge', 'payout', $this->pairs('charge', 'payout')]]);
        $case = $this->caseOf($this->ours, 'payment_payout', 'po-1');
        $this->assertSame(['3717.100000', '3715.100000', '2.000000', 'open'], [$case->expected, $case->observed, $case->difference, $case->state]);
        $this->assertSame(['KWD' => '3330.000000', 'SAR' => '3340.000000', 'AED' => '3330.000000'], DB::table('fabric_charges')->groupBy('currency')->orderByRaw("array_position(array['KWD', 'SAR', 'AED'], currency::text)")->selectRaw('currency::text as currency, sum(captured)::text as amount')->pluck('amount', 'currency')->all());
    }

    #[Test]
    public function a_month_of_a_hundred_thousand_orders_is_tied_within_two_minutes_and_its_cases_are_read_at_once(): void
    {
        // Who hears of the cases that open is a job of its own, after this one. It is not part of what is measured.
        Queue::fake([HearWhatHappened::class]);
        $this->aMonth(100_000);
        $since = hrtime(true);
        $month = new Span(CarbonImmutable::parse('2026-05-01'), CarbonImmutable::parse('2026-05-31'));
        $this->unattended($this->ours, function () use ($month): void {
            app(Tying::class)->work((int) $this->ours->id, $month);
            app(Cases::class)->look((int) $this->ours->id, $month);
        });
        $took = intdiv(hrtime(true) - $since, 1_000_000_000);
        $this->assertSame([100_000, 99_000], [$this->pairs('order', 'charge'), $this->pairs('charge', 'payout')]);
        $this->assertGreaterThan(400, DB::table('fabric_cases')->count());
        $this->assertLessThan(self::MOST_SECONDS, $took);

        // Again it writes nothing, and what stands already does not make it longer.
        $steps = DB::table('fabric_case_steps')->count();
        $since = hrtime(true);
        $this->unattended($this->ours, function () use ($month): void {
            $this->assertTrue(app(Tying::class)->work((int) $this->ours->id, $month)->isNothing());
            app(Cases::class)->look((int) $this->ours->id, $month);
        });
        $again = intdiv(hrtime(true) - $since, 1_000_000_000);
        $this->assertSame($steps, DB::table('fabric_case_steps')->count());
        $this->assertLessThan(self::MOST_SECONDS, $again);

        $this->actingAs($this->owner);
        $at = "/api/v1/enterprise/companies/{$this->ours->id}/cases";
        $this->getJson($at.'?size=1')->assertOk();

        foreach (['', '?kind=payout_bank', '?state=open&sort=age&page=3', '?least=5&currency=KWD'] as $asked) {
            $this->withinTime($at.$asked);
        }

        $this->withinTime($at.'/'.$this->getJson($at)->json('data.0.id'));
    }

    #[Test]
    public function only_the_days_something_came_in_for_are_gone_over_and_the_first_time_all_of_them(): void
    {
        $this->ordered($this->at['store'], '1001', '300', '2026-03-10');
        $this->charged($this->at['gateway'], 'p-1', '300', '2026-03-10', ['order_number' => '1001']);
        $new = fn () => $this->unattended($this->ours, fn () => app(Reconciling::class)->whatIsNew((int) $this->ours->id));
        $this->assertSame(1, $new()->made);
        $this->assertTrue($new()->isNothing());

        // Were that day looked at again, its tie would come back.
        $this->travelTo('2026-05-26 08:00:00');
        $new();
        DB::table('fabric_ties')->delete();
        $this->travelTo('2026-05-26 09:00:00');
        $this->ordered($this->at['store'], '1002', '50', '2026-04-02');
        $this->charged($this->at['gateway'], 'p-2', '50', '2026-04-02', ['order_number' => '1002']);
        $this->assertSame(1, $new()->made);
    }

    #[Test]
    public function the_work_goes_company_by_company_and_only_where_the_center_is_on(): void
    {
        Queue::fake();
        $this->sources($this->theirs);
        $this->turnTheEnterprise(false, $this->theirs);
        $this->artisan('premier:ties-work')->expectsOutputToContain('1 companies are looked at.')->assertOk();
        Queue::assertPushed(TieWhatFollows::class, 1);
        Queue::assertPushed(TieWhatFollows::class, fn (TieWhatFollows $job): bool => $job->company === (int) $this->ours->id && $job->days === null);
        $this->assertLessThan(config('queue.connections.redis.retry_after', 99_999), (new TieWhatFollows(1))->timeout);
    }

    private function pairs(string $from, string $to): int
    {
        return DB::table('fabric_ties')->where(['from_kind' => $from, 'to_kind' => $to, 'state' => 'tied'])->whereNull('valid_to')->count();
    }

    /** Orders and payments of every day, a payout for each day and one in a hundred payments in none, and movements for nine of ten payouts. */
    private function aMonth(int $orders): void
    {
        // The keys of others are given by hand and right. Asking after each would only measure the test.
        DB::statement('set local session_replication_role = replica');
        $of = [(int) $this->ours->id, (int) $this->at['store']->id];
        $day = "('2026-05-01'::date + (n % 28))";
        DB::insert("insert into fabric_orders (legal_entity_id, connect_source_id, key, revision, fabric_record_id, seen_at, taken_at, on_day, number, placed_at, state, payment_state, currency, total) select ?, ?, 'o' || n, 1, n, now(), now(), {$day}, (100000 + n)::text, {$day} + interval '9 hours', 'confirmed', 'paid', 'KWD', 10 + n % 90 from generate_series(1, ?::int) n", [...$of, $orders]);
        $of = [(int) $this->ours->id, (int) $this->at['gateway']->id];
        DB::insert("insert into fabric_charges (legal_entity_id, connect_source_id, key, revision, fabric_record_id, seen_at, taken_at, on_day, state, amount, captured, currency, fee, order_number, made_at, expected_on) select ?, ?, 'p' || n, 1, 1000000 + n, now(), now(), {$day}, 'captured', 10 + n % 90, case when n % 200 = 0 then 9 + n % 90 else 10 + n % 90 end, 'KWD', 0.25, (100000 + n)::text, {$day} + interval '9 hours', {$day} + 3 from generate_series(1, ?::int) n", [...$of, $orders]);
        DB::insert("insert into fabric_payouts (id, legal_entity_id, connect_source_id, key, revision, fabric_record_id, seen_at, taken_at, on_day, state, made_on, expected_on, amount, currency, reference) select 9000000 + n, ?, ?, 'po' || n, 1, 9000000 + n, now(), now(), {$day}, 'paid', {$day}, {$day} + 2, 1, 'KWD', 'BATCH-REF-' || (70000 + n) from generate_series(0, 279) n", $of);
        DB::insert("insert into fabric_payout_items (legal_entity_id, connect_source_id, parent_id, key, kind, for_kind, for_key, amount, fee, net, currency) select ?, ?, 9000000 + n % 280, 'i' || n, 'charge', 'charge', 'p' || n, case when n % 200 = 0 then 9 + n % 90 else 10 + n % 90 end, 0.25, null, 'KWD' from generate_series(1, ?::int) n where n % 100 <> 7", [...$of, $orders]);
        DB::update('update fabric_payouts p set amount = (select sum(i.amount - i.fee) from fabric_payout_items i where i.parent_id = p.id)');
        DB::insert("insert into fabric_movements (legal_entity_id, connect_source_id, key, revision, fabric_record_id, seen_at, taken_at, on_day, state, booked_on, amount, currency, kind, reference) select ?, ?, 'm-' || p.key, 1, 9500000 + p.id, now(), now(), p.on_day + 2, 'booked', p.on_day + 2, p.amount, 'KWD', 'payout', p.reference from fabric_payouts p where p.id % 10 <> 3", [(int) $this->ours->id, (int) $this->at['bank']->id]);
        DB::statement('set local session_replication_role = origin');

        foreach (['orders', 'charges', 'payouts', 'payout_items', 'movements'] as $table) {
            DB::statement('analyze fabric_'.$table);
        }
    }

    /** The best of three: what else the machine does is not what is measured. */
    private function withinTime(string $address): void
    {
        $took = [];

        for ($turn = 0; $turn < 3; $turn++) {
            $since = hrtime(true);
            $this->getJson($address)->assertOk();
            $took[] = intdiv(hrtime(true) - $since, 1_000_000);
        }

        $this->assertLessThan(self::MOST_MS, min($took), $address.' took '.implode(', ', $took).' ms');
    }
}
