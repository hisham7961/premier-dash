<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Treasury;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\CashFlow\CashFlowEngine;
use App\Domain\Intelligence\CashFlow\CashFlowStatement;
use App\Domain\Intelligence\CashFlow\Horizon;
use App\Models\ConnectSource;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TreasuryWorld;
use Tests\TestCase;

/** The forecast of cash hears of payouts, cash of carriers and renewals, counts nothing twice beside the books, and says what may not be used. */
final class WhatTheForecastIsToldTest extends TestCase
{
    use RefreshDatabase;
    use TreasuryWorld;

    /** @var array<string, ConnectSource> */
    private array $at;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-15 09:00:00');
        $this->openTheEnterprise([...self::TREASURER, P::FINANCE_VIEW, P::FINANCE_VIEW_EXPENSES, P::LEGAL_VIEW, P::PURCHASES_VIEW]);
        $this->at = $this->sources($this->ours);
        $this->allWasRead();
        $books = $this->mirror('ours');
        $bank = $books->account('asset_cash', 'Invented bank');
        $books->entry('BNK/1', '2026-05-01', [[$bank, '1000', '0'], [$books->account('equity', 'Invented capital'), '0', '1000']]);
    }

    #[Test]
    public function a_payout_whose_sales_are_on_no_invoice_goes_into_the_balance_with_assumptions_only(): void
    {
        $this->ordered($this->at['store'], 'o-1', '300', '2026-05-10');
        $this->charged($this->at['gateway'], 'p-1', '300', '2026-05-10', ['fee' => '6', 'net' => '294', 'order_key' => 'o-1', 'order_number' => 'o-1']);
        $this->paidOut($this->at['gateway'], 'po-1', '294', '2026-05-12', [['charge', 'p-1', '300', '6']], ['reference' => 'PAY-2026-1', 'gross' => '300', 'fees' => '6', 'expected_on' => '2026-05-20']);
        $this->reconciled($this->ours, '2026-05-01', '2026-05-15');
        $told = $this->forecast();

        self::assertSame([['payout', 'expected', '294', '2026-05-20']], self::items($told));
        // 1000 in the books. On documents alone it stays so, and with what is assumed it is 1294.
        self::assertSame(['1000', '1294'], [self::plain($told->closing), self::plain($told->closingWithAssumptions)]);
        self::assertContains('told_money_counted', array_column($told->warnings, 'code'));

        // It arrived: the books have it or will have it, and it is awaited no more.
        $this->moved($this->at['bank'], 'm-1', '294', '2026-05-14', 'PAY-2026-1');
        $this->reconciled($this->ours, '2026-05-01', '2026-05-15');
        self::assertSame([], self::items($this->forecast()));
    }

    #[Test]
    public function a_sale_that_is_invoiced_is_counted_by_the_books_and_not_again(): void
    {
        $this->ordered($this->at['store'], 'o-1', '300', '2026-05-10');
        $this->mirror('ours')->invoice('INV/1', '2026-05-10', ['untaxed' => '300', 'tax' => '0', 'ref' => 'o-1', 'invoice_origin' => 'o-1']);
        $this->charged($this->at['gateway'], 'p-1', '300', '2026-05-10', ['fee' => '6', 'net' => '294', 'order_key' => 'o-1', 'order_number' => 'o-1', 'invoice_number' => 'INV/1']);
        $this->paidOut($this->at['gateway'], 'po-1', '294', '2026-05-12', [['charge', 'p-1', '300', '6']], ['reference' => 'PAY-2026-1', 'gross' => '300', 'fees' => '6', 'expected_on' => '2026-05-20']);
        // Nobody knows of what sale this one is.
        $this->paidOut($this->at['gateway'], 'po-2', '50', '2026-05-12', as: ['expected_on' => '2026-05-21']);
        $this->reconciled($this->ours, '2026-05-01', '2026-05-15');
        $told = $this->forecast();

        self::assertSame([['payout', 'in_the_books', '294', '2026-05-20'], ['payout', 'not_told_apart', '50', '2026-05-21']], self::items($told));
        self::assertSame(self::plain($told->closing), self::plain($told->closingWithAssumptions));
        self::assertEqualsCanonicalizing(['told_money_in_the_books', 'told_money_not_told_apart'], array_values(array_filter(array_column($told->warnings, 'code'), static fn (string $one): bool => str_starts_with($one, 'told_'))));
    }

    #[Test]
    public function a_subscription_renews_as_often_as_it_comes_round_and_one_that_ends_does_not(): void
    {
        $sub = static fn (string $key, string $state, array $as = []): array => $as + ['key' => $key, 'state' => $state, 'started_at' => '2026-01-20T08:00:00Z', 'from_at' => '2026-04-20T08:00:00Z', 'to_at' => '2026-05-20T08:00:00Z', 'seen_at' => '2026-05-14T08:00:00Z', 'price' => '10', 'currency' => 'KWD', 'every' => 'month', 'every_count' => 1];
        $this->takeIn($this->at['project'], 'subscriptions', [
            $sub('a', 'active'), $sub('b', 'active', ['reduction' => '4', 'reduction_ends_at' => '2026-06-01T00:00:00Z']), $sub('c', 'ending', ['ends_at' => '2026-05-20T08:00:00Z']), $sub('d', 'overdue'), $sub('e', 'active', ['price' => null]),
        ]);
        // In 60 days, up to 14 July: 20 May brings 10 and 6, and 20 June twice 10.
        self::assertSame([['subscriptions', 'expected', '16', '2026-05-20'], ['subscriptions', 'expected', '20', '2026-06-20']], self::items($told = $this->forecast(60)));
        self::assertSame('1036', self::plain($told->closingWithAssumptions));
    }

    #[Test]
    public function a_subscription_two_sources_tell_of_renews_once_and_one_the_books_invoice_is_left_to_them(): void
    {
        $sub = static fn (string $key): array => ['key' => $key, 'state' => 'active', 'started_at' => '2026-01-20T08:00:00Z', 'from_at' => '2026-04-20T08:00:00Z', 'to_at' => '2026-05-20T08:00:00Z', 'seen_at' => '2026-05-14T08:00:00Z', 'price' => '10', 'currency' => 'KWD', 'every' => 'month', 'every_count' => 1];

        $app = $this->giveSource($this->accountOf($this->ours, 'invented_app'), $this->ours, 'app', 'app-1');

        foreach ([$app, $this->at['table']] as $one) {
            $this->takeIn($one, 'subscriptions', [$sub('a')]);
        }

        self::assertSame([['subscriptions', 'expected', '10', '2026-05-20']], self::items($this->forecast()));

        // April of another one was paid for an order the books invoiced, and April of a third one for nobody knows what.
        $this->takeIn($app, 'subscriptions', [$sub('b'), $sub('c')]);
        $this->takeIn($app, 'bills', array_map(static fn (string $one): array => ['key' => 'bill-'.$one, 'subscription_key' => $one, 'number' => 'B-'.$one, 'state' => 'paid', 'issued_at' => '2026-04-20T08:00:00Z', 'seen_at' => '2026-04-20T08:00:00Z', 'total' => '10', 'currency' => 'KWD'], ['b', 'c']));
        $this->ordered($this->at['store'], 'o-b', '10', '2026-04-20');
        $this->mirror('ours')->invoice('INV/1', '2026-04-20', ['untaxed' => '10', 'tax' => '0', 'ref' => 'o-b', 'invoice_origin' => 'o-b']);
        $this->charged($this->at['gateway'], 'p-b', '10', '2026-04-20', ['order_key' => 'o-b', 'order_number' => 'o-b', 'invoice_number' => 'B-b']);
        $this->charged($this->at['gateway'], 'p-c', '10', '2026-04-20', ['invoice_number' => 'B-c']);
        $this->reconciled($this->ours, '2026-04-01', '2026-05-15');

        self::assertEqualsCanonicalizing([['subscriptions', 'expected', '10', '2026-05-20'], ['subscriptions', 'in_the_books', '10', '2026-05-20'], ['subscriptions', 'not_told_apart', '10', '2026-05-20']],
            array_values(array_filter(self::items($this->forecast()), static fn (array $one): bool => $one[0] === 'subscriptions')));
    }

    #[Test]
    public function what_the_bank_holds_back_is_not_to_be_used_in_the_forecast_either(): void
    {
        $this->holds($this->at['bank'], ['booked' => '1000', 'available' => '700', 'reserved' => '300']);
        // A person marked the same 300, which the bank leaves out already. They go off once.
        $this->restricted($this->ours, $this->at['bank'], '300', ['is_left_out' => true]);
        self::assertSame(['300 KWD', '700 KWD'], array_values(array_intersect_key(self::tiles($this->look('ahead', $this->ours), 'at_a_glance'), ['restricted' => 1, 'lowest_usable' => 1])));
    }

    #[Test]
    public function restricted_money_is_told_beside_the_cash_and_taken_off_what_may_be_used(): void
    {
        $this->holds($this->at['bank'], ['booked' => '1000', 'available' => '1000']);
        self::assertSame(['restricted_money' => null], ['restricted_money' => $this->forecast()->inputs['restricted_money']['at_the_banks']], 'nobody told of any, which is not the same as none');

        $mark = $this->restricted($this->ours, $this->at['bank'], '300');
        $told = $this->forecast();
        self::assertSame('300', self::plain($told->inputs['restricted_money']['at_the_banks']));
        self::assertStringContainsString('300.000 KWD is restricted', implode(' ', array_column($told->warnings, 'en')));
        self::assertSame('1000', self::plain($told->closing), 'the balances are those of the books');

        $page = $this->look('ahead', $this->ours);
        self::assertSame(['opening' => '1000 KWD', 'restricted' => '300 KWD', 'lowest' => '1000 KWD', 'lowest_usable' => '700 KWD', 'closing' => '1000 KWD'], self::tiles($page, 'at_a_glance'));

        // A kept answer is another one as soon as somebody says that it is over.
        $mark->forceFill(['state' => 'ended', 'ended_at' => now(), 'ended_by' => $this->owner->id, 'ended_why' => 'Given back'])->save();
        self::assertNull($this->forecast()->inputs['restricted_money']['at_the_banks']);
    }

    #[Test]
    public function it_is_as_new_as_the_page_of_the_forecast_itself(): void
    {
        // Asked as a browser asks it again, with what was kept of the first time.
        $page = fn (): array => array_column($this->actingAs($this->insider)->getJson('/api/v1/enterprise/views/treasury.ahead?companies='.$this->ours->id)->assertOk()->json('data.blocks'), null, 'key');
        $closing = fn (): array => [self::tiles(['blocks' => $page()], 'at_a_glance')['closing'], self::plain($this->forecast()->closingWithAssumptions)];
        self::assertSame(['1000 KWD', '1000'], $closing());

        // No act and no trail tells of it, as where an upgrade puts something right. The forecast looks at each register itself.
        DB::table('cash_flow_assumptions')->insert([
            'company_id' => $this->books['ours']->id, 'direction' => 'outflow', 'label' => 'Invented rent', 'amount' => '250', 'currency' => 'KWD', 'expected_on' => '2026-06-01', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);
        self::assertSame(['~750 KWD', '750'], $closing());
    }

    #[Test]
    public function a_reader_without_the_treasury_keeps_the_forecast_and_is_told_that_something_is_hidden(): void
    {
        $this->ordered($this->at['store'], 'o-1', '300', '2026-05-10');
        $this->charged($this->at['gateway'], 'p-1', '300', '2026-05-10', ['order_key' => 'o-1', 'order_number' => 'o-1']);
        $this->paidOut($this->at['gateway'], 'po-1', '294', '2026-05-12', [['charge', 'p-1', '300']], ['expected_on' => '2026-05-20']);
        $this->reconciled($this->ours, '2026-05-01', '2026-05-15');
        $told = $this->forecast(by: $this->userWith([P::FINANCE_VIEW, P::FINANCE_VIEW_BANK_BALANCES, P::FINANCE_VIEW_RECEIVABLES, P::FINANCE_VIEW_PAYABLES, P::FINANCE_VIEW_EXPENSES, P::LEGAL_VIEW, P::PURCHASES_VIEW], [$this->books['ours']->id]));

        self::assertSame([], self::items($told));
        self::assertContains('told_money_hidden', array_column($told->warnings, 'code'));
        self::assertTrue($told->closingWithAssumptions->isAvailable());
    }

    #[Test]
    public function a_company_without_books_is_told_why_there_is_no_forecast(): void
    {
        $told = $this->look('ahead', $this->ownBooks);
        self::assertSame('unavailable', $told['state']);
        self::assertStringContainsString('no books of this company are connected', $told['coverage'][0]['why']['text']);
        self::assertSame([], $told['blocks']);
    }

    private function forecast(int $days = 30, ?User $by = null): CashFlowStatement
    {
        $by ??= $this->insider;
        $context = app(CompanyContext::class);

        return $context->preserving(function () use ($context, $by, $days): CashFlowStatement {
            $context->resolve($by, [$this->books['ours']->id]);

            return app(CashFlowEngine::class)->statement(MetricContext::from($context, DateRange::of('2026-05-15', '2026-05-15'), 'KWD'), Horizon::of(CarbonImmutable::parse('2026-05-15'), $days, 'week'));
        });
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: ?string}> */
    private static function items(CashFlowStatement $told): array
    {
        return array_map(static fn (array $one): array => [$one['kind'], $one['standing'], self::plain($one['amount']), $one['on']], $told->inputs['told_money']['items']);
    }

    private static function plain(Metric $of): string
    {
        return self::inPlain((string) $of->decimal());
    }
}
