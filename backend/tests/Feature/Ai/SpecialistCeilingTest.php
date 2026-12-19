<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Agents\AgentRegistry;
use App\Domain\Ai\Agents\TaskClassifier;
use App\Domain\Ai\Answer\Answerer;
use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Ai\Gateway\AiChat;
use App\Domain\Ai\Gateway\AiFailure;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Routing\Router;
use App\Domain\Ai\Tools\Definitions\AnalyticsQueryTool;
use App\Domain\Ai\Tools\Definitions\MetricCatalogueTool;
use App\Domain\Ai\Tools\Definitions\SyncStatusTool;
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
 * A route is never approved for less than the tools it keeps can hand back.
 *
 * A runtime specialist declares a `sensitivityCeiling` and a subset of tools, and until Phase D
 * nothing compared the two. `ToolRegistry::restrictedTo()` is `array_intersect_key`; the
 * declaration was read by `AgentProfile::ceilingWith()` and used to *lower* the classification
 * the router gates on. So Statistics — which declares `internal` because a distribution needs
 * nobody's name — kept `query_metrics`, which declares `confidential` because it can return a
 * customer list, and the request went out classified `internal`.
 *
 * `Answerer` now floors the classification at `ToolRegistry::ceiling()` over the retained tools,
 * filtered by this reader's permissions. The declaration still narrows; it can no longer
 * under-state.
 *
 * The model is a scripted fake and the provider is a `fake()`d HTTP client. Nothing leaves this
 * machine.
 */
final class SpecialistCeilingTest extends TestCase
{
    use RefreshDatabase;

    private Company $alpha;

    private int $connectionId;

    private Product $product;

    private ?Factory $http = null;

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

    private function answerer(array $replies): Answerer
    {
        $http = new Factory;
        $http->fake([
            '127.0.0.1:4000/*' => $http->sequence(
                array_map(static fn (array $body) => $http->response($body, 200), $replies),
            ),
        ]);
        $this->http = $http;

        return new Answerer(
            new Router,
            app(BudgetKeeper::class),
            new AiChat($http),
            new ToolRegistry([
                new MetricCatalogueTool,
                app(AnalyticsQueryTool::class),
                new SyncStatusTool,
            ]),
            new TaskClassifier,
        );
    }

    private function sent(): string
    {
        $out = '';

        foreach ($this->http?->recorded() ?? [] as [$request, $response]) {
            $out .= $request->body();
        }

        return $out;
    }

    private function says(string $content): array
    {
        return ['choices' => [['message' => ['role' => 'assistant', 'content' => $content]]]];
    }

    private function calls(string $name, array $arguments): array
    {
        return ['choices' => [['message' => [
            'role' => 'assistant',
            'content' => null,
            'tool_calls' => [[
                'id' => 'call_1',
                'type' => 'function',
                'function' => ['name' => $name, 'arguments' => json_encode($arguments)],
            ]],
        ]]]];
    }

