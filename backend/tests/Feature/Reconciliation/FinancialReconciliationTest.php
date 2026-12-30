<?php

declare(strict_types=1);

namespace Tests\Feature\Reconciliation;

use App\Domain\Access\Permissions;
use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\DTO\OdooPage;
use App\Domain\Odoo\Exceptions\OdooPermissionException;
use App\Domain\Reconciliation\ComparisonNote;
use App\Domain\Reconciliation\DiscrepancyReport;
use App\Domain\Reconciliation\FinancialMeasure;
use App\Domain\Reconciliation\FinancialReconciler;
use App\Jobs\ReconcileOdooFinancials;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\ReconciliationCheck;
use App\Models\ReconciliationRun;
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * V3 §31's financial half: Odoo's aggregate against the mirror's, measure by measure.
 *
 * Odoo is a controlled stand-in here rather than the bundled fixture dataset, because what has to be
 * proven is the comparison itself: that a figure the two sides agree on reads as agreement, that a
 * figure they disagree on reports both numbers and corrects neither, and — the one that matters
 * most — that a question Odoo could not answer never becomes a clean result. A fixture that happened
 * to agree would prove only that it happened to agree.
 *
 * Nothing in this file writes to Odoo. The stand-in has no write path at all, which is the point.
 */
final class FinancialReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $connection;

    private Company $first;

    private Company $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$this->connection, $this->first, $this->second] = $this->seedCompanies();
    }

    // ---------------------------------------------------------------- planning

    #[Test]
    public function a_run_enumerates_a_month_per_flow_measure_and_one_unit_per_balance(): void
    {
        $run = FinancialReconciler::plan($this->connection, null, '2026-01-01', '2026-03-31');

        // Four flow measures over three months, plus four balances as at the closing date.
        self::assertSame(4 * 3 + 4, $run->units_total);
        self::assertSame('2026-01-01', $run->from_date);
        self::assertSame('2026-03-31', $run->to_date);
        self::assertSame(ReconciliationRun::RUNNING, $run->state);
        self::assertSame(0, $run->units_done);
    }

    #[Test]
    public function a_run_can_be_narrowed_to_one_measure(): void
    {
        $run = FinancialReconciler::plan(
            $this->connection, [FinancialMeasure::SALES_TOTAL], '2026-01-01', '2026-02-28',
        );

        self::assertSame(2, $run->units_total);
    }

    #[Test]
    public function a_window_longer_than_the_limit_is_shortened_rather_than_refused(): void
    {
        $run = FinancialReconciler::plan($this->connection, [FinancialMeasure::SALES_TOTAL],
            '2000-01-01', '2026-12-31');

        self::assertSame(FinancialReconciler::MAX_MONTHS + 1, $run->units_total);
        self::assertSame('2023-12-01', $run->from_date);
    }

    // ---------------------------------------------------------------- the comparison

    #[Test]
    public function figures_that_match_are_reported_as_agreeing(): void
    {
        $this->order($this->first->id, '1000', 'KWD', '2026-02-10');
        $this->order($this->first->id, '500', 'KWD', '2026-02-20');

        $this->reconcile(['sale.order' => [
            ['company_id' => [1, 'First Company'], 'currency_id' => [1, 'KWD'],
                'amount_untaxed' => '1500', '__count' => 2],
        ]]);

        $row = $this->row(FinancialMeasure::SALES_TOTAL, '2026-02-01');

        self::assertSame(FinancialReconciler::AGREES, $row->status);
        self::assertSame('1500.000000', $row->source_value);
        self::assertSame('1500.000000', $row->local_value);
        self::assertSame('0.000000', $row->difference);
        self::assertSame(2, $row->source_records);
        self::assertSame(2, $row->local_records);
    }

    #[Test]
    public function a_gap_reports_both_numbers_and_corrects_neither(): void
    {
        $this->order($this->first->id, '900', 'KWD', '2026-02-10');

        $this->reconcile(['sale.order' => [
            ['company_id' => [1, 'First Company'], 'currency_id' => [1, 'KWD'],
                'amount_untaxed' => '1500', '__count' => 2],
        ]]);

        $row = $this->row(FinancialMeasure::SALES_TOTAL, '2026-02-01');

        self::assertSame(FinancialReconciler::DIFFERS, $row->status);
        self::assertSame('1500.000000', $row->source_value);
        self::assertSame('900.000000', $row->local_value);
        self::assertSame('-600.000000', $row->difference);
    }

    #[Test]
    public function each_currency_is_compared_inside_itself(): void
    {
        $this->order($this->first->id, '1000', 'KWD', '2026-02-10');
        $this->order($this->first->id, '300', 'USD', '2026-02-11');

        $this->reconcile(['sale.order' => [
            ['company_id' => [1, 'First Company'], 'currency_id' => [1, 'KWD'],
                'amount_untaxed' => '1000', '__count' => 1],
            ['company_id' => [1, 'First Company'], 'currency_id' => [3, 'USD'],
                'amount_untaxed' => '250', '__count' => 1],
        ]]);

        $kwd = $this->row(FinancialMeasure::SALES_TOTAL, '2026-02-01', 'KWD');
        $usd = $this->row(FinancialMeasure::SALES_TOTAL, '2026-02-01', 'USD');

        self::assertSame(FinancialReconciler::AGREES, $kwd->status);
        self::assertSame(FinancialReconciler::DIFFERS, $usd->status);
        self::assertSame('50.000000', $usd->difference);
    }

    #[Test]
    public function a_difference_inside_the_currencys_smallest_unit_is_agreement(): void
    {
        // KWD carries three decimals, so one fil of drift between two rounded aggregates is
        // rounding, not a missing record.
        $this->order($this->first->id, '1000.001', 'KWD', '2026-02-10');

        $this->reconcile(['sale.order' => [
            ['company_id' => [1, 'First Company'], 'currency_id' => [1, 'KWD'],
                'amount_untaxed' => '1000', '__count' => 1],
        ]]);

        $row = $this->row(FinancialMeasure::SALES_TOTAL, '2026-02-01');

        self::assertSame(FinancialReconciler::AGREES, $row->status);
        self::assertSame('0.001000', $row->tolerance);
    }

    #[Test]
    public function a_figure_odoo_reports_and_the_mirror_does_not_is_a_gap_with_a_note(): void
    {
        $this->reconcile(['sale.order' => [
            ['company_id' => [1, 'First Company'], 'currency_id' => [1, 'KWD'],
                'amount_untaxed' => '1500', '__count' => 2],
        ]]);

        $row = $this->row(FinancialMeasure::SALES_TOTAL, '2026-02-01');

        self::assertSame(FinancialReconciler::DIFFERS, $row->status);
        self::assertSame('0.000000', $row->local_value);
        self::assertStringContainsString('mirror holds nothing', (string) $row->note);
    }

    #[Test]
    public function a_draft_order_is_on_neither_side_of_the_comparison(): void
    {
        $this->order($this->first->id, '1000', 'KWD', '2026-02-10');
        $this->order($this->first->id, '7777', 'KWD', '2026-02-12', state: 'draft');

        $this->reconcile(['sale.order' => [
            ['company_id' => [1, 'First Company'], 'currency_id' => [1, 'KWD'],
                'amount_untaxed' => '1000', '__count' => 1],
        ]]);

        self::assertSame(FinancialReconciler::AGREES,
            $this->row(FinancialMeasure::SALES_TOTAL, '2026-02-01')->status);
    }

    #[Test]
    public function tax_and_untaxed_revenue_are_reconciled_separately(): void
    {
        $this->invoice($this->first->id, '1000', '50', '2026-02-10');

        // Both measures now reconcile Odoo's signed company-currency totals, because those are
        // the columns the metrics they declare aggregate: a measure that summed the unsigned
        // magnitude agreed with a mirror whose signs were inverted. The fixture fills the signed
        // columns the sync mirrors, and Odoo is asked for the fields the measures name — which is
        // what a faithful stand-in answers. The point of the case is unchanged: Odoo's tax is
        // 75 against the mirror's 50, and that gap must land on the tax measure rather than
        // disappearing inside a tax-inclusive revenue comparison.
        $this->reconcile(['account.move' => [
            ['company_id' => [1, 'First Company'],
                'amount_untaxed_signed' => '1000', 'amount_tax_signed' => '75', '__count' => 1],
        ]]);

        $revenue = $this->row(FinancialMeasure::INVOICED_REVENUE, '2026-02-01');
        $tax = $this->row(FinancialMeasure::TAXES, '2026-02-01');

        self::assertSame(FinancialReconciler::AGREES, $revenue->status,
            'revenue agrees, so a tax-inclusive comparison would have hidden the tax gap inside it');
        self::assertSame(FinancialReconciler::DIFFERS, $tax->status);
        self::assertSame('-25.000000', $tax->difference);
    }

    #[Test]
    public function a_balance_measure_is_read_as_at_the_closing_date(): void
    {
        $this->receivable($this->first->id, '400', '2026-01-15');
        $this->receivable($this->first->id, '600', '2026-02-15');
        // After the window: must not be counted on either side.
        $this->receivable($this->first->id, '999', '2026-04-01');

        $this->reconcile(['account.move.line' => [
            ['company_id' => [1, 'First Company'], 'amount_residual' => '1000', '__count' => 2],
        ]], from: '2026-01-01', to: '2026-02-28');

        $row = $this->row(FinancialMeasure::RECEIVABLES, '2026-02-28');

        self::assertSame(FinancialReconciler::AGREES, $row->status);
        self::assertSame('1000.000000', $row->local_value);
        self::assertSame('2026-02-28', $row->period_end);
    }

    #[Test]
    public function stock_says_plainly_that_it_has_no_history(): void
    {
        $this->reconcile(['stock.quant' => [
            ['company_id' => [1, 'First Company'], 'quantity' => '0', 'value' => '0', '__count' => 0],
        ]], from: '2026-01-01', to: '2026-02-28');

        $row = $this->row(FinancialMeasure::INVENTORY_QUANTITY, '2026-02-28');

        self::assertSame(FinancialReconciler::AGREES, $row->status);
        self::assertStringContainsString('no history in Odoo', (string) $row->note);
        self::assertSame('0.001000', $row->tolerance, 'a quantity is not money and has no currency');
    }

    // ---------------------------------------------------------------- honest failure

    #[Test]
    public function a_model_that_is_not_installed_is_never_reported_as_agreement(): void
    {
        $provider = new StandInOdoo([], unavailable: ['sale.order']);
        $run = FinancialReconciler::plan($this->connection, [FinancialMeasure::SALES_TOTAL],
            '2026-02-01', '2026-02-28');
        (new FinancialReconciler($provider, $this->connection))->pass($run);

        $row = $this->row(FinancialMeasure::SALES_TOTAL, '2026-02-01');

        self::assertSame(FinancialReconciler::SOURCE_UNAVAILABLE, $row->status);
        self::assertNull($row->source_value);
        self::assertStringContainsString('not installed', (string) $row->note);
    }

    #[Test]
    public function odoo_refusing_the_integration_user_is_recorded_as_access_restricted(): void
    {
        $provider = new StandInOdoo([], refuse: ['sale.order']);
        $run = FinancialReconciler::plan($this->connection, [FinancialMeasure::SALES_TOTAL],
            '2026-02-01', '2026-02-28');
        (new FinancialReconciler($provider, $this->connection))->pass($run);

        $row = $this->row(FinancialMeasure::SALES_TOTAL, '2026-02-01');

        self::assertSame(FinancialReconciler::ACCESS_RESTRICTED, $row->status);
        self::assertNull($row->source_value);
    }

    #[Test]
    public function a_run_is_bounded_per_pass_and_resumes_where_it_stopped(): void
    {
        $provider = new StandInOdoo(['sale.order' => []]);
        $run = FinancialReconciler::plan($this->connection, [FinancialMeasure::SALES_TOTAL],
            '2024-01-01', '2026-12-31');
        $reconciler = new FinancialReconciler($provider, $this->connection);

        self::assertSame(36, $run->units_total);

        $first = $reconciler->pass($run, 10);
        self::assertSame(10, $first['done']);
        self::assertSame(26, $first['remaining']);
        self::assertFalse($first['complete']);
        self::assertSame(ReconciliationRun::RUNNING, $run->fresh()->state);

        $reconciler->pass($run->fresh(), 10);
        $run = $run->fresh();
        self::assertSame(20, $run->units_done);

        $reconciler->pass($run, 100);
        $run = $run->fresh();
        self::assertSame(ReconciliationRun::COMPLETE, $run->state);
        self::assertSame(36, $run->units_done);
        self::assertSame(3, $run->passes);
        self::assertNotNull($run->finished_at);
    }

    #[Test]
    public function a_run_that_is_abandoned_marks_what_it_never_reached(): void
    {
        $provider = new StandInOdoo(['sale.order' => []]);
        $run = FinancialReconciler::plan($this->connection, [FinancialMeasure::SALES_TOTAL],
            '2026-01-01', '2026-03-31');
        $reconciler = new FinancialReconciler($provider, $this->connection);

        $reconciler->pass($run, 1);
        FinancialReconciler::abandon($run->fresh(), ComparisonNote::SWITCHED_OFF);

        $run = $run->fresh();
        self::assertSame(ReconciliationRun::STOPPED, $run->state);

        $statuses = ReconciliationCheck::query()
            ->where('batch_id', $run->batch_id)
            ->pluck('status')
            ->countBy()
            ->all();

        self::assertSame(4, $statuses[FinancialReconciler::NOT_ATTEMPTED] ?? 0,
            'the two unreached months, for both companies, are marked rather than left silent');
    }

    #[Test]
    public function why_a_run_was_stopped_is_said_in_both_languages_of_the_run_and_of_each_row(): void
    {
        $run = FinancialReconciler::plan($this->connection, [FinancialMeasure::SALES_TOTAL], '2026-01-01', '2026-02-28');
        FinancialReconciler::abandon($run, ComparisonNote::SWITCHED_OFF);

        $reader = $this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH], [$this->first->id]);
        $data = $this->actingAs($reader)->getJson('/api/v1/admin/reconciliation')->assertOk()->json('data');

        foreach ([['en' => $data['run']['note'], 'ar' => $data['run']['note_ar']], $data['rows'][0]['note_said']] as $told) {
            self::assertStringContainsString('switched off', $told['en']);
            self::assertStringContainsString('أُوقف الحساب', $told['ar']);
        }
    }

    #[Test]
    public function where_nothing_was_compared_the_answer_says_so_in_both_languages(): void
    {
        $reader = $this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH], [$this->first->id]);
        $meta = $this->actingAs($reader)->getJson('/api/v1/admin/reconciliation')->assertOk()->json('meta');

        self::assertStringContainsString('not the same as agreement', $meta['note']);
        self::assertStringContainsString('لم تُجرَ أي مقارنة', $meta['note_ar']);
    }

    #[Test]
    public function one_aggregate_read_covers_every_company(): void
    {
        $provider = new StandInOdoo(['sale.order' => []]);
        $run = FinancialReconciler::plan($this->connection, [FinancialMeasure::SALES_TOTAL],
            '2026-02-01', '2026-02-28');
        (new FinancialReconciler($provider, $this->connection))->pass($run);

        self::assertSame(1, $provider->reads, 'a second company must not cost a second request');
        self::assertSame(1, $run->fresh()->source_reads);
    }

    #[Test]
    public function the_domain_sent_to_odoo_names_the_states_dates_and_companies(): void
    {
        $provider = new StandInOdoo(['sale.order' => []]);
        $run = FinancialReconciler::plan($this->connection, [FinancialMeasure::SALES_TOTAL],
            '2026-02-01', '2026-02-28');
        (new FinancialReconciler($provider, $this->connection))->pass($run);

        $call = $provider->calls[0];

        self::assertSame('sale.order', $call['model']);
        self::assertSame(['company_id', 'currency_id'], $call['group_by']);
        self::assertSame(['amount_untaxed'], $call['fields']);
        self::assertContains(['state', 'in', ['sale', 'done']], $call['domain']);
        self::assertContains(['date_order', '>=', '2026-02-01'], $call['domain']);
        self::assertContains(['date_order', '<=', '2026-02-28'], $call['domain']);
        self::assertContains(['company_id', 'in', [1, 2]], $call['domain']);
    }

    // ---------------------------------------------------------------- the endpoints

    #[Test]
    public function the_endpoint_refuses_a_reader_who_may_not_run_a_sync(): void
    {
        $user = $this->userWith(
            [Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH],
            [$this->first->id],
        );

        $this->actingAs($user)
            ->postJson('/api/v1/admin/reconciliation/run', ['confirm' => true])
            ->assertForbidden();
    }

    #[Test]
    public function the_endpoint_queues_a_run_and_says_what_it_will_do(): void
    {
        Queue::fake();

        $user = $this->userWith(
            [Permissions::ADMIN_VIEW, Permissions::ADMIN_RUN_SYNC, Permissions::ADMIN_VIEW_SYNC_HEALTH],
            [$this->first->id],
        );

        $response = $this->actingAs($user)->postJson('/api/v1/admin/reconciliation/run', [
            'confirm' => true,
            'from' => '2026-01-01',
            'to' => '2026-02-28',
        ])->assertStatus(202);

        self::assertTrue($response->json('data.queued'));
        self::assertSame(4 * 2 + 4, $response->json('data.units_total'));
        self::assertStringContainsString('read-only', $response->json('meta.note'));

        Queue::assertPushed(ReconcileOdooFinancials::class);
    }

    #[Test]
    public function a_pass_can_queue_the_next_one_despite_the_runs_own_lock(): void
    {
        /*
         * The bug this pins, found by watching a real run stall at 20 of 52 units.
         *
         * Each pass dispatches the next from inside its own `handle()`. While the job was unique
         * until *processed*, that dispatch met the lock the running pass was still holding and
         * was discarded in silence — no exception, no log, nothing queued. The run then sat at
         * its first cursor, state `running`, with no job in existence to move it, and the screen
         * showed a comparison in progress that could never progress. Unique *until processing*
         * releases the lock as the worker picks the job up, so a pass can queue its successor;
         * a second run asked for from outside is still refused, by the 409 above.
         */
        $job = new ReconcileOdooFinancials($this->connection->id, 1);

        self::assertInstanceOf(ShouldBeUniqueUntilProcessing::class, $job);

        $lock = new UniqueLock(app(Cache::class));

        // Dispatch takes the lock for either kind of uniqueness.
        self::assertTrue($lock->acquire($job));

        // And the worker gives it back before handling, for this kind only. Which is what makes
        // the next line true rather than false.
        $lock->release($job);

        self::assertTrue($lock->acquire(new ReconcileOdooFinancials($this->connection->id, 1)));
    }

    #[Test]
    public function a_second_run_is_refused_while_one_is_open(): void
    {
        Queue::fake();
        FinancialReconciler::plan($this->connection, null, '2026-01-01', '2026-01-31');

        $user = $this->userWith(
            [Permissions::ADMIN_VIEW, Permissions::ADMIN_RUN_SYNC, Permissions::ADMIN_VIEW_SYNC_HEALTH],
            [$this->first->id],
        );

        $this->actingAs($user)
            ->postJson('/api/v1/admin/reconciliation/run', ['confirm' => true])
            ->assertStatus(409)
            ->assertJsonPath('error', 'reconciliation_in_progress');
    }

    /** A comparison of the first that is under way holds nothing up here, and is not this reader's to see. */
    #[Test]
    public function a_second_account_is_compared_with_its_own_odoo_by_those_who_look_after_it(): void
    {
        Queue::fake();
        FinancialReconciler::plan($this->connection, null, '2026-01-01', '2026-01-31');

        $second = $this->connection->replicate()->fill(['name' => 'Second account', 'base_url' => 'https://second-account.odoo.example']);
        $second->save();
        $company = $this->first->replicate()->fill(['odoo_connection_id' => $second->id, 'name' => 'Company of the second account']);
        $company->save();

        $this->actingAs($this->userWith(
            [Permissions::ADMIN_VIEW, Permissions::ADMIN_RUN_SYNC, Permissions::ADMIN_VIEW_SYNC_HEALTH],
            [$company->id],
        ));

        $this->postJson('/api/v1/admin/reconciliation/run', ['confirm' => true, 'connection_id' => $second->id])->assertStatus(202);
        Queue::assertPushed(ReconcileOdooFinancials::class, static fn (ReconcileOdooFinancials $job): bool => $job->connectionId === $second->id);

        $this->getJson("/api/v1/admin/reconciliation?connection_id={$second->id}")
            ->assertOk()
            ->assertJsonPath('data.account.id', $second->id)
            ->assertJsonPath('data.run.state', ReconciliationRun::RUNNING);

        $this->getJson("/api/v1/admin/reconciliation?connection_id={$this->connection->id}")->assertNotFound();
        $this->postJson('/api/v1/admin/reconciliation/run', ['confirm' => true, 'connection_id' => $this->connection->id])->assertNotFound();
    }

    #[Test]
    public function an_account_switched_off_is_not_compared_and_the_answer_says_why(): void
    {
        $this->connection->forceFill(['is_active' => false])->save();

        $refused = $this->actingAs($this->userWith(
            [Permissions::ADMIN_VIEW, Permissions::ADMIN_RUN_SYNC, Permissions::ADMIN_VIEW_SYNC_HEALTH],
            [$this->first->id],
        ))->postJson('/api/v1/admin/reconciliation/run', ['confirm' => true]);

        $refused->assertStatus(422)->assertJsonPath('error', 'setup_incomplete');
        self::assertStringContainsString($this->connection->name, (string) $refused->json('message'));
        self::assertStringContainsString($this->connection->name, (string) $refused->json('message_ar'));
        self::assertSame(0, ReconciliationRun::query()->count());
    }

    /** Left open, it would be the reason every later one is refused. */
    #[Test]
    public function a_comparison_nobody_carries_on_is_ended_and_the_next_one_may_begin(): void
    {
        $run = FinancialReconciler::plan($this->connection, [FinancialMeasure::SALES_TOTAL], '2026-01-01', '2026-02-28');
        self::assertSame('reconciliation_in_progress', FinancialReconciler::refusal($this->connection)['error'] ?? null);

        (new ReconcileOdooFinancials($this->connection->id, $run->id))->failed(null);

        self::assertSame(ReconciliationRun::FAILED, $run->fresh()->state);
        self::assertSame(
            2 * 2,
            ReconciliationCheck::query()->where('batch_id', $run->batch_id)->where('status', FinancialReconciler::NOT_ATTEMPTED)->count(),
            'two months of two companies nobody looked at, which is not agreement',
        );
        self::assertNull(FinancialReconciler::refusal($this->connection));
    }

    #[Test]
    public function reading_a_connection_with_no_run_says_nothing_has_been_compared(): void
    {
        $user = $this->userWith(
            [Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH],
            [$this->first->id],
        );

        $response = $this->actingAs($user)->getJson('/api/v1/admin/reconciliation')->assertOk();

        self::assertNull($response->json('data.run'));
        self::assertStringContainsString('not the same as agreement', $response->json('meta.note'));
    }

    #[Test]
    public function the_result_is_scoped_to_the_readers_own_companies(): void
    {
        $this->order($this->first->id, '100', 'KWD', '2026-02-10');
        $this->order($this->second->id, '200', 'AED', '2026-02-10');

        $this->reconcile(['sale.order' => [
            ['company_id' => [1, 'First Company'], 'currency_id' => [1, 'KWD'],
                'amount_untaxed' => '100', '__count' => 1],
            ['company_id' => [2, 'Second Company'], 'currency_id' => [2, 'AED'],
                'amount_untaxed' => '200', '__count' => 1],
        ]]);

        $user = $this->userWith(
            [Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH],
            [$this->first->id],
        );

        $response = $this->actingAs($user)->getJson('/api/v1/admin/reconciliation')->assertOk();
        $companies = array_unique(array_column($response->json('data.rows'), 'company_id'));

        self::assertSame([$this->first->id], array_values($companies));
    }

    #[Test]
    public function the_export_writes_a_row_per_comparison_with_its_figures_unrounded(): void
    {
        $this->order($this->first->id, '900.123', 'KWD', '2026-02-10');

        $this->reconcile(['sale.order' => [
            ['company_id' => [1, 'First Company'], 'currency_id' => [1, 'KWD'],
                'amount_untaxed' => '1000.456', '__count' => 2],
        ]]);

        $run = ReconciliationRun::query()->latest('id')->firstOrFail();
        $csv = DiscrepancyReport::csv($run, [$this->first->id]);
        $lines = array_values(array_filter(explode("\n", trim($csv))));

        self::assertStringContainsString('measure,measure_label', $lines[0]);
        self::assertStringContainsString('900.123000', $csv);
        self::assertStringContainsString('1000.456000', $csv);
        self::assertStringContainsString('Sales totals', $csv);
        self::assertStringContainsString('First Company', $csv);
        self::assertStringNotContainsString('Second Company', $csv);
    }

    /** That tax differs is for whoever looks after the connection. By how much is for whoever may see tax. */
    #[Test]
    public function what_tax_comes_to_is_kept_from_an_administrator_who_may_not_see_it(): void
    {
        $this->reconcile(['sale.order' => []]);
        $batch = ReconciliationRun::query()->latest('id')->firstOrFail()->batch_id;
        DB::table('reconciliation_checks')->where('batch_id', $batch)->delete();

        foreach ([[FinancialMeasure::TAXES, '71.500000'], [FinancialMeasure::SALES_TOTAL, '93.250000']] as [$measure, $amount]) {
            DB::table('reconciliation_checks')->insert([
                'odoo_connection_id' => $this->connection->id, 'batch_id' => $batch, 'measure' => $measure, 'company_id' => $this->first->id, 'currency_code' => 'KWD',
                'period_start' => '2026-02-01', 'period_end' => '2026-02-28', 'status' => FinancialReconciler::DIFFERS, 'source_value' => $amount, 'local_value' => '1.000000', 'difference' => $amount,
                'checked_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // Both may see such amounts and the sales, so what is left between them is the tax.
        $keeps = [Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_RECONCILIATIONS, Permissions::SALES_VIEW];
        $sees = [...$keeps, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE];
        $page = fn (array $permissions): string => (string) $this->actingAs($this->userWith($permissions, [$this->first->id]))->getJson('/api/v1/admin/reconciliation')->assertOk()->getContent();
        $file = fn (array $permissions): string => $this->actingAs($this->userWith($permissions, [$this->first->id]))->get('/api/v1/admin/reconciliation/export')->assertOk()->streamedContent();

        foreach ([
            [$page, $keeps, false], [$page, $sees, true],
            // Seeing it does not take it along.
            [$file, [...$sees, Permissions::REPORTS_EXPORT, Permissions::FINANCE_EXPORT_SENSITIVE_JOURNALS], false],
            [$file, [...$sees, Permissions::REPORTS_EXPORT, Permissions::FINANCE_EXPORT_SENSITIVE_JOURNALS, Permissions::TAX_EXPORT], true],
        ] as [$read, $permissions, $shown]) {
            $said = $read($permissions);
            self::assertSame($shown, str_contains($said, '71.5'));
            self::assertStringContainsString('93.25', $said);
            self::assertStringContainsString(FinancialMeasure::TAXES, $said, 'that it differs is said to both');
        }
    }

    #[Test]
    public function the_export_endpoint_streams_csv_for_a_permitted_reader(): void
    {
        $this->reconcile(['sale.order' => []]);

        $user = $this->userWith(
            [Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH],
            [$this->first->id],
        );

        $response = $this->actingAs($user)->get('/api/v1/admin/reconciliation/export');

        $response->assertOk();
        self::assertStringContainsString('text/csv', (string) $response->headers->get('content-type'));
        // Without the mark at its head Excel reads Arabic names in the letters of another alphabet.
        self::assertStringStartsWith("\xEF\xBB\xBF", $response->streamedContent());
    }

    // ---------------------------------------------------------------- fixtures

    /**
     * Run one full reconciliation against a controlled Odoo.
     *
     * @param  array<string, list<array<string, mixed>>>  $groups  model → the groups Odoo returns
     */
    private function reconcile(array $groups, string $from = '2026-02-01', string $to = '2026-02-28'): void
    {
        $run = FinancialReconciler::plan($this->connection, null, $from, $to);
        $reconciler = new FinancialReconciler(new StandInOdoo($groups), $this->connection);

        do {
            $result = $reconciler->pass($run->fresh(), 100);
        } while (! $result['complete']);
    }

    private function row(string $measure, string $periodStart, string $currency = 'KWD'): ReconciliationCheck
    {
        return ReconciliationCheck::query()
            ->where('measure', $measure)
            ->where('company_id', $this->first->id)
            ->where('period_start', $periodStart)
            ->where('currency_code', $currency)
            ->firstOrFail();
    }

    private function order(int $companyId, string $total, string $currency, string $on, string $state = 'sale'): void
    {
        DB::table('sales_orders')->insert([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => random_int(100_000, 999_999),
            'company_id' => $companyId,
            'name' => 'SO-'.random_int(1000, 9999),
            'state' => $state,
            'currency_code' => $currency,
            'amount_untaxed' => $total,
            'amount_tax' => '0',
            'amount_total' => $total,
            'company_currency_code' => 'KWD',
            'date_order' => $on.' 10:00:00',
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function invoice(int $companyId, string $untaxed, string $tax, string $on): void
    {
        DB::table('invoices')->insert([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => random_int(100_000, 999_999),
            'company_id' => $companyId,
            'name' => 'INV-'.random_int(1000, 9999),
            'move_type' => 'out_invoice',
            'state' => 'posted',
            'payment_state' => 'not_paid',
            'invoice_date' => $on,
            'date' => $on,
            'currency_code' => 'KWD',
            'amount_untaxed' => $untaxed,
            'amount_tax' => $tax,
            'amount_total' => bcadd($untaxed, $tax, 3),
            'amount_residual' => bcadd($untaxed, $tax, 3),
            // The sync mirrors these three beside the unsigned magnitudes; a fixture that left
            // them at their column default was not a mirror row, and the measures that read them
            // reconciled a zero against Odoo without the test noticing.
            'amount_untaxed_signed' => $untaxed,
            'amount_total_signed' => bcadd($untaxed, $tax, 3),
            'amount_residual_signed' => bcadd($untaxed, $tax, 3),
            'company_currency_code' => 'KWD',
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function receivable(int $companyId, string $residual, string $on): void
    {
        DB::table('accounting_entry_lines')->insert([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => random_int(100_000, 999_999),
            'company_id' => $companyId,
            'move_odoo_id' => random_int(100_000, 999_999),
            'move_name' => 'INV/2026/0001',
            'move_type' => 'out_invoice',
            'move_state' => 'posted',
            'account_odoo_id' => 11,
            'account_type' => 'asset_receivable',
            'internal_group' => 'asset',
            'date' => $on,
            'name' => 'A receivable',
            'debit' => $residual,
            'credit' => '0',
            'balance' => $residual,
            'amount_residual' => $residual,
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'reconciled' => false,
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

/**
 * An Odoo that answers exactly what a test says it answers, and has no write path at all.
 *
 * Every method but `readGroup` either refuses or returns nothing: the reconciliation uses only
 * server-side aggregation, and a stand-in that answered `searchRead` would let a regression that
 * started reading records pass unnoticed.
 */
final class StandInOdoo implements OdooProvider
{
    public int $reads = 0;

    /** @var list<array{model: string, domain: list<mixed>, fields: list<string>, group_by: list<string>}> */
    public array $calls = [];

    /**
     * @param  array<string, list<array<string, mixed>>>  $groups
     * @param  list<string>  $unavailable  models this database does not have
     * @param  list<string>  $refuse  models the integration user may not read
     */
    public function __construct(
        private readonly array $groups,
        private readonly array $unavailable = [],
        private readonly array $refuse = [],
    ) {}

    public function name(): string
    {
        return 'stand-in';
    }

    public function isDemo(): bool
    {
        return true;
    }

    public function testConnection(): array
    {
        return ['ok' => true];
    }

    public function version(): array
    {
        return ['server_serie' => '19.0'];
    }

    public function fieldsGet(string $model, array $attributes = ['string', 'type', 'required', 'store', 'relation']): array
    {
        return [];
    }

    public function searchRead(string $model, array $domain, array $fields, int $offset = 0, int $limit = 200, array $options = []): OdooPage
    {
        throw new \LogicException('the financial reconciliation reads aggregates, never records');
    }

    public function searchCount(string $model, array $domain, array $options = []): int
    {
        throw new \LogicException('the financial reconciliation counts nothing; that is the structural half');
    }

    public function read(string $model, array $ids, array $fields, array $options = []): array
    {
        throw new \LogicException('the financial reconciliation reads aggregates, never records');
    }

    public function readGroup(string $model, array $domain, array $fields, array $groupBy, array $options = []): array
    {
        if (in_array($model, $this->refuse, true)) {
            throw new OdooPermissionException('The integration user may not read '.$model.'.');
        }

        $this->reads++;
        $this->calls[] = [
            'model' => $model,
            'domain' => $domain,
            'fields' => $fields,
            'group_by' => $groupBy,
        ];

        return $this->groups[$model] ?? [];
    }

    public function modelIsAvailable(string $model): bool
    {
        return ! in_array($model, $this->unavailable, true);
    }

    public function checkAccessRights(string $model, string $operation): ?bool
    {
        return $operation === 'read';
    }
}
