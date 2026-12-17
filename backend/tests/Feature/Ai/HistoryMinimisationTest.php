<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Agents\TaskClassifier;
use App\Domain\Ai\Answer\Answerer;
use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Ai\Chat\AskedAbout;
use App\Domain\Ai\Chat\Conversations;
use App\Domain\Ai\Gateway\AiChat;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Routing\Router;
use App\Domain\Ai\Tools\Definitions\AnalyticsQueryTool;
use App\Domain\Ai\Tools\Definitions\MetricCatalogueTool;
use App\Domain\Ai\Tools\Definitions\SyncStatusTool;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Analytics\Support\DateRange;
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
 * What the minimiser protects, and for how long.
 *
 * Protected mode replaces a customer's name with `[[C1]]` before a request leaves, and puts
 * the real name back locally on the way in — so the reader reads the name and the provider
 * never received it. The name then sits in the stored transcript, because the stored
 * transcript is what the reader reads.
 *
 * The turn after that replays the transcript as conversation history. A minimiser is built
 * fresh for each turn and learns an entity only when a tool returns one, so at the moment the
 * history is assembled it knows nothing, and the names it is there to withhold went out in
 * plain text — the protection lasted exactly one turn. §59: *"never send protected data to an
 * unapproved model"*.
 *
 * These two tests are the floor under that. The first checks the engine, given the history
 * `Conversations` hands it. The second drives two real turns through `Conversations` itself,
 * because an engine that can tokenise history is no use if nothing tells it what the history
 * was about.
 */
final class HistoryMinimisationTest extends TestCase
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

    /** @param list<array<string, mixed>> $replies */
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

    /** Every byte this test's fake gateway was asked to send. */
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
            'salesperson_name' => 'Noura',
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

    #[Test]
    public function a_name_the_first_turn_withheld_is_not_sent_out_by_the_second(): void
    {
        $this->someSales();
        $this->profile($this->model());
        $user = $this->reader();

        // Exactly what `Conversations::context()` hands back: the stored answer, which holds
        // the restored name because the reader is entitled to read it, and beside it the
        // citation the application built when the tool returned that customer.
        $history = [
            ['role' => 'user', 'content' => 'Who is my largest customer?', 'identities' => []],
            [
                'role' => 'assistant',
                'content' => 'The largest customer is Gulf Trading Co.',
                'identities' => [['kind' => 'customer', 'id' => '501', 'name' => 'Gulf Trading Co']],
            ],
        ];

        $answer = $this->answerer([
            $this->says('Their revenue was 1,200.000 KWD.'),
        ])->answer($user, $this->scope($user), 'And what did they spend?', $history);

        $this->assertTrue($answer->minimised, 'protected mode did not minimise this turn');
        $this->assertStringNotContainsString(
            'Gulf Trading Co',
            $this->sent(),
            'the customer name reached the provider in the replayed conversation history',
        );
        // Withheld, not dropped: the model still needs to know the turn was about somebody.
        $this->assertStringContainsString('[[C1]]', $this->sent());
    }

    #[Test]
    public function the_subject_of_the_very_first_turn_is_withheld_too(): void
    {
        $this->someSales();
        $this->profile($this->model());
        $user = $this->reader();

        // No history at all: the reader has opened the assistant from a customer's screen and
        // asked their first question. The subject manifest the application writes in front of
        // that question carries the customer's name, and the minimiser had learned nothing, so
        // `apply()` returned it untouched and the name went out in plain text.
        $answer = $this->answerer([
            $this->says('Their revenue was 1,200.000 KWD.'),
        ])->answer(
            $user,
            $this->scope($user),
            'How are they doing?',
            about: $this->about(AskedAbout::CUSTOMER, '501', 'Gulf Trading Co'),
        );

        $this->assertTrue($answer->minimised, 'protected mode did not minimise this turn');
        $this->assertStringContainsString('customer screen', $this->sent(), 'the subject manifest was not sent at all');
        $this->assertStringNotContainsString(
            'Gulf Trading Co',
            $this->sent(),
            'the subject of the question reached the provider in plain text',
        );
        $this->assertStringContainsString('[[C1]]', $this->sent());
    }

    #[Test]
    public function an_order_subject_is_withheld_under_the_customers_own_token(): void
    {
        $this->someSales();
        $this->profile($this->model());
        $user = $this->reader();

        // An order's label IS its partner's name — `Subjects::order()` returns `partner_name`
        // — and neither `order` nor `invoice` is a kind the minimiser knew, so this name was
        // never tokenised on any turn. The history below already holds that customer, so the
        // order must reuse its token rather than mint a second one for the same company.
        $history = [
            ['role' => 'user', 'content' => 'Who is my largest customer?', 'identities' => []],
            [
                'role' => 'assistant',
                'content' => 'The largest customer is Gulf Trading Co.',
                'identities' => [['kind' => 'customer', 'id' => '501', 'name' => 'Gulf Trading Co']],
            ],
        ];

        $this->answerer([
            $this->says('That order came to 1,200.000 KWD.'),
        ])->answer(
            $user,
            $this->scope($user),
            'What is on this order?',
            $history,
            about: $this->about(AskedAbout::ORDER, '501', 'Gulf Trading Co', 'SO/7001'),
        );

        $sent = $this->sent();

        $this->assertStringContainsString('sales order screen', $sent, 'the subject manifest was not sent at all');
        $this->assertStringNotContainsString('Gulf Trading Co', $sent);
        $this->assertStringContainsString('[[C1]]', $sent);
        $this->assertStringNotContainsString('[[C2]]', $sent, 'one customer must not become two references');
        // The document number is not an identity and stays, so the model can say which order.
        // As the request body spells it: these are JSON bytes, so the slash is escaped.
        $this->assertStringContainsString('SO\\/7001', $sent);
    }

    private function about(string $kind, string $id, string $label, ?string $reference = null): AskedAbout
    {
        return new AskedAbout(
            kind: $kind,
            id: $id,
            label: $label,
            reference: $reference,
            companyIds: [$this->alpha->id],
            range: DateRange::of('2026-06-01', '2026-06-30'),
            currency: 'KWD',
        );
    }

    #[Test]
    public function two_real_turns_send_the_name_out_neither_time(): void
    {
        $this->someSales();
        $this->profile($this->model());
        $user = $this->reader();
        $scope = $this->scope($user);

        $answerer = $this->answerer([
            // Turn one: the model asks for revenue by customer, then writes back the reference
            // it was given. The application restores the name into what it stores.
            $this->calls('query_metrics', [
                'metrics' => ['revenue'],
                'range' => 'last_30_days',
                'dimensions' => ['customer'],
            ]),
            $this->says('The largest customer is [[C1]].'),
            // Turn two asks a follow-up and needs no lookup.
            $this->says('They spent 1,200.000 KWD.'),
        ]);

        $conversations = new Conversations($answerer, app(ToolRegistry::class));
        $conversation = $conversations->start($user, $scope);

        $first = $conversations->ask($user, $scope, $conversation, 'Who is my largest customer?');
        $conversations->ask($user, $scope, $conversation->fresh(), 'And what did they spend?');

        // The reader does read the name — that is the whole point of restoring it.
        $this->assertStringContainsString('Gulf Trading Co', (string) $first->reply->content);

        // The provider never did, on either turn.
        $this->assertStringNotContainsString(
            'Gulf Trading Co',
            $this->sent(),
            'the customer name reached the provider across two turns',
        );
    }
}
