<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Agents\TaskClassifier;
use App\Domain\Ai\Answer\Answer;
use App\Domain\Ai\Answer\Answerer;
use App\Domain\Ai\Answer\Block;
use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Ai\Gateway\AiChat;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Routing\Router;
use App\Domain\Ai\Tools\Definitions\ReportCatalogueTool;
use App\Domain\Ai\Tools\Definitions\ReportTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiRoutingProfile;
use App\Models\AiRoutingStep;
use App\Models\Company;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A request for a report is answered with a report — §18.
 *
 * *"Do not return only a text explanation when the user requests an actual report. Do not let
 * the language model independently fabricate report data or files."*
 *
 * The two halves are tested separately because they fail separately. The first is that the
 * report is real: the rows come out of `ReportExecutor`, the same class the Reports Centre's own
 * endpoint calls, and a report the reader may not run is refused in the same words as one that
 * does not exist. The second is that the file is not the model's: there is no tool that writes
 * one, so what the answer carries is an offer the clients turn into the reader's own request
 * through the export endpoints that already hold the permission, the throttle and the audit row.
 *
 * The model throughout is a scripted fake and no request leaves.
 */
final class ReportAnswerTest extends TestCase
{
    use RefreshDatabase;

    private Company $alpha;

    private int $connectionId;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();

        [$connection, $this->alpha] = $this->seedCompanies();
        $this->connectionId = $connection->id;

