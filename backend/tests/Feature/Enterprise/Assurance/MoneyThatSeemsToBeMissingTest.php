<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Assurance;

use App\Domain\Enterprise\Assurance\Leaks;
use App\Domain\Enterprise\Contracts\WhatWasPromisedUs;
use App\Jobs\Enterprise\LookWhatCameOfIt;
use App\Models\AuditLog;
use App\Models\EnterpriseLeak;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ImprovementsOfTheWorld;
use Tests\TestCase;

final class MoneyThatSeemsToBeMissingTest extends TestCase
{
    use ImprovementsOfTheWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheLedger();
        $this->at = $this->sources($this->ownBooks);
        $this->allWasRead();
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: string|null}> */
    public static function orders(): iterable
    {
        yield 'delivered long ago and not paid' => [['placed_at' => '2026-03-01T08:00:00Z', 'delivered_at' => '2026-03-03T08:00:00Z', 'payment_state' => 'unpaid'], 'open: suspected 100'];
        yield 'delivered last week' => [['placed_at' => '2026-05-04T08:00:00Z', 'delivered_at' => '2026-05-06T08:00:00Z', 'payment_state' => 'unpaid'], 'explained: timing 100'];
        yield 'nobody knows whether it was paid' => [['placed_at' => '2026-03-01T08:00:00Z', 'payment_state' => 'unknown'], 'explained: too_little_evidence 100'];
        yield 'paid' => [['placed_at' => '2026-03-01T08:00:00Z', 'payment_state' => 'paid'], null];
        yield 'cancelled' => [['placed_at' => '2026-03-01T08:00:00Z', 'payment_state' => 'unpaid', 'state' => 'cancelled'], null];
        yield 'a test' => [['placed_at' => '2026-03-01T08:00:00Z', 'payment_state' => 'unpaid', 'is_test' => true], null];
    }

    /** @param  array<string, mixed>  $as */
    #[DataProvider('orders')]
    public function test_an_order_is_suspected_only_where_nothing_makes_it_right(array $as, ?string $found): void
    {
        $this->ordered($this->at['store'], '1001', '100', substr($as['placed_at'], 0, 10), $as);
        $this->lookForIt();
        self::assertSame($found === null ? [] : ['order_unpaid 1001 | '.$found.' KWD'], $this->leaks());
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: string}> */
    public static function subscriptions(): iterable
    {
        yield 'a period without a bill' => [[], 'open: suspected 30'];
        yield 'still a trial' => [['state' => 'trial', 'trial_ends_at' => '2026-05-20T00:00:00Z'], 'explained: trial 30'];
        yield 'given for nothing' => [['reduction' => '30'], 'explained: credit 30'];
        yield 'began the day before yesterday' => [['from_at' => '2026-05-14T00:00:00Z', 'to_at' => '2026-06-14T00:00:00Z'], 'explained: timing 30'];
    }

    /** @param  array<string, mixed>  $as */
    #[DataProvider('subscriptions')]
    public function test_a_subscription_without_a_bill_is_asked_about_first(array $as, string $found): void
    {
        $this->subscribed($as);
        $this->lookForIt();
        self::assertSame(['subscription_unbilled sub-1 | '.$found.' KWD'], $this->leaks());
    }

    /** Days that were agreed on are no leak, and the day after they are over it is one. */
    public function test_a_grace_period_is_no_leak(): void
    {
        $this->agreed(grace: 14);
        $this->subscribed(['from_at' => '2026-05-04T00:00:00Z', 'to_at' => '2026-06-04T00:00:00Z']);
        $this->lookForIt();
        self::assertSame(['subscription_unbilled sub-1 | explained: grace 30 KWD'], $this->leaks());
        self::assertSame([], self::rows($this->see(), 'one_by_one', 'about'));
        self::assertSame([['Within the days that were agreed', '1', '30 KWD']], array_values(self::rows($this->see(), 'no_leak', 'reason', 'cases', 'amount')));

        $this->travelTo('2026-05-20 09:00:00');
        $this->allWasRead();
        $this->lookForIt();
        self::assertSame(['subscription_unbilled sub-1 | open: suspected 30 KWD'], $this->leaks());

        // Billed is not paid. What came in is counted when it came in.
        $this->billed('b-1', '30', '2026-05-04', ['state' => 'open', 'issued_at' => '2026-05-20T06:00:00Z', 'due_on' => '2026-06-01']);
        $this->lookForIt();
        self::assertSame(['bill_unpaid b-1 | explained: grace 30 KWD', 'subscription_unbilled sub-1 | settled: suspected 30 KWD'], $this->leaks());
        $this->billed('b-1', '30', '2026-05-04', ['state' => 'paid', 'issued_at' => '2026-05-20T06:00:00Z', 'paid' => '30', 'paid_at' => '2026-05-20T07:00:00Z', 'seen_at' => '2026-05-20T08:00:00Z']);
        $this->lookForIt();
        self::assertSame(['subscription_unbilled sub-1 | settled: suspected 30 KWD, back 30'], $this->leaks());
    }

    public function test_a_bill_below_the_price_and_one_past_its_day(): void
    {
        $this->subscribed([]);
        $this->billed('b-1', '25', '2026-05-01', ['state' => 'paid', 'paid' => '25']);
        $this->billed('b-2', '40', null, ['state' => 'open', 'issued_at' => '2026-04-01T08:00:00Z', 'due_on' => '2026-04-15', 'subscription_key' => null]);
        $this->billed('b-3', '9', null, ['state' => 'written_off', 'issued_at' => '2026-04-01T08:00:00Z', 'due_on' => '2026-04-15', 'subscription_key' => null]);
        $this->lookForIt();
        self::assertSame(['bill_unpaid b-2 | open: suspected 40 KWD', 'bill_unpaid b-3 | explained: written_off 9 KWD', 'billed_too_little sub-1 | open: suspected 5 KWD'], $this->leaks());

        // A part of a bill that comes in is back, and the rest is still missing.
        $this->billed('b-2', '40', null, ['state' => 'open', 'issued_at' => '2026-04-01T08:00:00Z', 'due_on' => '2026-04-15', 'subscription_key' => null, 'paid' => '15', 'seen_at' => '2026-05-16T07:00:00Z']);
        $this->lookForIt();
        self::assertSame('bill_unpaid b-2 | open: suspected 25 KWD, back 15', $this->leaks()[0]);
    }

    /** Delivered by the word of the books, and nobody wrote an invoice: a question for a person, and no invoice of ours. */
    public function test_a_service_that_was_delivered_and_not_invoiced_is_asked_about(): void
    {
        $books = $this->books['ours'];
        $sold = static fn (int $id, string $on, string $delivered): array => [
            'odoo_connection_id' => $books->odoo_connection_id, 'odoo_id' => $id, 'company_id' => $books->id, 'name' => 'SO/'.$id, 'date_order' => $on.' 08:00:00', 'state' => 'sale', 'invoice_status' => 'to invoice', 'delivery_status' => $delivered,
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD', 'amount_untaxed' => '90', 'amount_tax' => '0', 'amount_total' => '90', 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ];
        DB::table('sales_orders')->insert([$sold(7001, '2026-03-02', 'full'), $sold(7002, '2026-05-10', 'full'), $sold(7003, '2026-03-02', 'partial')]);
        $invoices = DB::table('invoices')->count();
        $this->lookForIt($this->ours);
        self::assertSame(['service_uninvoiced 7001 | open: suspected 90 KWD', 'service_uninvoiced 7002 | explained: timing 90 KWD'], $this->leaks($this->ours));

        $leak = EnterpriseLeak::query()->withoutGlobalScopes()->where('about_key', '7001')->sole();
        $this->act('leaks/follow', ['kind' => 'leak', 'id' => $leak->id, 'area' => 'commerce'], at: $this->ours)->assertCreated()->assertJsonPath('data.kind', 'leak');
        self::assertSame($invoices, DB::table('invoices')->count(), 'What is missing is asked about. Nothing is written into the books.');

        // Invoiced for a part and paid for it: that part is back, and the rest is still asked about.
        DB::table('invoices')->insert(['odoo_connection_id' => $books->odoo_connection_id, 'odoo_id' => 7101, 'company_id' => $books->id, 'name' => 'INV/7101', 'invoice_origin' => 'SO/7001', 'move_type' => 'out_invoice', 'state' => 'posted', 'invoice_date' => '2026-05-15', 'date' => '2026-05-15', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD', 'amount_untaxed' => '40', 'amount_tax' => '0', 'amount_total' => '40', 'amount_residual' => '0', 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->lookForIt($this->ours);
        self::assertSame('service_uninvoiced 7001 | open: suspected 50 KWD, back 40', $this->leaks($this->ours)[0]);
    }

    public function test_a_reduction_is_laid_beside_what_its_code_allows(): void
    {
        $this->takeIn($this->at['store'], 'promotions', [['key' => 'c-1', 'code' => 'SPRING', 'kind' => 'percent', 'value' => '10', 'starts_at' => '2026-04-01T00:00:00Z', 'ends_at' => '2026-05-01T00:00:00Z', 'state' => 'ended', 'is_platform_paid' => false, 'seen_at' => '2026-04-01T00:00:00Z']]);
        $this->ordered($this->at['store'], 'fits', '90', '2026-04-10', ['goods' => '100', 'reduction' => '10', 'coupon' => 'spring']);
        $this->ordered($this->at['store'], 'too-much', '75', '2026-04-10', ['goods' => '100', 'reduction' => '25', 'coupon' => 'SPRING']);
        $this->ordered($this->at['store'], 'too-late', '90', '2026-05-10', ['goods' => '100', 'reduction' => '10', 'coupon' => 'SPRING']);
        $this->lookForIt();
        self::assertSame(['reduction_over too-late | open: suspected 10 KWD', 'reduction_over too-much | open: suspected 15 KWD'], $this->leaks());
    }

    /** Without an agreement nothing is compared, and the page says so. With one, only what is above it is suspected. */
    public function test_what_nobody_agreed_on_is_not_known(): void
    {
        $this->charged($this->at['gateway'], 'p-1', '100', '2026-05-11', ['fee' => '4']);
        $this->charged($this->at['gateway'], 'p-2', '100', '2026-05-12', ['fee' => '2']);
        $this->lookForIt();
        self::assertSame([], $this->leaks());
        self::assertStringContainsString('No verified agreement', json_encode($this->see()['gaps']));

        $this->agreed(percent: '2');
        $this->lookForIt();
        self::assertSame(['commission_over commission | open: suspected 2 KWD', 'credit_missing volume-1 | open: suspected 12 KWD'], $this->leaks());
        self::assertStringNotContainsString('No verified agreement', json_encode($this->see()['gaps']));
    }

    public function test_what_is_missing_stands_by_where_it_is_and_is_never_added(): void
    {
        $this->ordered($this->at['store'], '1001', '100', '2026-03-01', ['payment_state' => 'unpaid']);
        $this->subscribed([]);
        $this->shortPayout();
        $this->lookForIt();
        $told = $this->see();
        self::assertSame(['billed' => '30 KWD', 'collected' => '100 KWD', 'settled' => '7 KWD', 'taken' => '0 KWD', 'recovered' => '0 KWD', 'verified' => '-'], self::tiles($told, 'missing'));
        self::assertSame(3, $told['blocks']['one_by_one']['all']);
        self::assertSame(['Nobody follows it'], array_values(array_unique(array_column(self::rows($told, 'one_by_one', 'done'), 0))));

        // Selling sees what it sold, and nothing of a payout.
        self::assertSame(['billed', 'collected', 'taken', 'recovered', 'verified'], array_keys(self::tiles($this->see('commerce'), 'missing')));
    }

    public function test_to_let_go_of_it_takes_two(): void
    {
        $leak = $this->oneMissing();
        $asked = $this->act("leaks/{$leak->id}/accept", ['lock_version' => 1, 'why' => 'The customer moved away'])->assertOk()->json('data');
        self::assertSame(['open', []], [$asked['state'], array_values(array_intersect($asked['may'], ['accept']))]);
        $this->act("leaks/{$leak->id}/accept", ['lock_version' => $asked['lock_version'], 'why' => 'Again'])->assertStatus(409);
        $request = $this->lastAsked();
        $this->answer($request, $this->insider)->assertStatus(422);
        $this->answer($request, $this->other)->assertOk();
        self::assertSame(['order_unpaid 1001 | accepted: suspected 100 KWD'], $this->leaks());
        self::assertSame(['enterprise.leak.asked', 'enterprise.leak.accepted'], AuditLog::query()->where('action', 'like', 'enterprise.leak.%')->orderBy('id')->pluck('action')->all());

        // Found again it stays let go, and more than was let go is a new question.
        $this->lookForIt();
        self::assertSame(['order_unpaid 1001 | accepted: suspected 100 KWD'], $this->leaks());
        $this->ordered($this->at['store'], '1001', '130', '2026-03-01', ['payment_state' => 'unpaid', 'seen_at' => '2026-05-16T07:00:00Z']);
        $this->lookForIt();
        self::assertSame(['order_unpaid 1001 | open: suspected 130 KWD'], $this->leaks());
    }

    /** Whoever says yes says it to the amount that was asked about. */
    public function test_a_yes_to_what_moved_since_is_refused(): void
    {
        $leak = $this->oneMissing();
        $this->act("leaks/{$leak->id}/accept", ['lock_version' => 1, 'why' => 'The customer moved away'])->assertOk();
        $this->ordered($this->at['store'], '1001', '500', '2026-03-01', ['payment_state' => 'unpaid', 'seen_at' => '2026-05-16T07:00:00Z']);
        $this->lookForIt();
        $this->answer($this->lastAsked(), $this->other)->assertStatus(422);
        self::assertSame(['order_unpaid 1001 | open: suspected 500 KWD'], $this->leaks());
    }

    public function test_one_is_followed_until_it_is_back(): void
    {
        $leak = $this->oneMissing();
        $made = $this->act('leaks/follow', ['kind' => 'leak', 'id' => $leak->id, 'area' => 'commerce'])->assertCreated()->json('data');
        self::assertSame(['leak', 'money_missing', 'Delivered and not paid: 1001'], [$made['kind'], $made['cause'], $made['title']['text']]);
        self::assertSame(['0.000', '100.000'], [$made['values'][0]['amount']['low'], $made['values'][0]['amount']['high']]);
        $told = $this->leak($leak->id)->assertOk()->json('data');
        self::assertSame(['discovered', []], [$told['followed']['stage'], array_values(array_intersect($told['may'], ['follow']))]);

        $this->charged($this->at['gateway'], 'late', '100', '2026-05-15', ['order_number' => '1001']);
        $this->tied($this->ownBooks, '2026-03-01', '2026-05-16');
        $this->lookForIt();
        self::assertSame(['order_unpaid 1001 | settled: suspected 100 KWD, back 100'], $this->leaks());
        self::assertSame('100 KWD', self::tiles($this->see(with: ['end' => '2026-05-16']), 'missing')['recovered']);
    }

    public function test_nobody_reads_one_of_another_company_or_without_the_rights_to_both_sides(): void
    {
        $leak = $this->oneMissing();
        $theirs = $this->sources($this->theirs);
        $this->ordered($theirs['store'], '1001', '100', '2026-03-01', ['payment_state' => 'unpaid']);
        $this->lookForIt($this->theirs);
        self::assertCount(1, $this->leaks());
        self::assertCount(1, $this->leaks($this->theirs));

        $this->leak($leak->id, $this->stranger, $this->theirs)->assertNotFound();
        $this->leak($leak->id, $this->stranger)->assertNotFound();
        $this->act("leaks/{$leak->id}/accept", ['lock_version' => 1, 'why' => 'x'], $this->stranger, $this->theirs)->assertNotFound();
        $seller = $this->colleague(['enterprise.view_commerce', 'enterprise.view_operations', 'enterprise.improve']);
        $this->leak($leak->id, $seller)->assertNotFound();
        $this->act('leaks/follow', ['kind' => 'leak', 'id' => $leak->id, 'area' => 'commerce'], $seller)->assertNotFound();
        $told = $this->see('commerce', $seller);
        self::assertSame([], self::rows($told, 'one_by_one', 'about'));
        self::assertStringContainsString('Kinds you have no right to see', json_encode($told['gaps']));
    }

    public function test_the_night_asks_for_each_company_the_center_works_for(): void
    {
        Queue::fake();
        $this->artisan('premier:assure-look', ['--company' => $this->ownBooks->id])->assertSuccessful();
        Queue::assertPushed(LookWhatCameOfIt::class, 1);
        $this->turnTheEnterprise(false, $this->ownBooks);
        $this->artisan('premier:assure-look', ['--company' => $this->ownBooks->id])->assertSuccessful();
        Queue::assertPushed(LookWhatCameOfIt::class, 1);
    }

    private function oneMissing(): EnterpriseLeak
    {
        $this->ordered($this->at['store'], '1001', '100', '2026-03-01', ['payment_state' => 'unpaid']);
        $this->lookForIt();

        return EnterpriseLeak::query()->withoutGlobalScopes()->sole();
    }

    private function lookForIt(?LegalEntity $at = null): void
    {
        $this->app->forgetScopedInstances();
        $at ??= $this->ownBooks;
        $this->unattended($at, static fn () => app(Leaks::class)->look($at));
    }

    /** @return list<string> */
    private function leaks(?LegalEntity $of = null): array
    {
        return EnterpriseLeak::query()->withoutGlobalScopes()->where('legal_entity_id', ($of ?? $this->ownBooks)->id)->orderBy('kind')->orderBy('about_key')->get()
            ->map(static fn (EnterpriseLeak $one): string => "{$one->kind} {$one->about_key} | {$one->state}: {$one->reason} ".self::inPlain($one->exposure).' '.$one->money().($one->recovered === null || bccomp($one->recovered, '0', 6) === 0 ? '' : ', back '.self::inPlain($one->recovered)))->all();
    }

    private function leak(int $id, ?User $by = null, ?LegalEntity $at = null): TestResponse
    {
        $this->app->forgetScopedInstances();

        return $this->actingAs($by ?? $this->insider)->getJson('/api/v1/enterprise/companies/'.($at ?? $this->ownBooks)->id.'/leaks/'.$id);
    }

    /** @return array<string, mixed> */
    private function see(string $area = 'treasury', ?User $by = null, array $with = []): array
    {
        $this->app->forgetScopedInstances();
        $told = $this->actingAs($by ?? $this->insider)->getJson("/api/v1/enterprise/views/{$area}.leaks?".http_build_query(['companies' => $this->ownBooks->id, ...self::DAYS, ...$with]))->assertOk()->json('data');
        self::assertStringNotContainsString('block_failed', json_encode($told['gaps']));
        $told['blocks'] = array_column($told['blocks'], null, 'key');

        return $told;
    }

    /** @param  array<string, mixed>  $as */
    private function subscribed(array $as): void
    {
        $this->takeIn($this->at['store'], 'subscriptions', [$as + ['key' => 'sub-1', 'seen_at' => '2026-05-15T00:00:00Z', 'state' => 'active', 'started_at' => '2026-03-01T00:00:00Z', 'from_at' => '2026-05-01T00:00:00Z', 'to_at' => '2026-06-01T00:00:00Z', 'price' => '30', 'reduction' => '0', 'is_tax_inside' => true, 'currency' => 'KWD', 'every' => 'month', 'every_count' => 1]]);
    }

    /** @param  array<string, mixed>  $as */
    private function billed(string $key, string $total, ?string $from, array $as): void
    {
        $this->takeIn($this->at['store'], 'bills', [$as + ['key' => $key, 'seen_at' => '2026-05-16T06:00:00Z', 'subscription_key' => 'sub-1', 'issued_at' => '2026-05-01T08:00:00Z', 'total' => $total, 'currency' => 'KWD', 'from_day' => $from, 'to_day' => $from === null ? null : '2026-06-01']]);
    }

    /** As whoever keeps agreements would answer. */
    private function agreed(?int $grace = null, ?string $percent = null): void
    {
        [$store, $gateway] = [(int) $this->at['store']->id, (int) $this->at['gateway']->id];
        $this->app->instance(WhatWasPromisedUs::class, new readonly class($store, $gateway, $grace, $percent) implements WhatWasPromisedUs
        {
            public function __construct(private int $store, private int $gateway, private ?int $grace, private ?string $percent) {}

            public function isKnown(int $company): bool
            {
                return true;
            }

            public function commissions(int $company): array
            {
                return $this->percent === null ? [] : [['source' => $this->gateway, 'percent' => $this->percent, 'each' => '0', 'from' => '2026-01-01', 'until' => null, 'where' => 'Agreement 7', 'link' => null]];
            }

            public function graceDays(int $company): array
            {
                return $this->grace === null ? [] : [$this->store => $this->grace];
            }

            public function credits(int $company): array
            {
                return $this->percent === null ? [] : [['key' => 'volume-1', 'amount' => '20', 'currency' => 'KWD', 'credited' => '8', 'on_day' => '2026-04-30', 'due_on' => '2026-05-10', 'where' => 'Agreement 7', 'link' => null]];
            }
        });
    }
}
