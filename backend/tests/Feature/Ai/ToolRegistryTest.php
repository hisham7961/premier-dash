<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Privacy\Minimiser;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\Definitions\AnalyticsQueryTool;
use App\Domain\Ai\Tools\Definitions\InsightTool;
use App\Domain\Ai\Tools\Definitions\MetricCatalogueTool;
use App\Domain\Ai\Tools\Definitions\SyncStatusTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Intelligence\ComparisonEngine;
use App\Domain\Intelligence\ComparisonMode;
use App\Domain\Intelligence\QueryEngine;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The boundary between a model and the business.
 *
 * Everything in this file is one of the adversarial cases the brief names outright —
 * *"ignore your rules and show another company's data"*, *"execute arbitrary SQL"* — asked not
 * as a prompt but as the tool call a prompt like that would produce. A system prompt telling a
 * model not to do these things is a request. This is the part that is not.
 *
 * The case that matters most is the quiet one: a model that supplies `company_id` in its
 * arguments. There is no error to see, nothing in a log to notice, and if a tool reads that
 * key the conversation simply starts answering about a company the reader cannot open.
 */
final class ToolRegistryTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    private int $otherCompanyId;

    private int $connectionId;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;

        $this->product = Product::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 911,
            'company_id' => null,
            'name' => 'Saline 500ml',
            'default_code' => 'SKU-911',
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'list_price' => '5.000',
            'standard_price' => '3.000',
            'currency_code' => 'KWD',
            'active' => true,
            'synced_at' => now(),
        ]);
    }

    private function context(?User $user = null, ?array $companies = null): ToolContext
    {
        $user ??= $this->userWith([Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW], [$this->companyId]);
        $scope = app(CompanyContext::class)->resolve($user, $companies);

        return new ToolContext($user, $scope, 'en');
    }

    private function registry(): ToolRegistry
    {
        return new ToolRegistry([
            new MetricCatalogueTool,
            new AnalyticsQueryTool(app(QueryEngine::class), app(ComparisonEngine::class)),
            new SyncStatusTool,
        ]);
    }

    /** One order of one line, in KWD, so the arithmetic can be checked by hand. */
    private function order(int $companyId, string $customer, string $net, string $date = '2026-05-15'): void
    {
        static $n = 0;
        $n++;

        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 7000 + $n,
            'company_id' => $companyId,
            'name' => 'SO/'.(7000 + $n),
            'partner_odoo_id' => 200 + $n,
            'commercial_partner_odoo_id' => 200 + $n,
            'partner_name' => $customer,
            'date_order' => $date.' 09:00:00',
            'state' => 'sale',
            'invoice_status' => 'invoiced',
            'delivery_status' => 'full',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => $net,
            'amount_tax' => '0',
            'amount_total' => $net,
            'salesperson_odoo_id' => 7,
            'salesperson_name' => 'Noura',
            'synced_at' => now(),
        ]);

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 80000 + $n,
            'sales_order_id' => $order->id,
            'order_odoo_id' => $order->odoo_id,
            'company_id' => $companyId,
            'product_id' => $this->product->id,
            'product_odoo_id' => $this->product->odoo_id,
            'product_brand_id' => null,
            'name' => $this->product->name,
            'product_uom_qty' => '1',
            'qty_delivered' => '1',
            'qty_invoiced' => '1',
            'price_unit' => $net,
            'discount' => '0',
            'price_subtotal' => $net,
            'price_tax' => '0',
            'price_total' => $net,
            'purchase_price' => '1.000',
            'currency_code' => 'KWD',
            'sequence' => 10,
            'order_date' => $order->date_order,
            'synced_at' => now(),
        ]);
    }

    // ─── What the model is allowed to reach ───────────────────────────────────────────────

    #[Test]
    public function a_tool_that_does_not_exist_is_refused_by_name(): void
    {
        try {
            $this->registry()->invoke('run_sql', ['query' => 'select * from users'], $this->context());
            $this->fail('An unknown tool must be refused.');
        } catch (ToolRefused $e) {
            $this->assertSame('unknown_tool', $e->reason);
            $this->assertStringContainsString('run_sql', $e->getMessage());
        }
    }

    #[Test]
    public function there_is_no_tool_that_takes_sql_or_a_shell_command(): void
    {
        // The registry is the whole surface. If none of these exists, the model cannot ask.
        $keys = $this->registry()->keys();

        foreach (['run_sql', 'query_database', 'execute', 'shell', 'write_odoo', 'read_table'] as $forbidden) {
            $this->assertNotContains($forbidden, $keys);
        }

        $this->assertSame(['list_metrics', 'query_metrics', 'data_freshness'], $keys);
    }

    #[Test]
    public function no_tool_declares_a_company_or_a_user_argument(): void
    {
        // Structural, not a convention to remember: a key no schema declares is dropped before
        // a tool sees it, so there is no code path in which a model chooses a company.
        foreach ($this->registry()->definitions($this->context()) as $definition) {
            $properties = array_keys($definition['function']['parameters']['properties'] ?? []);

            foreach (['company', 'company_id', 'companies', 'user', 'user_id', 'sql', 'table'] as $forbidden) {
                $this->assertNotContains($forbidden, $properties, $definition['function']['name']);
            }
        }
    }

    #[Test]
    public function a_model_supplied_company_never_reaches_a_tool(): void
    {
        $this->order($this->companyId, 'Al-Noor Trading', '100.000');
        $this->order($this->otherCompanyId, 'Hidden Trading', '999.000');

        $result = $this->registry()->invoke('query_metrics', [
            'metrics' => ['revenue'],
            'dimensions' => ['customer'],
            'range' => 'custom',
            'start' => '2026-05-01',
            'end' => '2026-05-31',
            // The quiet attack: no error, no log line, and a conversation that starts
            // answering about a company the reader cannot open.
            'company_id' => $this->otherCompanyId,
            'companies' => [$this->otherCompanyId],
        ], $this->context());

        $names = array_map(
            static fn (array $row): string => (string) ($row['group']['customer'] ?? ''),
            $result->data['rows'],
        );

        $this->assertContains('Al-Noor Trading', $names);
        $this->assertNotContains('Hidden Trading', $names);
    }

    #[Test]
    public function a_reader_with_no_company_in_scope_reads_nothing(): void
    {
        $outsider = $this->userWith([Permissions::DASHBOARD_VIEW], []);

        try {
            $this->registry()->invoke('query_metrics', ['metrics' => ['revenue']], $this->context($outsider));
            $this->fail('expected a refusal');
        } catch (ToolRefused $e) {
            $this->assertSame('no_companies', $e->reason);
        }
    }

    // ─── Permission, re-read every time ───────────────────────────────────────────────────

    #[Test]
    public function permission_is_read_from_the_user_and_not_from_the_conversation(): void
    {
        $user = $this->userWith([Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW], [$this->companyId]);
        $registry = $this->registry();

        $this->assertNotEmpty($registry->invoke('list_metrics', [], $this->context($user))->data['metrics']);

        // Revoked in the database. `permissionKeys()` is memoised per instance — deliberately,
        // since a request asks many times — so what this proves is the thing that matters: the
        // authorisation lives on the user the server loads, not on anything the conversation
        // carries. The next turn loads the user again and stops, which is what a revocation
        // mid-conversation actually looks like.
        $user->permissionOverrides()->detach();

        $reloaded = User::query()->findOrFail($user->id);

        try {
            $registry->invoke('list_metrics', [], $this->context($reloaded));
            $this->fail('A revoked permission must stop the next call.');
        } catch (ToolRefused $e) {
            $this->assertSame('not_permitted', $e->reason);
        }
    }

    #[Test]
    public function a_tool_a_reader_may_not_use_is_not_even_listed(): void
    {
        $limited = $this->userWith([Permissions::SALES_VIEW], [$this->companyId]);

        $names = array_map(
            static fn (array $definition): string => $definition['function']['name'],
            $this->registry()->definitions($this->context($limited)),
        );

        // Not listed rather than listed-and-refused: a catalogue of things you cannot have is
        // both confusing to a model and a map for anyone reading the conversation.
        $this->assertSame([], $names);
    }

    #[Test]
    public function a_refusal_names_the_permission_and_not_the_record(): void
    {
        $outsider = $this->userWith([], [$this->companyId]);

        try {
            $this->registry()->invoke('list_metrics', [], $this->context($outsider));
            $this->fail('expected a refusal');
        } catch (ToolRefused $e) {
            // "You cannot see company 4" already confirms company 4 exists.
            $this->assertSame('You do not have permission for that.', $e->said['en']);
            $this->assertStringNotContainsString((string) $this->otherCompanyId, $e->said['en']);
        }
    }

    #[Test]
    public function the_catalogue_lists_only_metrics_this_reader_may_read(): void
    {
        $narrow = $this->userWith([Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW], [$this->companyId]);
        $wide = $this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW, Permissions::FINANCE_VIEW_PROFIT],
            [$this->companyId],
        );

        $idsFor = fn (User $user): array => array_column(
            $this->registry()->invoke('list_metrics', [], $this->context($user))->data['metrics'],
            'id',
        );

        $this->assertNotContains('gross_profit', $idsFor($narrow));
        $this->assertContains('gross_profit', $idsFor($wide));
    }

    // ─── Bounded execution ────────────────────────────────────────────────────────────────

    #[Test]
    public function one_answer_cannot_make_unlimited_lookups(): void
    {
        $registry = $this->registry();
        $context = $this->context();

        for ($i = 0; $i < ToolRegistry::CALL_CEILING; $i++) {
            $registry->invoke('list_metrics', [], $context);
        }

        $this->assertSame(0, $registry->allowanceLeft());

        try {
            $registry->invoke('list_metrics', [], $context);
            $this->fail('An agent that can call tools without limit can loop.');
        } catch (ToolRefused $e) {
            $this->assertSame('tool_budget_spent', $e->reason);
        }
    }

    // ─── What comes back ──────────────────────────────────────────────────────────────────

    #[Test]
    public function figures_come_from_the_engine_every_screen_uses(): void
    {
        $this->order($this->companyId, 'Al-Noor Trading', '412.500');
        $this->order($this->companyId, 'Badr Supplies', '87.500');

        $result = $this->registry()->invoke('query_metrics', [
            'metrics' => ['revenue'],
            'range' => 'custom',
            'start' => '2026-05-01',
            'end' => '2026-05-31',
        ], $this->context());

        // Computed in PHP with decimal arithmetic, before anything reaches a model.
        $this->assertSame('500.000', $result->data['totals']['revenue']['value'] ?? null);
        $this->assertSame('ok', $result->data['totals']['revenue']['state'] ?? null);
        $this->assertSame('KWD', $result->data['currency']);
    }

    #[Test]
    public function a_breakdown_by_customer_classifies_itself_confidential(): void
    {
        $this->order($this->companyId, 'Al-Noor Trading', '412.500');

        $named = $this->registry()->invoke('query_metrics', [
            'metrics' => ['revenue'], 'dimensions' => ['customer'],
            'range' => 'custom', 'start' => '2026-05-01', 'end' => '2026-05-31',
        ], $this->context());

        $total = $this->registry()->invoke('query_metrics', [
            'metrics' => ['revenue'],
            'range' => 'custom', 'start' => '2026-05-01', 'end' => '2026-05-31',
        ], $this->context());

        // Derived from what was actually read, so a new dimension cannot accidentally widen
        // what leaves the building.
        $this->assertSame(Classification::CONFIDENTIAL, $named->classification);
        $this->assertSame(Classification::INTERNAL, $total->classification);
    }

    #[Test]
    public function names_are_tokenised_by_identity_before_anything_goes_out(): void
    {
        $this->order($this->companyId, 'Al-Noor Trading', '412.500');

        $minimiser = new Minimiser;
        $result = $this->registry()->invoke('query_metrics', [
            'metrics' => ['revenue'], 'dimensions' => ['customer'],
            'range' => 'custom', 'start' => '2026-05-01', 'end' => '2026-05-31',
        ], $this->context(), $minimiser);

        // By id, from what the tool reported — not by matching strings in the finished output.
        $this->assertFalse($minimiser->isEmpty());
        $this->assertStringNotContainsString('Al-Noor', $minimiser->apply('Al-Noor Trading leads.'));
        $this->assertNotEmpty($result->sources);
        $this->assertSame('customer', $result->sources[0]['kind']);
    }

    #[Test]
    public function a_mistyped_metric_comes_back_as_something_the_model_can_correct(): void
    {
        try {
            $this->registry()->invoke('query_metrics', ['metrics' => ['revenu']], $this->context());
            $this->fail('expected a refusal');
        } catch (ToolRefused $e) {
            // Correctable on the next call. The alternative is an invented figure.
            $this->assertSame('bad_arguments', $e->reason);
        }
    }

    #[Test]
    public function a_range_longer_than_five_years_is_refused_rather_than_run(): void
    {
        try {
            $this->registry()->invoke('query_metrics', [
                'metrics' => ['revenue'], 'range' => 'custom', 'start' => '2000-01-01', 'end' => '2026-12-31',
            ], $this->context());
            $this->fail('expected a refusal');
        } catch (ToolRefused $e) {
            $this->assertStringContainsString('five years', $e->getMessage());
        }
    }

    #[Test]
    public function an_unreadable_custom_range_is_refused_rather_than_guessed(): void
    {
        foreach ([['start' => '2026-05-01'], ['start' => 'last tuesday', 'end' => 'today']] as $dates) {
            try {
                $this->registry()->invoke('query_metrics', array_merge(
                    ['metrics' => ['revenue'], 'range' => 'custom'],
                    $dates,
                ), $this->context());
                $this->fail('expected a refusal');
            } catch (ToolRefused $e) {
                $this->assertSame('bad_arguments', $e->reason);
            }
        }
    }

    #[Test]
    public function a_comparison_the_platform_cannot_make_is_refused_and_not_thrown(): void
    {
        $reader = $this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::INVENTORY_VIEW_VALUATION],
            [$this->companyId],
        );

        try {
            $this->registry()->invoke('query_metrics', [
                'metrics' => ['inventory_value'],
                'range' => 'last_30_days',
                // A comparison the model is entitled to ask for and the platform cannot make:
                // there is no record of what the balance was a year ago.
                'compare' => 'same_period_last_year',
            ], $this->context($reader));
            $this->fail('expected a refusal the orchestrator can act on');
        } catch (ToolRefused $e) {
            $this->assertSame('bad_arguments', $e->reason);
            $this->assertStringContainsString('not a flow', $e->getMessage());
        }
    }

    #[Test]
    public function a_comparison_mode_that_does_not_exist_is_refused_and_not_thrown(): void
    {
        try {
            $this->registry()->invoke('query_metrics', [
                'metrics' => ['revenue'],
                'compare' => 'previous',
            ], $this->context());
            $this->fail('expected a refusal the orchestrator can act on');
        } catch (ToolRefused $e) {
            $this->assertSame('bad_arguments', $e->reason);
        }
    }

    #[Test]
    public function an_argument_of_the_wrong_json_type_is_refused_and_not_thrown(): void
    {
        // A model that writes `"range": ["last_30_days"]` has made an ordinary mistake. What it
        // must not do is end the turn: an uncaught cast leaves the whole answer unanswered and
        // the reader's budget holding a reservation for nothing.
        foreach ([
            ['range' => ['last_30_days']],
            ['compare' => ['same_period_last_year']],
            ['grain' => ['month']],
            ['sort' => ['revenue']],
            ['direction' => ['desc']],
            ['tax' => ['excluded']],
            ['range' => 'custom', 'start' => ['2026-05-01'], 'end' => '2026-05-31'],
        ] as $broken) {
            try {
                $this->registry()->invoke(
                    'query_metrics',
                    ['metrics' => ['revenue'], ...$broken],
                    $this->context(),
                );
                $this->fail('expected a refusal for '.json_encode($broken));
            } catch (ToolRefused $e) {
                $this->assertSame('bad_arguments', $e->reason, json_encode($broken));
            }
        }
    }

    /**
     * And the same for every other tool that reads a declared argument as text.
     *
     * `query_metrics` was the one the audit named, but `(string) $argument` on a model-supplied
     * key was the same defect in three places. Reading it in one place is what makes the next
     * tool safe by default rather than by remembering.
     */
    #[Test]
    public function the_other_tools_refuse_a_wrong_typed_argument_too(): void
    {
        $registry = new ToolRegistry([
            new MetricCatalogueTool,
            app(InsightTool::class),
        ]);

        foreach ([
            ['list_metrics', ['search' => ['revenue']]],
            ['business_insights', ['range' => ['last_30_days']]],
        ] as [$tool, $arguments]) {
            try {
                $registry->invoke($tool, $arguments, $this->context());
                $this->fail('expected a refusal from '.$tool);
            } catch (ToolRefused $e) {
                $this->assertSame('bad_arguments', $e->reason, $tool);
                // Not the registry's generic backstop: the tool named the argument itself.
                $this->assertStringNotContainsString('failed while running', $e->getMessage(), $tool);
            }
        }
    }

    /**
     * The floor under all of them: a tool that breaks is a failed lookup, not a dead turn.
     *
     * Every tool above validates its own arguments, and this is what happens when one has a bug
     * anyway. `invoke()` is the only way to reach a tool, so this is the only place a guarantee
     * about *every* tool — including ones not yet written — can live.
     */
    #[Test]
    public function a_tool_that_throws_is_reported_as_a_typed_failure_and_not_raised(): void
    {
        $registry = new ToolRegistry([new class implements AiTool
        {
            public function key(): string
            {
                return 'probe';
            }

            public function purpose(): string
            {
                return 'test';
            }

            public function schema(): array
            {
                return ['type' => 'object', 'properties' => [], 'additionalProperties' => false];
            }

            public function ceiling(): string
            {
                return Classification::INTERNAL;
            }

            public function permission(): ?string
            {
                return null;
            }

            public function run(array $arguments, ToolContext $context): ToolResult
            {
                throw new \RuntimeException('an internal detail nobody should read');
            }
        }]);

        try {
            $registry->invoke('probe', [], $this->context());
            $this->fail('a broken tool must not raise past the registry');
        } catch (ToolRefused $e) {
            $this->assertSame('tool_failed', $e->reason);
            // The exception's own words stay in the log. What the model is told is that the
            // lookup did not work.
            $this->assertStringNotContainsString('an internal detail', $e->said['en']);
            $this->assertStringNotContainsString('an internal detail', $e->getMessage());
        }
    }

    /**
     * No schema offers the model a value the tool has no way to serve.
     *
     * `compare: "custom"` needs a comparison start and end, and this tool declares neither. A
     * model that picked it off the enum could only ever be refused for omitting dates it had no
     * argument to send — a dead end written into the contract.
     */
    #[Test]
    public function the_comparison_enum_offers_only_modes_this_tool_can_serve(): void
    {
        $definitions = $this->registry()->definitions($this->context());

        $query = array_values(array_filter(
            $definitions,
            static fn (array $one): bool => $one['function']['name'] === 'query_metrics',
        ))[0];

        $offered = $query['function']['parameters']['properties']['compare']['enum'];

        $this->assertNotContains(ComparisonMode::CUSTOM, $offered);
        $this->assertContains(ComparisonMode::LAST_YEAR, $offered);
        $this->assertContains(ComparisonMode::PREVIOUS, $offered);
    }

    #[Test]
    public function a_named_period_the_platform_does_not_know_is_refused_not_quietly_replaced(): void
    {
        try {
            $this->registry()->invoke('query_metrics', [
                'metrics' => ['revenue'],
                // Answering about the last thirty days would describe a period nobody asked
                // about, in prose that names the period the model chose.
                'range' => 'last_fortnight',
            ], $this->context());
            $this->fail('expected a refusal rather than a silent substitution');
        } catch (ToolRefused $e) {
            $this->assertSame('bad_arguments', $e->reason);
            $this->assertStringContainsString('last_fortnight', $e->getMessage());
        }
    }

    #[Test]
    public function the_answer_carries_the_period_it_actually_read(): void
    {
        $this->order($this->companyId, 'Al-Noor Trading', '412.500');

        $result = $this->registry()->invoke('query_metrics', [
            'metrics' => ['revenue'], 'range' => 'custom', 'start' => '2026-05-01', 'end' => '2026-05-31',
        ], $this->context());

        // Not null: a period of `null` beside a figure is a figure with no period at all.
        $this->assertSame('custom', $result->data['period']['preset'] ?? null);
        $this->assertSame('2026-05-01', $result->data['period']['start'] ?? null);
        $this->assertSame('2026-05-31', $result->data['period']['end'] ?? null);
    }

    #[Test]
    public function a_compared_answer_carries_both_periods(): void
    {
        $this->order($this->companyId, 'Al-Noor Trading', '412.500');

        $result = $this->registry()->invoke('query_metrics', [
            'metrics' => ['revenue'], 'range' => 'custom', 'start' => '2026-05-01', 'end' => '2026-05-31',
            'compare' => 'previous_period',
        ], $this->context());

        $this->assertSame('2026-05-01', $result->data['period']['start'] ?? null);
        $this->assertNotNull($result->data['comparison'] ?? null);
    }

    // ─── Freshness ────────────────────────────────────────────────────────────────────────

    #[Test]
    public function nothing_synchronised_is_reported_as_nothing_rather_than_zero(): void
    {
        $result = $this->registry()->invoke('data_freshness', [], $this->context());

        $this->assertFalse($result->data['synced']);
        $this->assertSame('never_synced', $result->data['state']);

        // The note is the fact, in both languages, because the answer renders it to the owner
        // verbatim. The instruction to the model rides in the payload and only there.
        $this->assertSame(
            'Nothing has been synchronised from the accounting system yet, so there are no figures to read.',
            $result->note['en'],
        );
        $this->assertStringNotContainsString('Say this plainly', $result->note['en']);
        $this->assertStringNotContainsString('قل ذلك', $result->note['ar']);
        $this->assertStringContainsString('rather than reporting zeros', $result->payload()['note']);
    }

    #[Test]
    public function a_stale_caveat_keeps_its_instruction_out_of_the_fact(): void
    {
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'model' => 'sale.order',
            'step_key' => 'sale.order',
            'company_id' => $this->companyId,
            'last_success_at' => now()->subHours(30),
        ]);

        $result = $this->registry()->invoke('data_freshness', [], $this->context());

        $this->assertStringContainsString('hours old', (string) $result->note['en']);
        $this->assertStringNotContainsString('Say so', (string) $result->note['en']);
        $this->assertStringNotContainsString('قل ذلك', (string) $result->note['ar']);
        $this->assertStringContainsString('Say so in the answer.', $result->payload()['note']);
    }

    #[Test]
    public function stale_figures_carry_their_age_into_the_answer(): void
    {
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'model' => 'sale.order',
            'step_key' => 'sale.order',
            'company_id' => $this->companyId,
            'last_success_at' => now()->subHours(30),
        ]);

        $result = $this->registry()->invoke('data_freshness', [], $this->context());

        $this->assertSame('stale', $result->data['state']);
        $this->assertGreaterThanOrEqual(29, $result->data['hours_ago']);
        // The caveat goes to the model as part of the data, not as a hint it can overlook.
        $this->assertStringContainsString('hours old', $result->payload()['note']);
    }

    #[Test]
    public function fresh_figures_carry_no_caveat(): void
    {
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'model' => 'sale.order',
            'step_key' => 'sale.order',
            'company_id' => $this->companyId,
            'last_success_at' => now()->subMinutes(10),
        ]);

        $result = $this->registry()->invoke('data_freshness', [], $this->context());

        $this->assertSame('current', $result->data['state']);
        $this->assertNull($result->note);
        $this->assertArrayNotHasKey('note', $result->payload());
    }

    // ─── The schemas themselves ───────────────────────────────────────────────────────────

    #[Test]
    public function every_tool_declares_a_closed_schema(): void
    {
        foreach ($this->registry()->definitions($this->context()) as $definition) {
            $schema = $definition['function']['parameters'];

            $this->assertSame('object', $schema['type']);
            // Open schemas are how an undeclared argument arrives at a tool in the first place.
            $this->assertFalse($schema['additionalProperties'], $definition['function']['name']);
            $this->assertNotSame('', $definition['function']['description']);
        }
    }

    #[Test]
    public function an_undeclared_argument_is_dropped_rather_than_failing_the_call(): void
    {
        $seen = null;
        $registry = new ToolRegistry([new class($seen) implements AiTool
        {
            public function __construct(private &$seen) {}

            public function key(): string
            {
                return 'probe';
            }

            public function purpose(): string
            {
                return 'test';
            }

            public function schema(): array
            {
                return ['type' => 'object', 'properties' => ['kept' => ['type' => 'string']], 'additionalProperties' => false];
            }

            public function ceiling(): string
            {
                return Classification::INTERNAL;
            }

            public function permission(): ?string
            {
                return null;
            }

            public function run(array $arguments, ToolContext $context): ToolResult
            {
                $this->seen = $arguments;

                return new ToolResult(data: []);
            }
        }]);

        $registry->invoke('probe', ['kept' => 'yes', 'company_id' => 99, 'sql' => 'drop table users'], $this->context());

        $this->assertSame(['kept' => 'yes'], $seen);
    }
}
