<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\Permissions;
use App\Models\CashFlowAssumption;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsACashLedger;
use Tests\TestCase;

/**
 * V3 §39's *"forecast cash shortages"*, on the ledger §35's own tests add up by hand.
 *
 * The fixture is `BuildsACashLedger`, as at 2026-07-15 in KWD: 25,000 of cash, 23,000 of open
 * receivables inside a 90-day horizon, and 11,600 of payables and unbilled purchase commitments. It
 * stays in credit throughout, which is what makes it a useful starting point — every finding below
 * is something a test put there.
 *
 * What is being checked is not the arithmetic. §35 owns that and proves it elsewhere. What is
 * checked here is that the detector reads §35's answer rather than forming its own: the same dates,
 * the same chains, the same refusals, and a forward-looking period that does not pretend to be the
 * period the reader asked for.
 */
final class CashShortageInsightTest extends TestCase
{
    use BuildsACashLedger;
    use RefreshDatabase;

    private const URL = '/api/v1/insights?start=2026-07-01&end=2026-07-15';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedCashLedger();
    }

    /** @return array<string, mixed>|null */
    private function finding(?array $data = null): ?array
    {
        $data ??= $this->actingAs($this->userWithEverything([$this->companyId]))
            ->getJson(self::URL)
            ->assertOk()
            ->json('data');

        return collect($data)->firstWhere('kind', 'forecast_cash_shortage');
    }

    #[Test]
    public function a_business_that_stays_in_credit_is_told_nothing(): void
    {
        $this->assertNull($this->finding());
    }

    #[Test]
    public function a_bill_larger_than_the_cash_is_reported_with_the_day_it_bites(): void
    {
        // 200,000 due inside the horizon, against 25,000 of cash and 23,000 coming in.
        $this->payable(9, '2026-07-01', '2026-08-15', '200000');

        $found = $this->finding();

        $this->assertNotNull($found);
        $this->assertSame('urgent', $found['severity']);
        $this->assertSame('down', $found['direction']);
        $this->assertSame('records_only', $found['figures']['chain']);
        $this->assertSame(90, $found['figures']['horizon_days']);

        // The date comes from the walk, not from this test: what is asserted is that there is one,
        // that it is inside the horizon, and that the lowest balance is below nothing.
        $this->assertNotEmpty($found['figures']['first_shortfall']);
        $this->assertGreaterThanOrEqual('2026-07-15', $found['figures']['first_shortfall']);
        $this->assertLessThanOrEqual('2026-10-12', $found['figures']['first_shortfall']);
        $this->assertStringContainsString('-', (string) $found['figures']['lowest_balance']);
    }

    #[Test]
    public function a_week_that_ends_below_nothing_is_named_by_its_last_day_and_never_by_one_gone_by(): void
    {
        // Due in the running week, which began on Saturday the 11th. It is Wednesday the 15th.
        $this->payable(9, '2026-07-01', '2026-07-15', '200000');

        $found = $this->finding();

        $this->assertSame('2026-07-17', $found['figures']['first_shortfall']);
        $this->assertStringEndsWith('by 17 July 2026', $found['title']);
        $this->assertStringNotContainsString('11 July', (string) json_encode($found));
        $this->assertGreaterThanOrEqual('2026-07-17', $found['figures']['lowest_on']);
    }

    #[Test]
    public function the_finding_looks_forward_whatever_period_was_asked_for(): void
    {
        $this->payable(9, '2026-07-01', '2026-08-15', '200000');

        $found = $this->finding();

        // The reader asked about the first fortnight of July. A forecast of a fortnight that has
        // already happened is a contradiction, so the finding carries its own window and the
        // presenter publishes that instead of the requested range.
        $this->assertSame('2026-07-15', $found['period']['start']);
        $this->assertSame('2026-10-12', $found['period']['end']);
    }

    #[Test]
    public function a_shortage_that_exists_only_once_the_assumptions_are_added_says_so(): void
    {
        // The records hold up: 25,000 of cash and 23,000 due in against 11,600 going out. This
        // plan, which exists on no document anywhere, is what turns the statement over.
        CashFlowAssumption::query()->create([
            'company_id' => $this->companyId,
            'direction' => CashFlowAssumption::OUTFLOW,
            'label' => 'Shareholder loan repayment',
            'amount' => '90000',
            'currency' => 'KWD',
            'expected_on' => '2026-08-20',
            'status' => CashFlowAssumption::APPROVED,
        ]);

        $found = $this->finding();

        $this->assertNotNull($found);
        // Notable, not urgent: "you will run short if these assumptions hold" is a plan to check,
        // not a fact to act on this morning.
        $this->assertSame('notable', $found['severity']);
        $this->assertSame('with_assumptions', $found['figures']['chain']);
        $this->assertStringContainsString('assumed costs', $found['body']);
        $this->assertStringContainsString(
            'On the records alone',
            implode(' ', $found['limitations']),
        );
    }

    #[Test]
    public function a_balance_that_cannot_be_read_is_not_reported_as_solvency(): void
    {
        $this->payable(9, '2026-07-01', '2026-08-15', '200000');

        // A reader with the cash-flow screen's own grant and not the receivables one. The engine
        // withholds the inflow half, the balance chain stops at the hole rather than treating the
        // withheld part as nought, and the shortfall list is therefore empty — empty for want of
        // an answer, not for want of a problem.
        $user = $this->userWith([
            Permissions::DASHBOARD_VIEW,
            Permissions::FINANCE_VIEW,
        ], [$this->companyId]);

        $response = $this->actingAs($user)->getJson(self::URL)->assertOk();

        $this->assertNull($this->finding($response->json('data')));
        $this->assertSame(
            'metric_unavailable',
            $response->json('meta.unavailable.forecast_cash_shortage.reason'),
        );
    }

    #[Test]
    public function the_check_is_named_rather_than_run_for_a_reader_without_finance(): void
    {
        $user = $this->userWith([Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW], [$this->companyId]);

        $response = $this->actingAs($user)->getJson(self::URL)->assertOk();

        $this->assertContains('forecast_cash_shortage', $response->json('meta.withheld'));
        $this->assertStringNotContainsString('forecast_cash_shortage', json_encode($response->json('data')));
    }

    #[Test]
    public function the_card_carries_the_eight_things_section_39_asks_for(): void
    {
        $this->payable(9, '2026-07-01', '2026-08-15', '200000');

        $found = $this->finding();

        $this->assertSame([['id' => $this->companyId, 'name' => 'First Company']], $found['companies']);
        $this->assertSame([['id' => $this->connectionId, 'name' => 'Test']], $found['connections']);
        $this->assertNotEmpty($found['figures']);
        $this->assertNotNull($found['method']);
        $this->assertNotNull($found['action']);
        // The ageing report holds the open items the inflow half is built from. A forecast has no
        // report of its own, and linking one that did not exist would be worse than linking none.
        $this->assertSame('receivables_ageing', $found['report']['id']);
        $this->assertNotEmpty($found['limitations']);
        $this->assertStringContainsString('yet to invoice', implode(' ', $found['limitations']));
    }

    #[Test]
    public function the_reply_is_in_the_readers_language(): void
    {
        $this->payable(9, '2026-07-01', '2026-08-15', '200000');

        $found = $this->finding(
            $this->actingAs($this->userWithEverything([$this->companyId]))
                ->withHeader('X-Locale', 'ar')
                ->getJson(self::URL)
                ->assertOk()
                ->json('data'),
        );

        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $found['title']);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $found['body']);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $found['action']);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $found['limitations'][0]);
    }
}