        $this->product = Product::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 911,
            'company_id' => null,
            'name' => 'Caliper set',
            'default_code' => 'SKU-911',
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'list_price' => '300.000',
            'standard_price' => '200.000',
            'currency_code' => 'KWD',
            'active' => true,
            'synced_at' => now(),
        ]);

        AiSettings::put(AiSettings::URL, 'http://127.0.0.1:4000');
        AiSettings::put(AiSettings::KEY, 'sk-premier-test-key-1234', true);
        AiSettings::put(AiSettings::ENABLED, true);
        AiGateway::rememberProbe(true);
    }

    // ─── list_reports ─────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_catalogue_lists_only_the_reports_this_reader_can_run(): void
    {
        $sales = $this->reader([Permissions::REPORTS_VIEW, Permissions::SALES_VIEW, Permissions::SALES_VIEW_CUSTOMERS]);
        $listed = $this->list($sales);

        self::assertContains('sales_by_customer', $listed);
        // A finance report names nothing to a sales reader — not even that it exists. The HTTP
        // endpoint answers 404 rather than 403 for the same reason.
        self::assertNotContains('receivables_ageing', $listed);

        $finance = $this->reader([Permissions::REPORTS_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_RECEIVABLES]);
        self::assertContains('receivables_ageing', $this->list($finance));
    }

    #[Test]
    public function the_catalogue_returns_definitions_and_never_a_figure(): void
    {
        $this->someSales($this->alpha, '1200.000');
        $user = $this->reader();

        $result = (new ReportCatalogueTool)->run([], $this->context($user));

        self::assertSame(Classification::PUBLIC, $result->classification);
        // Nothing in a definitions payload is a measurement, so nothing in it can ground a
        // figure the model writes.
        self::assertSame([], $result->measured());
        self::assertSame([], $result->entities);

        $first = $result->data['reports'][0];
        self::assertArrayHasKey('metrics', $first);
        self::assertArrayHasKey('grouped_by', $first);
        self::assertArrayHasKey('formats', $first);
    }

    // ─── run_report ───────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_report_that_does_not_exist_is_refused_with_the_ones_that_do(): void
    {
        $user = $this->reader();

        try {
            (new ReportTool)->run(['report' => 'quarterly_board_pack'], $this->context($user));
            self::fail('A report nobody declared should not have run.');
        } catch (ToolRefused $e) {
            self::assertStringContainsString('quarterly_board_pack', $e->getMessage());
            // Useful to the model: it can pick one that exists on its next turn.
            self::assertStringContainsString('sales_by_customer', $e->getMessage());
        }
    }

    #[Test]
    public function a_report_this_reader_may_not_run_is_refused_as_though_it_did_not_exist(): void
    {
        $user = $this->reader([Permissions::REPORTS_VIEW, Permissions::SALES_VIEW, Permissions::SALES_VIEW_CUSTOMERS]);

        try {
            (new ReportTool)->run(['report' => 'receivables_ageing'], $this->context($user));
            self::fail('A report outside this reader\'s permissions should not have run.');
        } catch (ToolRefused $e) {
            // The same sentence as the unknown-report case. A refusal that said "you may not
            // see this one" would confirm the report exists, which is the thing being withheld.
            self::assertStringContainsString('is not a report this reader can run', $e->getMessage());
            self::assertStringNotContainsString('receivables_ageing,', $e->getMessage());
        }
    }

    #[Test]
    public function a_grouped_report_comes_back_with_the_rows_the_engine_measured(): void
    {
        $this->someSales($this->alpha, '1200.000', 'Gulf Trading Co');
        $user = $this->reader();

        $result = (new ReportTool)->run(
            ['report' => 'sales_by_customer', 'range' => 'last_30_days'],
            $this->context($user),
        );

        self::assertSame('sales_by_customer', $result->data['report']['key']);
        self::assertNotSame([], $result->data['rows']);
        self::assertArrayHasKey('totals', $result->data);

        // The identity behind the label, so the name can be tokenised before it leaves and
        // restored afterwards — the same route `query_metrics` takes.
        self::assertSame('customer', $result->entities[0]['kind']);
        self::assertSame('Gulf Trading Co', $result->entities[0]['name']);
        self::assertSame(Classification::CONFIDENTIAL, $result->classification);

        // The columns are the registries' own, in both languages, so the assistant and the
        // Reports Centre cannot disagree about what a column is called.
        $keys = array_column($result->data['columns'], 'key');
        self::assertContains('customer', $keys);
        self::assertContains('revenue', $keys);
    }

    #[Test]
    public function a_register_of_documents_returns_its_shape_and_not_its_rows(): void
    {
        $this->someSales($this->alpha, '1200.000', 'Gulf Trading Co');
        $user = $this->reader();

        $result = (new ReportTool)->run(
            ['report' => 'sales_orders', 'range' => 'last_30_days'],
            $this->context($user),
        );

        // One row per order, each naming a customer as free text with no identifier beside it.
        // Nothing can tokenise a name it cannot tie to a record, so the rows stay here.
        self::assertArrayNotHasKey('rows', $result->data);
        self::assertTrue($result->data['register']['rows_withheld']);
        self::assertSame(1, $result->data['register']['row_count']);
        self::assertContains('customer', array_column($result->data['register']['columns'], 'key'));

        $payload = json_encode($result->payload(), JSON_UNESCAPED_UNICODE);
        self::assertStringNotContainsString('Gulf Trading Co', (string) $payload);
        self::assertSame(Classification::INTERNAL, $result->classification);
        self::assertNotNull($result->note);
    }

    #[Test]
    public function the_export_formats_offered_are_the_ones_this_reader_may_ask_for(): void
    {
        $this->someSales($this->alpha, '1200.000');

        $viewer = $this->reader([Permissions::REPORTS_VIEW, Permissions::SALES_VIEW, Permissions::SALES_VIEW_CUSTOMERS]);
        $offer = (new ReportTool)->run(['report' => 'sales_by_customer'], $this->context($viewer))->data['report'];

        // A button that answers 403 is worse than no button.
        self::assertFalse($offer['can_export']);
        self::assertSame([], $offer['formats']);
        // Saving the question is not exporting the answer, and sits under reports.view itself.
        self::assertTrue($offer['can_save']);

        $exporter = $this->reader([Permissions::REPORTS_VIEW, Permissions::REPORTS_EXPORT, Permissions::SALES_VIEW, Permissions::SALES_VIEW_CUSTOMERS]);
        $offered = (new ReportTool)->run(['report' => 'sales_by_customer'], $this->context($exporter))->data['report'];

        self::assertTrue($offered['can_export']);
        self::assertSame(['csv', 'xlsx', 'pdf'], $offered['formats']);
        self::assertSame('/reports?report=sales_by_customer', $offered['href']);
    }

    // ─── What the reader is handed ────────────────────────────────────────────────────────

    #[Test]
    public function asking_for_a_report_produces_one_with_its_offers_attached(): void
    {
        $this->someSales($this->alpha, '1200.000', 'Gulf Trading Co');
        $this->profile($this->model());
        $user = $this->reader([
            Permissions::AI_USE, Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW,
            Permissions::SALES_VIEW_CUSTOMERS, Permissions::REPORTS_VIEW, Permissions::REPORTS_EXPORT,
        ]);

        $answer = $this->answerer([
            $this->calls('run_report', ['report' => 'sales_by_customer', 'range' => 'last_30_days']),
            $this->says('Sales by customer for the last 30 days are below.'),
        ])->answer($user, $this->scope($user), 'Give me the sales by customer report');

        self::assertTrue($answer->wasAnswered());

        // The classifier sent it to the Report specialist rather than the generalist.
        self::assertSame('report', $answer->task?->task);
        self::assertSame('report', $answer->task?->agent->key);

        $report = $this->blockOfType($answer, Block::REPORT);
        self::assertNotNull($report);
        self::assertSame('sales_by_customer', $report['key']);
        self::assertSame('/reports?report=sales_by_customer', $report['href']);
        self::assertSame(['csv', 'xlsx', 'pdf'], $report['formats']);
        // The period it actually ran under, so the button opens the report the answer describes.
        self::assertNotSame([], $report['parameters']['range']);

        // And the figures below it are the engine's, not the model's sentences about them.
        self::assertNotNull($this->blockOfType($answer, Block::TABLE) ?? $this->blockOfType($answer, Block::FIGURES));
    }

    /**
     * A report survives whatever the model calls next.
     *
     * `Answerer` kept one slot for the last tool payload and built the report block out of it,
     * so a later result carrying no `report` key erased the offer — the link to open it, the
     * export buttons, the methodology — and the measured table with it. The system prompt
     * steers straight into that: *"Call data_freshness before answering anything about today or
     * the last few days"*, and a report over a recent range invites exactly that call. The
     * owner asked for a report, the Reports Centre really ran it, the prose said so, and there
     * was nothing to open.
     */
    #[Test]
    public function a_report_survives_a_later_tool_call_in_the_same_answer(): void
    {
        $this->someSales($this->alpha, '1200.000', 'Gulf Trading Co');
        $this->profile($this->model());
        $user = $this->reader([
            Permissions::AI_USE, Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW,
            Permissions::SALES_VIEW_CUSTOMERS, Permissions::REPORTS_VIEW, Permissions::REPORTS_EXPORT,
            Permissions::ADMIN_VIEW_SYNC_HEALTH,
        ]);

        $answer = $this->answerer([
            $this->calls('run_report', ['report' => 'sales_by_customer', 'range' => 'last_30_days']),
            $this->calls('data_freshness', []),
            $this->says('Sales by customer for the last 30 days are below, and the figures are current.'),
        ])->answer($user, $this->scope($user), 'Give me the sales by customer report');

        self::assertTrue($answer->wasAnswered());
        self::assertSame(2, $answer->toolCalls, 'both lookups should have been made');

        $report = $this->blockOfType($answer, Block::REPORT);

        self::assertNotNull($report, 'the freshness check erased the report that was really run');
        self::assertSame('sales_by_customer', $report['key']);
        self::assertSame('/reports?report=sales_by_customer', $report['href']);
        self::assertSame(['csv', 'xlsx', 'pdf'], $report['formats']);

        // And the figures under it, which the same slot used to hold and lose.
        self::assertNotNull(
            $this->blockOfType($answer, Block::TABLE) ?? $this->blockOfType($answer, Block::FIGURES),
            'the measured rows went with it',
        );
    }

    /** And in the other order, which is a model that checks freshness first. */
    #[Test]
    public function a_report_asked_for_after_a_freshness_check_is_still_offered(): void
    {
        $this->someSales($this->alpha, '1200.000', 'Gulf Trading Co');
        $this->profile($this->model());
        $user = $this->reader([
            Permissions::AI_USE, Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW,
            Permissions::SALES_VIEW_CUSTOMERS, Permissions::REPORTS_VIEW, Permissions::REPORTS_EXPORT,
            Permissions::ADMIN_VIEW_SYNC_HEALTH,
        ]);

        $answer = $this->answerer([
            $this->calls('data_freshness', []),
            $this->calls('run_report', ['report' => 'sales_by_customer', 'range' => 'last_30_days']),
            $this->says('The figures are current. Sales by customer are below.'),
        ])->answer($user, $this->scope($user), 'Give me the sales by customer report');

        self::assertNotNull($this->blockOfType($answer, Block::REPORT));
    }

    /** Two reports in one answer are offered once each, not twice and not once. */
    #[Test]
    public function two_reports_in_one_answer_are_both_offered(): void
    {
        $this->someSales($this->alpha, '1200.000', 'Gulf Trading Co');
        $this->profile($this->model());
        $user = $this->reader([
            Permissions::AI_USE, Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW,
            Permissions::SALES_VIEW_CUSTOMERS, Permissions::REPORTS_VIEW, Permissions::REPORTS_EXPORT,
        ]);

        $answer = $this->answerer([
            $this->calls('run_report', ['report' => 'sales_by_customer', 'range' => 'last_30_days']),
            $this->calls('run_report', ['report' => 'sales_by_product', 'range' => 'last_30_days']),
            $this->says('Both breakdowns are below.'),
        ])->answer($user, $this->scope($user), 'Run the sales by customer report and the sales by product report');

        $offered = [];

        foreach ($answer->rendered() as $block) {
            if (($block['type'] ?? null) === Block::REPORT) {
                $offered[] = $block['key'];
            }
        }

        self::assertSame(['sales_by_customer', 'sales_by_product'], $offered);
    }

    #[Test]
    public function a_model_that_merely_claims_to_have_made_a_report_produces_no_report_block(): void
    {
        $this->someSales($this->alpha, '1200.000');
        $this->profile($this->model());
        $user = $this->reader([
            Permissions::AI_USE, Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW, Permissions::REPORTS_VIEW,
        ]);

        $answer = $this->answerer([
            $this->says('I have generated your report and saved it as report-2026.pdf — download it here: /files/report-2026.pdf'),
        ])->answer($user, $this->scope($user), 'Give me the sales by customer report');

        // Nothing ran, so there is nothing to open. The sentence stays — the reader can see
        // what they were told — but the block vocabulary carries no link the model composed,
        // and no file exists anywhere.
        self::assertNull($this->blockOfType($answer, Block::REPORT));
        self::assertSame([], $answer->sources);
    }

    // ─── Scaffolding ──────────────────────────────────────────────────────────────────────

    /** @return array<string, mixed>|null */
    private function blockOfType(Answer $answer, string $type): ?array
    {
        foreach ($answer->rendered() as $block) {
            if (($block['type'] ?? null) === $type) {
                return $block;
            }
        }

        return null;
    }

    /** @return list<string> */
    private function list(User $user): array
    {
        $result = (new ReportCatalogueTool)->run([], $this->context($user));

        return array_column($result->data['reports'], 'id');
    }

    private function context(User $user): ToolContext
    {
        return new ToolContext($user, $this->scope($user), 'en');
    }

    /** @param list<string> $permissions */
    private function reader(array $permissions = [
        Permissions::AI_USE,
        Permissions::DASHBOARD_VIEW,
        Permissions::SALES_VIEW,
        // `sales_by_customer` groups by customer, which `DimensionPermissions` gates on the
        // customer book itself.
        Permissions::SALES_VIEW_CUSTOMERS,
        Permissions::REPORTS_VIEW,
    ]): User
    {
        return $this->userWith($permissions, [$this->alpha->id]);
    }

    private function scope(User $user): CompanyContext
    {
        return app(CompanyContext::class)->resolve($user);
    }

    /** @param list<array<string, mixed>> $replies */
    private function answerer(array $replies): Answerer
    {
        $http = new Factory;
        $http->fake([
            '127.0.0.1:4000/*' => $http->sequence(
                array_map(static fn (array $body) => $http->response($body, 200), $replies),
            ),
        ]);

        return new Answerer(
            new Router,
            app(BudgetKeeper::class),
            new AiChat($http),
            app(ToolRegistry::class),
            new TaskClassifier,
        );
    }

    /** @return array<string, mixed> */
    private function says(string $content): array
    {
        return [
            'id' => 'chatcmpl-'.substr(md5($content), 0, 8),
            'object' => 'chat.completion',
            'model' => 'test-model',
            'choices' => [[
                'index' => 0,
                'message' => ['role' => 'assistant', 'content' => $content],
                'finish_reason' => 'stop',
            ]],
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function calls(string $name, array $arguments): array
    {
        return [
            'id' => 'chatcmpl-tool',
            'object' => 'chat.completion',
            'model' => 'test-model',
            'choices' => [[
                'index' => 0,
                'message' => [
                    'role' => 'assistant',
                    'content' => null,
                    'tool_calls' => [[
                        'id' => 'call_1',
                        'type' => 'function',
                        'function' => ['name' => $name, 'arguments' => json_encode($arguments)],
                    ]],
                ],
                'finish_reason' => 'tool_calls',
            ]],
        ];
    }

    private function model(): AiModel
    {
        $provider = AiProvider::query()->create([
            'key' => 'p1',
            'name' => 'Provider',
            'name_ar' => 'مزوّد',
            'kind' => 'openai',
            'is_local' => false,
            'max_classification' => Classification::CONFIDENTIAL,
            'approved_at' => now(),
            'is_enabled' => true,
        ]);

        return AiModel::query()->create([
            'ai_provider_id' => $provider->id,
            'gateway_name' => 'test-model',
            'name' => 'Test model',
            'name_ar' => 'نموذج',
            'supports_tools' => true,
            'supports_json' => true,
            'generation_ok' => true,
            'generation_at' => now(),
            'probe_ok' => true,
            'probe_at' => now(),
            'cost_input_per_million' => 3,
            'cost_output_per_million' => 15,
            'is_enabled' => true,
        ]);
    }

    private function profile(AiModel $model): AiRoutingProfile
    {
        $profile = AiRoutingProfile::query()->create([
            'key' => 'chat',
            'name' => 'Chat',
            'name_ar' => 'محادثة',
            'purpose' => 'chat',
            'max_classification' => Classification::CONFIDENTIAL,
            'is_enabled' => true,
        ]);

        AiRoutingStep::query()->create([
            'ai_routing_profile_id' => $profile->id,
            'ai_model_id' => $model->id,
            'position' => 1,
        ]);

        return $profile;
    }

    /** One order in one company, so a report has something to measure. */
    private function someSales(Company $company, string $total = '1200.000', string $customer = 'Gulf Trading Co'): void
    {
        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 7001,
            'company_id' => $company->id,
            'name' => 'SO/7001',
            'partner_odoo_id' => 501,
            'commercial_partner_odoo_id' => 501,
            'partner_name' => $customer,
            'date_order' => now()->subDays(3)->format('Y-m-d').' 09:00:00',
            'state' => 'sale',
            'invoice_status' => 'invoiced',
            'delivery_status' => 'full',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => $total,
            'amount_tax' => '0',
            'amount_total' => $total,
            'salesperson_odoo_id' => 7,
            'salesperson_name' => 'Noura',
            'synced_at' => now(),
        ]);

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 80001,
            'sales_order_id' => $order->id,
            'order_odoo_id' => $order->odoo_id,
            'company_id' => $company->id,
            'product_id' => $this->product->id,
            'product_odoo_id' => $this->product->odoo_id,
            'name' => $this->product->name,
            'product_uom_qty' => '4',
            'qty_delivered' => '4',
            'qty_invoiced' => '4',
            'price_unit' => $total,
            'discount' => '0',
            'price_subtotal' => $total,
            'price_tax' => '0',
            'price_total' => $total,
            'purchase_price' => '200.000',
            'currency_code' => 'KWD',
            'sequence' => 10,
            'order_date' => $order->date_order,
            'synced_at' => now(),
        ]);

        foreach (['sale.order', 'sale.order.line'] as $step) {
            SyncCheckpoint::query()->updateOrCreate(
                [
                    'odoo_connection_id' => $this->connectionId,
                    'company_id' => $company->id,
                    'step_key' => $step,
                ],
                ['model' => $step, 'last_success_at' => now()->subMinutes(10)],
            );
        }
    }
}