    private function model(): AiModel
    {
        $provider = AiProvider::query()->create([
            'key' => 'p1',
            'name' => 'Provider 1',
            'name_ar' => 'مزوّد',
            'kind' => 'openai',
            'is_local' => false,
            'max_classification' => Classification::INTERNAL,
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

    private function profile(AiModel $model): void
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
    }

    private function someSales(): void
    {
        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 7001,
            'company_id' => $this->alpha->id,
            'name' => 'SO/7001',
            'partner_odoo_id' => 501,
            'commercial_partner_odoo_id' => 501,
            'partner_name' => 'Gulf Trading Co',
            'date_order' => now()->subDays(3)->format('Y-m-d').' 09:00:00',
            'state' => 'sale',
            'invoice_status' => 'invoiced',
            'delivery_status' => 'full',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '1200.000',
            'amount_tax' => '0',
            'amount_total' => '1200.000',
            'salesperson_odoo_id' => 7,
            'salesperson_name' => 'Noura Al-Hamad',
            'synced_at' => now(),
        ]);

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 80001,
            'sales_order_id' => $order->id,
            'order_odoo_id' => $order->odoo_id,
            'company_id' => $this->alpha->id,
            'product_id' => $this->product->id,
            'product_odoo_id' => $this->product->odoo_id,
            'name' => $this->product->name,
            'product_uom_qty' => '4',
            'qty_delivered' => '4',
            'qty_invoiced' => '4',
            'price_unit' => '1200.000',
            'discount' => '0',
            'price_subtotal' => '1200.000',
            'price_tax' => '0',
            'price_total' => '1200.000',
            'purchase_price' => '200.000',
            'currency_code' => 'KWD',
            'sequence' => 10,
            'order_date' => $order->date_order,
            'synced_at' => now(),
        ]);

        SyncCheckpoint::query()->updateOrCreate(
            [
                'odoo_connection_id' => $this->connectionId,
                'company_id' => $this->alpha->id,
                'step_key' => 'sale.order',
            ],
            ['model' => 'sale.order', 'last_success_at' => now()->subMinutes(10)],
        );
    }

    private function reader(): User
    {
        return $this->userWith([
            Permissions::AI_USE,
            Permissions::DASHBOARD_VIEW,
            Permissions::SALES_VIEW,
            Permissions::SALES_VIEW_CUSTOMERS,
        ], [$this->alpha->id]);
    }

    private function scope(User $user): CompanyContext
    {
        return app(CompanyContext::class)->resolve($user);
    }

    /** @param list<string> $dimensions */
    private function probe(array $dimensions, string $question = 'Break revenue down for me.', bool $approvedMode = false): array
    {
        if ($approvedMode) {
            AiSettings::put(AiSettings::PRIVACY_MODE, AiSettings::PRIVACY_APPROVED);
        }

        $this->someSales();
        $this->profile($this->model());
        $user = $this->reader();

        $answer = $this->answerer([
            $this->calls('query_metrics', ['metrics' => ['revenue'], 'dimensions' => $dimensions]),
            $this->says('Revenue was 1,200.000 KWD.'),
        ])->answer($user, $this->scope($user), $question);

        $wire = $this->sent();

        return ['wire' => $wire, 'answer' => $answer];
    }

    /**
     * Approved mode, a hosted provider the owner approved for internal data, and a question
     * the classifier sends to Statistics — which declares an `internal` ceiling while keeping
     * `query_metrics`, which declares `confidential`.
     *
     * The request used to be routed at the declaration, so the provider was handed the
     * customer's trading name under an `internal` label with no minimiser in play: approved
     * mode means nothing is tokenised. The owner's decision to approve a cheap model for
     * anonymised aggregates had silently become approval for the customer list.
     *
     * Nothing may be sent here. Approved mode minimises nothing, so there is no reduced request
     * to fall back to and the only honest outcome is the refusal the policy is written to give.
     */
    #[Test]
    public function an_internal_only_provider_never_receives_a_name_from_a_narrow_specialist(): void
    {
        $out = $this->probe(['customer'], 'Show me the distribution of revenue.', approvedMode: true);

        $this->assertStringNotContainsString(
            'Gulf Trading Co',
            $out['wire'],
            'a confidential name reached a provider approved only for internal data',
        );
        $this->assertSame(AiFailure::NO_APPROVED_MODEL, $out['answer']->failure);
        $this->assertCount(0, $this->http?->recorded() ?? [], 'nothing should have left');
    }

    /** The control: the generalist declares confidential and was always refused here. */
    #[Test]
    public function the_generalist_control_is_refused_by_the_same_provider(): void
    {
        $out = $this->probe(['customer'], 'Who is my largest customer?', approvedMode: true);

        $this->assertStringNotContainsString('Gulf Trading Co', $out['wire']);
    }

    /**
     * And under protected mode the narrow specialist still answers — with the name withheld.
     *
     * The other side of the fix, and the reason it is a floor rather than a refusal. Protected
     * mode caps a hosted provider at `internal` and minimises, so the confidential request is
     * re-asked one level down and answered with a reference where the name was. A fix that
     * merely refused Statistics would pass the test above and break this one.
     */
    #[Test]
    public function protected_mode_answers_the_narrow_specialist_with_the_name_withheld(): void
    {
        $out = $this->probe(['customer'], 'Show me the distribution of revenue.');

        $this->assertSame(
            AgentRegistry::STATISTICS,
            $out['answer']->task?->agent->key,
            'this question no longer reaches the specialist whose ceiling this test is about',
        );
        $this->assertNull($out['answer']->failure, 'protected mode should answer rather than refuse');
        $this->assertTrue($out['answer']->minimised);
        $this->assertStringNotContainsString('Gulf Trading Co', $out['wire'], 'protected mode leaked too');
        $this->assertStringContainsString('[[C1]]', $out['wire'], 'nothing stood in for the withheld name');
    }
}
