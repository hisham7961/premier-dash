<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Reorder\DecisionLog;
use App\Domain\Intelligence\Reorder\ReorderEngine;
use App\Models\Product;
use App\Models\ReorderDecision;
use App\Models\ReportExport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * V3 §34's local approval, rejection, notes and export.
 *
 * The engine is pinned elsewhere. What is pinned here is the part of §34 that *writes*: who may
 * decide, what a decision is recorded against, what happens when the figure moves underneath it,
 * and the two promises the whole module rests on — that nothing is written to Odoo, and that no
 * status here was ever inferred from a purchase order found there.
 *
 * The fixture is the engine's: twenty-four flat months of three hundred a month, one supplier whose
 * two completed purchases took ten days, fifty units on the shelf, read on 15 July 2026. That gives
 * a suggested quantity of 46.774, which is the figure every decision below is taken against.
 */
final class ReorderDecisionTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private int $otherCompanyId;

    private int $productId;

    private int $supplierId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-07-15 09:00:00', 'Asia/Kuwait'));
        Storage::fake('local');

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;

        $this->productId = $this->product(601, 'Amoxicillin 500mg');

        $this->supplierId = DB::table('partners')->insertGetId([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 700, 'company_id' => null,
            'name' => 'Wholesaler 700', 'is_company' => true, 'is_supplier' => true,
            'supplier_rank' => 2, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->balance($this->productId, 3001, '50');

        for ($i = 0; $i < 24; $i++) {
            $this->monthlySale(9000 + $i, $i, $this->productId, 601, '300');
        }

        $this->completedPurchase(4001, '2026-05-01', '2026-05-11', $this->productId);
    }

    // ── Who may decide ─────────────────────────────────────────────────────────────────

    #[Test]
    public function a_reader_who_may_look_at_the_list_may_not_decide_on_it(): void
    {
        /*
         * §34 asks for approval; it does not ask that everyone who can read a recommendation can
         * commit the company's money to one. A buyer who prepares the list and an owner who signs
         * it off are different people in most businesses, so they are different permissions here.
         */
        $this->signIn($this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::INVENTORY_VIEW, Permissions::SALES_VIEW],
            [$this->companyId],
        ));

        $this->getJson($this->listUrl(['products' => [$this->productId]]))
            ->assertOk()
            ->assertJsonPath('meta.can_decide', false);

        $this->postJson($this->decideUrl(), $this->body())->assertForbidden();

        self::assertSame(0, ReorderDecision::query()->count(), 'and nothing was written on the way out');
    }

    #[Test]
    public function a_reader_who_may_decide_sees_that_they_may(): void
    {
        $this->signIn($this->userWithEverything([$this->companyId]));

        $this->getJson($this->listUrl(['products' => [$this->productId]]))
            ->assertOk()
            ->assertJsonPath('meta.can_decide', true)
            ->assertJsonPath('meta.decision_statuses', ReorderDecision::STATUSES);
    }

    // ── What a decision is recorded against ────────────────────────────────────────────

    #[Test]
    public function a_decision_keeps_the_figures_it_was_taken_against(): void
    {
        $this->signIn($this->userWithEverything([$this->companyId]));

        $response = $this->postJson($this->decideUrl(), $this->body([
            'note' => 'Call them before Thursday.',
            'reference' => 'LOCAL-77',
        ]))->assertCreated();

        self::assertSame(ReorderDecision::APPROVED, $response->json('data.decision.status'));
        self::assertTrue($response->json('data.decision.open'));
        self::assertSame('Call them before Thursday.', $response->json('data.decision.note'));
        self::assertSame('LOCAL-77', $response->json('data.decision.reference'));

        // The engine's own figure at the moment of the decision, not one the caller supplied.
        self::assertSame('46.774', $response->json('data.decision.decided_against.quantity'));
        self::assertSame('96.774', $response->json('data.decision.decided_against.reorder_point'));
        self::assertSame('KWD', $response->json('data.decision.decided_against.cost_currency'));
        self::assertSame('critical', $response->json('data.decision.decided_against.risk'));

        // And the recommendation it was taken against travels back, so a client need not ask twice.
        self::assertSame('46.774', $response->json('data.recommendation.suggested_quantity'));
    }

    #[Test]
    public function a_decision_says_on_its_face_that_it_is_local_and_not_odoo(): void
    {
        $this->signIn($this->userWithEverything([$this->companyId]));

        $decision = $this->postJson($this->decideUrl(), $this->body(['status' => ReorderDecision::ORDERED]))
            ->assertCreated()
            ->json('data.decision');

        /*
         * §34 forbids marking a recommendation as ordered without evidence or an explicit local
         * status. "Ordered" here is the explicit local status and nothing more, and the payload
         * says so in both languages rather than leaving a reader to infer it from documentation
         * they will not read.
         */
        self::assertSame('local', $decision['source']);
        self::assertStringContainsString('Nothing was written to Odoo', $decision['source_note']);
        self::assertStringContainsString('أودو', $decision['source_note_ar']);
        self::assertSame('marked as ordered', $decision['status_label']);
        self::assertFalse($decision['open'], 'an order already placed is not still to be placed');
    }

    #[Test]
    public function nothing_about_a_decision_reaches_any_mirrored_table(): void
    {
        $this->signIn($this->userWithEverything([$this->companyId]));

        $before = [
            'purchase_orders' => DB::table('purchase_orders')->count(),
            'purchase_order_items' => DB::table('purchase_order_items')->count(),
            'inventory_balances' => DB::table('inventory_balances')->count(),
            'shipments' => DB::table('shipments')->count(),
        ];

        $this->postJson($this->decideUrl(), $this->body(['status' => ReorderDecision::ORDERED]))
            ->assertCreated();

        foreach ($before as $table => $count) {
            self::assertSame($count, DB::table($table)->count(), "{$table} was written to");
        }

        // The decision row itself carries none of the three columns a mirrored row has, so it
        // cannot be mistaken for one or swept up by a sync.
        $columns = array_keys((array) DB::table('reorder_decisions')->first());

        foreach (['odoo_connection_id', 'odoo_id', 'synced_at'] as $mirrorColumn) {
            self::assertNotContains($mirrorColumn, $columns);
        }
    }

    #[Test]
    public function withdrawing_a_decision_records_no_figures_at_all(): void
    {
        $this->signIn($this->userWithEverything([$this->companyId]));

        $decision = $this->postJson($this->decideUrl(), $this->body([
            'status' => ReorderDecision::CLEARED,
            'note' => 'Not this month.',
        ]))->assertCreated()->json('data.decision');

        /*
         * A withdrawal is not a decision about a number. Keeping the quantity would leave a row
         * that reads as though forty-six units had been cleared, which is not what happened.
         */
        self::assertNull($decision['decided_against']['quantity']);
        self::assertNull($decision['decided_against']['reorder_point']);
        self::assertNull($decision['decided_against']['risk']);
        self::assertSame('Not this month.', $decision['note']);
        self::assertFalse($decision['open']);
    }

    // ── The figure moving underneath a decision ────────────────────────────────────────

    #[Test]
    public function a_decision_against_a_figure_that_has_already_moved_is_refused_with_both_numbers(): void
    {
        $this->signIn($this->userWithEverything([$this->companyId]));

        $response = $this->postJson($this->decideUrl(), $this->body([
            // What the reader's screen was showing when they clicked.
            'against_quantity' => '200.000',
        ]))->assertStatus(409);

        $response->assertJsonPath('error', 'figure_moved')
            ->assertJsonPath('you_saw', '200.000')
            ->assertJsonPath('it_now_asks', '46.774');

        self::assertStringContainsString('decide again', (string) $response->json('message'));
        self::assertStringContainsString('قرّر من جديد', (string) $response->json('message_ar'));

        // Refused means refused: an owner who approved two hundred has not approved forty-seven.
        self::assertSame(0, ReorderDecision::query()->count());
    }

    #[Test]
    public function a_decision_against_the_figure_actually_on_screen_goes_through(): void
    {
        $this->signIn($this->userWithEverything([$this->companyId]));

        $this->postJson($this->decideUrl(), $this->body(['against_quantity' => '46.774']))
            ->assertCreated();

        self::assertSame(1, ReorderDecision::query()->count());
    }

    #[Test]
    public function a_standing_decision_whose_figure_has_since_moved_says_so_beside_the_row(): void
    {
        $this->signIn($this->userWithEverything([$this->companyId]));

        $this->postJson($this->decideUrl(), $this->body())->assertCreated();

        // Ten units left on the shelf instead of fifty, so the same policy now asks for forty more.
        DB::table('inventory_balances')->where('odoo_id', 3001)->update([
            'quantity' => '10', 'available_quantity' => '10',
        ]);

        $row = $this->getJson($this->listUrl(['products' => [$this->productId]]))
            ->assertOk()
            ->json('data.0');

        self::assertSame('86.774', $row['suggested_quantity']);
        self::assertSame(ReorderDecision::APPROVED, $row['decision']['status']);

        /*
         * The whole point of storing the figure. A green tick beside 86.774 would have signed the
         * owner's name to a quantity they never saw; this says what they did approve and what has
         * changed since, in both languages, with the difference named.
         */
        self::assertSame('46.774', $row['decision_moved']['was']);
        self::assertSame('86.774', $row['decision_moved']['now']);
        self::assertSame('40.000', $row['decision_moved']['difference']);
        self::assertStringContainsString('an increase', $row['decision_moved']['en']);
        self::assertStringContainsString('بزيادة', $row['decision_moved']['ar']);
    }

    #[Test]
    public function a_standing_decision_that_still_matches_says_nothing(): void
    {
        $this->signIn($this->userWithEverything([$this->companyId]));

        $this->postJson($this->decideUrl(), $this->body())->assertCreated();

        $row = $this->getJson($this->listUrl(['products' => [$this->productId]]))
            ->assertOk()
            ->json('data.0');

        self::assertSame(ReorderDecision::APPROVED, $row['decision']['status']);
        self::assertNull($row['decision_moved'], 'silence is the right answer when nothing has moved');
    }

    // ── The log ────────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_log_is_append_only_and_the_latest_entry_is_what_stands(): void
    {
        $this->signIn($this->userWithEverything([$this->companyId]));

        $this->postJson($this->decideUrl(), $this->body(['note' => 'First thoughts.']))->assertCreated();
        $this->travel(1)->hours();
        $this->postJson($this->decideUrl(), $this->body([
            'status' => ReorderDecision::REJECTED,
            'note' => 'Changed my mind.',
        ]))->assertCreated();

        // Both rows survive. A change of mind is an entry, not an edit.
        self::assertSame(2, ReorderDecision::query()->count());

        $history = $this->getJson($this->historyUrl())->assertOk();

        self::assertSame(2, $history->json('meta.decisions'));
        self::assertSame(ReorderDecision::REJECTED, $history->json('data.0.status'));
        self::assertSame(ReorderDecision::APPROVED, $history->json('data.1.status'));
        self::assertSame('Changed my mind.', $history->json('data.0.note'));
        self::assertSame('First thoughts.', $history->json('data.1.note'));
        self::assertStringContainsString('is edited or deleted', $history->json('meta.append_only'));

        // And only the last of them stands.
        $standing = $this->getJson($this->decisionsUrl(['products' => [$this->productId]]))->assertOk();

        self::assertSame(1, $standing->json('meta.decisions'));
        self::assertSame(0, $standing->json('meta.open'), 'a rejection is not still to be bought');
        self::assertSame(ReorderDecision::REJECTED, $standing->json('data.0.status'));
    }

    #[Test]
    public function a_decision_names_the_person_who_took_it(): void
    {
        $user = $this->userWithEverything([$this->companyId]);
        $this->signIn($user);

        $this->postJson($this->decideUrl(), $this->body())->assertCreated();

        $standing = $this->getJson($this->decisionsUrl())->assertOk();

        self::assertSame($user->id, $standing->json('data.0.decided_by'));
        self::assertSame($user->name, $standing->json('data.0.decided_by_name'));
    }

    // ── Scope ──────────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_decision_cannot_be_filed_against_a_company_the_reader_was_not_granted(): void
    {
        $this->signIn($this->userWithEverything([$this->companyId]));

        $this->postJson($this->decideUrl(), $this->body(['company' => $this->otherCompanyId]))
            ->assertForbidden()
            ->assertJsonPath('error', 'company_out_of_scope');

        self::assertSame(0, ReorderDecision::query()->count());
    }

    #[Test]
    public function another_companys_decision_is_not_in_this_readers_answer(): void
    {
        // Filed by somebody who holds the second company, against the second company.
        $this->signIn($this->userWithEverything([$this->otherCompanyId]));
        $this->postJson($this->decideUrl(), $this->body([
            'company' => $this->otherCompanyId,
            'status' => ReorderDecision::ORDERED,
        ]))->assertCreated();

        self::assertSame(1, ReorderDecision::query()->count());

        // And invisible to a reader granted only the first, on every route that reads one.
        $this->signIn($this->userWithEverything([$this->companyId]));

        self::assertSame([], $this->getJson($this->decisionsUrl())->assertOk()->json('data'));
        $this->getJson($this->historyUrl(['company' => $this->otherCompanyId]))
            ->assertForbidden()
            ->assertJsonPath('error', 'company_out_of_scope');

        $row = $this->getJson($this->listUrl(['products' => [$this->productId]]))
            ->assertOk()
            ->json('data.0');

        self::assertNull($row['decision'], 'a sister company\'s decision is not this company\'s');
    }

    #[Test]
    public function a_decision_cannot_be_filed_about_a_product_outside_the_readers_data(): void
    {
        $this->signIn($this->userWithEverything([$this->companyId]));

        $this->postJson($this->decideUrl(), $this->body(['product' => $this->productId + 9999]))
            ->assertStatus(422)
            ->assertJsonPath('error', 'unknown_product');

        self::assertSame(0, ReorderDecision::query()->count());
    }

    #[Test]
    public function what_stands_is_the_latest_decision_by_when_it_was_taken_and_not_by_what_was_written_last(): void
    {
        /*
         * Written out of order on purpose: the decision that stands is dated 10:00 and was inserted
         * first, the superseded one is dated 09:00 and was inserted second. A read that takes
         * whichever row the database happened to return last — which is what dropping the
         * window-function filter leaves behind, since nothing orders a subquery's output — answers
         * with the nine o'clock rejection. Nothing in the row counts would show it, because the
         * answer is keyed by company and product and a second row for the same pair simply
         * overwrites the first.
         */
        $user = $this->userWithEverything([$this->companyId]);

        $this->decisionRow($user->id, ReorderDecision::APPROVED, '2026-07-15 10:00:00', 'The one that stands.');
        $this->decisionRow($user->id, ReorderDecision::REJECTED, '2026-07-15 09:00:00', 'Superseded.');

        $this->signIn($user);

        $standing = $this->getJson($this->decisionsUrl(['products' => [$this->productId]]))->assertOk();

        self::assertSame(1, $standing->json('meta.decisions'));
        self::assertSame(ReorderDecision::APPROVED, $standing->json('data.0.status'));
        self::assertSame('The one that stands.', $standing->json('data.0.note'));

        // And it is the one the list hangs beside the figure, too.
        self::assertSame(
            ReorderDecision::APPROVED,
            $this->getJson($this->listUrl(['products' => [$this->productId]]))
                ->assertOk()
                ->json('data.0.decision.status'),
        );
    }

    // ── The log's own boundary ─────────────────────────────────────────────────────────

    #[Test]
    public function the_log_refuses_a_company_out_of_scope_even_when_no_controller_is_in_the_way(): void
    {
        /*
         * The route checks the company too, and that check is the one a reader sees. This is the
         * one that matters: the log is what an AI tool, a queued job or next year's second screen
         * will call, and a boundary that only exists in a controller is a boundary that holds until
         * the first caller that is not that controller.
         */
        $user = $this->userWithEverything([$this->companyId]);
        $context = MetricContext::from(
            $this->contextFor($user, [$this->companyId]),
            DateRange::preset('last_30_days'),
        );
        $log = app(DecisionLog::class);

        self::assertNull($log->record(
            context: $context,
            companyId: $this->otherCompanyId,
            productId: $this->productId,
            status: ReorderDecision::APPROVED,
            by: $user,
        ));
        self::assertSame(0, ReorderDecision::query()->count());

        // A decision that does exist in the other company, so an unscoped read would find one.
        $this->decisionRow($user->id, ReorderDecision::ORDERED, '2026-07-15 08:00:00', 'Theirs.', $this->otherCompanyId);

        self::assertSame([], $log->history($this->otherCompanyId, $this->productId, $context));
        self::assertSame([], $log->current([$this->productId], $context));
        // And it is still there: refusing to read it is not deleting it.
        self::assertSame(1, ReorderDecision::query()->count());
    }

    #[Test]
    public function the_log_strips_the_figures_off_a_withdrawal_whatever_it_is_handed(): void
    {
        /*
         * The route never hands a recommendation along with a withdrawal, so this guard is
         * unreachable through it today. It is here because the log is the boundary and the next
         * caller may not be that route: a withdrawal that kept its quantity leaves a row reading as
         * though forty-six units had been cleared, which is not a thing that happened.
         */
        $user = $this->userWithEverything([$this->companyId]);
        $context = MetricContext::from(
            $this->contextFor($user, [$this->companyId]),
            DateRange::preset('last_30_days'),
        );

        $recommendation = app(ReorderEngine::class)
            ->recommend([$this->productId], $context)[$this->companyId][$this->productId];

        self::assertNotNull($recommendation->suggestedQuantity, 'the fixture has a figure to strip');

        $cleared = app(DecisionLog::class)->record(
            context: $context,
            companyId: $this->companyId,
            productId: $this->productId,
            status: ReorderDecision::CLEARED,
            by: $user,
            against: $recommendation,
        );

        self::assertNotNull($cleared);
        self::assertNull($cleared->quantity);
        self::assertNull($cleared->reorderPoint);
        self::assertNull($cleared->cost);
        self::assertNull($cleared->costCurrency);
        self::assertNull($cleared->risk);
    }

    #[Test]
    public function the_log_refuses_a_status_it_does_not_hold_even_when_no_validator_is_in_the_way(): void
    {
        $user = $this->userWithEverything([$this->companyId]);
        $context = MetricContext::from(
            $this->contextFor($user, [$this->companyId]),
            DateRange::preset('last_30_days'),
        );

        self::assertNull(app(DecisionLog::class)->record(
            context: $context,
            companyId: $this->companyId,
            productId: $this->productId,
            // §34's statuses are a closed set. "Raised in Odoo" is not one of them and never can be.
            status: 'raised_in_odoo',
            by: $user,
        ));
        self::assertSame(0, ReorderDecision::query()->count());
    }

    // ── What the routes refuse ─────────────────────────────────────────────────────────

    #[Test]
    public function a_status_this_platform_does_not_hold_is_refused(): void
    {
        $this->signIn($this->userWithEverything([$this->companyId]));

        $this->postJson($this->decideUrl(), $this->body(['status' => 'purchased_in_odoo']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');
    }

    #[Test]
    public function a_log_is_read_one_product_in_one_company_at_a_time(): void
    {
        $this->signIn($this->userWithEverything([$this->companyId]));

        $this->getJson('/api/v1/analytics/reorder/decisions/history')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['company', 'product']);
    }

    // ── §34's export ───────────────────────────────────────────────────────────────────

    #[Test]
    public function the_export_carries_every_term_the_decision_and_the_warning_that_it_is_local(): void
    {
        $this->signIn($this->userWithEverything([$this->companyId]));

        $this->postJson($this->decideUrl(), $this->body(['note' => 'Agreed on the phone.']))
            ->assertCreated();

        $this->postJson($this->exportUrl(), [
            'format' => 'csv',
            'products' => [$this->productId],
        ])->assertCreated()->assertJsonPath('meta.recommendations', 1);

        $export = ReportExport::query()->latest('id')->firstOrFail();
        self::assertSame('completed', $export->status, (string) $export->error);

        $file = (string) Storage::disk('local')->get((string) $export->file_path);
        [$headers, $row] = $this->table($file);

        // §34's display list, in the file rather than only on the screen.
        foreach ([
            'Product', 'Risk', 'On hand', 'Incoming', 'Inventory position', 'Demand per day',
            'Reorder point', 'Suggested quantity', 'Estimated depletion', 'Order by',
            'Estimated cost', 'Supplier', 'Explanation',
        ] as $column) {
            self::assertContains($column, $headers, "§34 asks for '{$column}' in the export.");
        }

        $cells = array_combine($headers, $row);
        self::assertSame('Amoxicillin 500mg', $cells['Product']);
        self::assertSame('critical', $cells['Risk']);
        self::assertSame('50.000', $cells['On hand']);
        self::assertSame('46.774', $cells['Suggested quantity']);
        self::assertSame('Wholesaler 700', $cells['Supplier']);
        self::assertStringContainsString('reorder point', $cells['Explanation']);

        // The local decision, labelled for a reader who was not in the room.
        self::assertSame('approved', $cells['Local decision']);
        self::assertSame('46.774', $cells['Decided against']);
        self::assertSame('Agreed on the phone.', $cells['Note']);

        self::assertStringContainsString('not purchase orders', $file);
        self::assertStringContainsString('do not mean anything was actually ordered', $file);
    }

    #[Test]
    public function a_product_the_engine_would_not_size_is_a_row_in_the_file_and_not_a_gap(): void
    {
        $quiet = $this->product(602, 'Paracetamol 500mg');
        $this->balance($quiet, 3002, '900');

        $this->signIn($this->userWithEverything([$this->companyId]));

        $this->postJson($this->exportUrl(), [
            'format' => 'csv',
            'products' => [$this->productId, $quiet],
        ])->assertCreated();

        $file = (string) Storage::disk('local')->get(
            (string) ReportExport::query()->latest('id')->firstOrFail()->file_path,
        );

        self::assertStringContainsString('Paracetamol 500mg', $file);
        // Eleven products quietly dropped would leave a file that looks complete. This one says so.
        self::assertStringContainsString('could not be sized', $file);
        self::assertStringContainsString('No order can be sized for this product', $file);
    }

    #[Test]
    public function carrying_the_list_out_of_the_building_is_its_own_permission(): void
    {
        $this->signIn($this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::INVENTORY_VIEW, Permissions::SALES_VIEW],
            [$this->companyId],
        ));

        $this->postJson($this->exportUrl(), ['format' => 'csv', 'products' => [$this->productId]])
            ->assertForbidden();

        self::assertSame(0, ReportExport::query()->count(), 'and nothing was written on the way out');
    }

    #[Test]
    public function the_export_is_filed_with_the_question_it_answered(): void
    {
        $this->signIn($this->userWithEverything([$this->companyId]));

        $this->postJson($this->exportUrl(), [
            'format' => 'csv',
            'products' => [$this->productId],
            'actionable_only' => true,
        ])->assertCreated();

        $filters = ReportExport::query()->latest('id')->firstOrFail()->filters;

        // "Somebody exported a reorder list" is not an answer to "which stock levels left the
        // building". This is.
        self::assertSame('reorder', $filters['view']);
        self::assertSame([$this->productId], $filters['products']);
        self::assertSame([$this->companyId], $filters['companies']);
        self::assertTrue($filters['actionable_only']);
        self::assertSame('request', $filters['products_from']);
    }

    // ── Fixture ────────────────────────────────────────────────────────────────────────

    /** A decision asks for the password again, so whoever takes one is signed in as somebody who has just typed it. */
    private function signIn(User $user): void
    {
        // The guard remembers whoever it saw last, across calls in one test.
        $this->app['auth']->forgetGuards();
        $this->actingAs($user);
    }

    /**
     * The header row and the first data row of a CSV, past its commented provenance block.
     *
     * @return array{0: list<string>, 1: list<string>}
     */
    private function table(string $file): array
    {
        $rows = [];

        foreach (explode("\n", $file) as $line) {
            $line = trim(str_replace("\xEF\xBB\xBF", '', $line));

            if ($line === '') {
                continue;
            }

            $fields = str_getcsv($line, ',', '"', '');

            if (($fields[0] ?? null) === null || str_starts_with((string) $fields[0], '#')) {
                continue;
            }

            $rows[] = $fields;
        }

        self::assertGreaterThanOrEqual(2, count($rows), 'the file has a header and at least one row');

        return [$rows[0], $rows[1]];
    }

    /** One row written straight into the log, so a read can be tested against a date it chose. */
    private function decisionRow(
        int $userId,
        string $status,
        string $decidedAt,
        string $note,
        ?int $companyId = null,
    ): void {
        DB::table('reorder_decisions')->insert([
            'company_id' => $companyId ?? $this->companyId, 'product_id' => $this->productId,
            'status' => $status, 'note' => $note, 'quantity' => '46.774194',
            'decided_by' => $userId, 'decided_at' => $decidedAt,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function body(array $overrides = []): array
    {
        return [
            'company' => $this->companyId,
            'product' => $this->productId,
            'status' => ReorderDecision::APPROVED,
            ...$overrides,
        ];
    }

    /** @param array<string, mixed> $query */
    private function listUrl(array $query = []): string
    {
        return '/api/v1/analytics/reorder'.($query === [] ? '' : '?'.http_build_query($query));
    }

    private function decideUrl(): string
    {
        return '/api/v1/analytics/reorder/decisions';
    }

    /** @param array<string, mixed> $query */
    private function decisionsUrl(array $query = []): string
    {
        return '/api/v1/analytics/reorder/decisions'.($query === [] ? '' : '?'.http_build_query($query));
    }

    /** @param array<string, mixed> $query */
    private function historyUrl(array $query = []): string
    {
        return '/api/v1/analytics/reorder/decisions/history?'.http_build_query([
            'company' => $this->companyId,
            'product' => $this->productId,
            ...$query,
        ]);
    }

    private function exportUrl(): string
    {
        return '/api/v1/analytics/reorder/export';
    }

    private function product(int $odooId, string $name): int
    {
        return Product::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId, 'company_id' => null,
            'name' => $name, 'default_code' => 'P-'.$odooId, 'product_type' => 'consu',
            'is_storable' => true, 'uom_name' => 'Units', 'list_price' => '3.000',
            'standard_price' => '1.500', 'currency_code' => 'KWD', 'active' => true, 'synced_at' => now(),
        ])->id;
    }

    private function balance(int $productId, int $odooId, string $quantity, ?int $companyId = null): void
    {
        DB::table('inventory_balances')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId,
            'company_id' => $companyId ?? $this->companyId, 'product_id' => $productId,
            'product_odoo_id' => 601, 'location_odoo_id' => 8, 'location_usage' => 'internal',
            'quantity' => $quantity, 'reserved_quantity' => '0', 'available_quantity' => $quantity,
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function monthlySale(
        int $odooId,
        int $monthsAgo,
        int $productId,
        int $productOdooId,
        string $quantity,
    ): void {
        $at = CarbonImmutable::parse('2026-06-01', 'Asia/Kuwait')
            ->subMonthsNoOverflow($monthsAgo)
            ->setTime(10, 0)
            ->toDateTimeString();

        $orderId = DB::table('sales_orders')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId,
            'company_id' => $this->companyId, 'name' => 'SO/'.$odooId,
            'partner_odoo_id' => 500, 'commercial_partner_odoo_id' => 500, 'partner_name' => 'Clinic',
            'date_order' => $at, 'state' => 'sale', 'invoice_status' => 'invoiced',
            'delivery_status' => 'full', 'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => '0', 'amount_tax' => '0', 'amount_total' => '0',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('sales_order_items')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId * 10,
            'sales_order_id' => $orderId, 'order_odoo_id' => $odooId, 'company_id' => $this->companyId,
            'product_id' => $productId, 'product_odoo_id' => $productOdooId, 'name' => 'Line',
            'product_uom_qty' => $quantity, 'qty_delivered' => $quantity, 'qty_invoiced' => $quantity,
            'price_unit' => '3.000', 'discount' => '0', 'price_subtotal' => '0',
            'price_total' => '0', 'price_tax' => '0', 'currency_code' => 'KWD',
            'sequence' => 10, 'order_date' => $at,
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function completedPurchase(int $odooId, string $orderedOn, string $doneOn, int $productId): void
    {
        $orderId = DB::table('purchase_orders')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId,
            'company_id' => $this->companyId, 'name' => 'PO/'.$odooId, 'partner_id' => $this->supplierId,
            'partner_odoo_id' => 700, 'partner_name' => 'Wholesaler 700',
            'date_order' => $orderedOn.' 10:00:00', 'state' => 'purchase',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => '0', 'amount_tax' => '0', 'amount_total' => '0',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('purchase_order_items')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId * 10,
            'purchase_order_id' => $orderId, 'order_odoo_id' => $odooId,
            'company_id' => $this->companyId, 'product_id' => $productId, 'product_odoo_id' => 601,
            'name' => 'Line', 'product_qty' => '100', 'qty_received' => '100', 'qty_invoiced' => '100',
            'price_unit' => '1.500', 'discount' => '0', 'price_subtotal' => '0',
            'price_total' => '0', 'price_tax' => '0', 'currency_code' => 'KWD',
            'order_date' => $orderedOn.' 10:00:00',
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('shipments')->insert([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => $odooId + 5000,
            'company_id' => $this->companyId, 'name' => 'WH/IN/'.$odooId,
            'picking_type_code' => 'incoming', 'state' => 'done',
            'scheduled_date' => $orderedOn.' 10:00:00', 'date_done' => $doneOn.' 10:00:00',
            'purchase_order_odoo_id' => $odooId, 'synced_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
