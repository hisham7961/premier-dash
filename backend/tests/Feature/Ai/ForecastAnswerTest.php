<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Agents\AgentRegistry;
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
use App\Domain\Ai\Tools\Definitions\ForecastTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Intelligence\Forecast\Outlook;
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
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What comes next is computed, not written — §15 and §24's forecast category.
 *
 * *"Do not delegate mathematical forecasting entirely to an LLM."* The assistant therefore has
 * no arithmetic to do and no method to choose: `forecast` runs `Outlook`, which is the same
 * class `/analytics/forecast` calls, so the Outlook screen and a chat answer cannot project the
 * same metric differently. What the tool hands the model is a projection, the method that was
 * chosen by backtest, the measured error of that method, and an honest account of what the fit
 * could not see.
 *
 * Three failures are tested for by name, because each is a way the requirement can be met on
 * paper and broken in use: a projected bucket passed off as a measured one, a projection
 * presented without the method or the error, and a figure for a period the engine refused to
 * project at all.
 *
 * The model is a scripted fake throughout and no request leaves the process.
 */
final class ForecastAnswerTest extends TestCase
{
    use RefreshDatabase;

    private Company $alpha;

    private Company $beta;

    private int $connectionId;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();

        [$connection, $this->alpha, $this->beta] = $this->seedCompanies();
        $this->connectionId = $connection->id;

        $this->product = Product::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 913,
            'company_id' => null,
            'name' => 'Pressure gauge',
            'default_code' => 'SKU-913',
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

    // ─── the projection itself ────────────────────────────────────────────────────────────

    #[Test]
    public function a_projection_is_computed_from_the_measured_history(): void
    {
        // Eleven complete months, each 100.000 more than the last. A straight line is used
        // deliberately: every candidate method can fit it, so what is asserted is that one was
        // chosen by measurement and that the projection continues the measured series, not that
        // this test happens to agree with one particular method's arithmetic.
        $this->risingMonths($this->alpha);

        $payload = $this->forecast($this->reader(), ['metric' => 'revenue', 'grain' => 'month']);

        self::assertSame('revenue', $payload['metric']);
        self::assertSame('month', $payload['grain']);
        self::assertTrue($payload['projection']['available']);
        self::assertContains($payload['projection']['method'], [
            'naive', 'seasonal_naive', 'moving_average', 'linear_trend', 'seasonal_trend',
        ]);

        // The error is a measurement of the chosen method on this history, and the answer is
        // expected to quote it. A projection with no error attached is a number with no claim
        // about how wrong it has been before.
        self::assertArrayHasKey('accuracy', $payload['projection']);

        // Eleven measured buckets, three projected ones. The default horizon is three.
        self::assertSame(11, $payload['observations']);
        self::assertCount(3, $payload['projection']['points']);
    }

    #[Test]
    public function a_projected_bucket_is_marked_estimated_and_a_measured_one_is_not(): void
    {
        $this->risingMonths($this->alpha);

        $payload = $this->forecast($this->reader(), ['metric' => 'revenue', 'grain' => 'month']);

        $states = [];
        $bases = [];

        foreach ($payload['rows'] as $row) {
            $states[] = $row['metrics']['revenue']['state'];
            $bases[] = $row['group']['basis'];
        }

        // Fourteen rows: eleven measured, then three projected. The marking is on the cell as
        // well as in the column, because the clients write "(estimated)" from the cell's state
        // and a model copying a figure out of this table cannot turn a projection into last
        // month's measurement by relabelling the row.
        self::assertSame(array_merge(array_fill(0, 11, 'ok'), array_fill(0, 3, 'estimated')), $states);
        self::assertSame(array_merge(array_fill(0, 11, 'measured'), array_fill(0, 3, 'projected')), $bases);

        self::assertSame(
            ['period', 'basis', 'revenue'],
            array_column($payload['columns'], 'key'),
        );
        self::assertSame(['period', 'dimension', 'metric'], array_column($payload['columns'], 'kind'));
    }

    #[Test]
    public function the_part_elapsed_bucket_is_left_out_of_the_fit_and_said_out_loud(): void
    {
        $this->risingMonths($this->alpha);
        // Today's order lands in a month that has not finished. A fit that read it would read
        // the part-month as a collapse and carry the collapse forward.
        $this->order($this->alpha, 9400, CarbonImmutable::now(), '50.000');

        $payload = $this->forecast($this->reader(), ['metric' => 'revenue', 'grain' => 'month']);

        self::assertSame(1, $payload['buckets_incomplete']);
        self::assertSame(11, $payload['observations']);

        // The unfinished month is not absent from the table — the projection's first bucket
        // is that same month — but it is never there as a *measurement*.
        $thisMonth = $this->monthBack(0)->format('Y-m-d');

        foreach ($payload['rows'] as $row) {
            if (substr((string) $row['period'], 0, 10) === $thisMonth) {
                self::assertSame('projected', $row['group']['basis']);
                self::assertSame('estimated', $row['metrics']['revenue']['state']);
            }
        }
    }

    #[Test]
    public function a_history_too_short_to_project_refuses_rather_than_guessing_a_direction(): void
    {
        // Sixty days at a monthly grain is one whole month plus the part-elapsed one. The
        // stub at the start comes off, the unfinished month at the end comes off, and a single
        // observation is left — below the two the cheapest method needs. In the first days of March
        // sixty days hold two whole months, so the question is asked in the middle of a month.
        $this->travelTo(CarbonImmutable::now()->day(15)->setTime(12, 0));
        $this->order($this->alpha, 9500, $this->monthBack(1)->addDays(3), '400.000');
        $this->checkpoints($this->alpha);

        $payload = $this->forecast(
            $this->reader(),
            ['metric' => 'revenue', 'grain' => 'month', 'range' => 'last_60_days'],
        );

        self::assertSame(1, $payload['observations']);

        self::assertFalse($payload['projection']['available']);
        self::assertIsString($payload['projection']['reason']);
        self::assertNotSame('', $payload['projection']['reason']);

        // Nothing projected, so nothing in the table is an estimate: a refused projection
        // leaves the measured history and no invented continuation of it.
        self::assertSame(['measured'], array_values(array_unique(
            array_map(static fn (array $row): string => $row['group']['basis'], $payload['rows']),
        )));
    }

    #[Test]
    public function the_refusal_reason_travels_as_the_note_the_answer_must_carry(): void
    {
        $this->order($this->alpha, 9501, $this->monthBack(1)->addDays(3), '400.000');
        $this->checkpoints($this->alpha);

        $result = (new ForecastTool(app(Outlook::class)))->run(
            ['metric' => 'revenue', 'grain' => 'month', 'range' => 'last_60_days'],
            $this->context($this->reader()),
        );

        // The engine says what it would have needed. Replacing that with a bare "no projection"
        // would throw away the only sentence a reader can act on.
        self::assertNotNull($result->note);
        self::assertSame($result->payload()['projection']['reason'], $result->note['en']);
        self::assertNotSame($result->note['en'], $result->note['ar']);
    }

    #[Test]
    public function a_count_metric_carries_no_currency_into_its_cells(): void
    {
        $this->risingMonths($this->alpha);

        $money = $this->forecast($this->reader(), ['metric' => 'revenue', 'grain' => 'month']);
        $count = $this->forecast($this->reader(), ['metric' => 'order_count', 'grain' => 'month']);

        self::assertTrue($money['rows'][0]['metrics']['revenue']['is_money']);
        self::assertFalse($count['rows'][0]['metrics']['order_count']['is_money']);
    }

    #[Test]
    public function a_bucket_before_the_imported_history_is_unavailable_rather_than_zero(): void
    {
        // Orders in the last four months only, and a backfill that is still running and has so
        // far reached six months back. The seven months before that were never read, so the
        // question is what the series says about them.
        //
        // *"Never mark unavailable data as zero"*, and a projection makes the cost of breaking
        // that rule concrete: a year nobody has read, fitted as a year the business did not
        // trade, draws the arrival of the data as growth.
        foreach ([4, 3, 2, 1] as $back) {
            $this->order(
                $this->alpha,
                9700 + $back,
                $this->monthBack($back)->addDays(5),
                (string) ((5 - $back) * 100).'.000',
            );
        }

        $this->checkpoints($this->alpha, [
            'backfill_complete' => false,
            'backfill_oldest_date' => $this->monthBack(6)->format('Y-m-d'),
        ]);

        $payload = $this->forecast($this->reader(), ['metric' => 'revenue', 'grain' => 'month']);

        $boundary = $this->monthBack(6)->format('Y-m-d H:i:s');

        // Nothing before the boundary is in the series at all. The engine marks a synthesised
        // bucket that precedes the imported history unavailable rather than zero, and `Outlook`
        // drops an unavailable bucket from the fit instead of reading it as nothing sold.
        foreach ($payload['rows'] as $row) {
            if ($row['group']['basis'] === 'measured') {
                self::assertGreaterThanOrEqual($boundary, (string) $row['period']);
            }
        }

        // And they are counted, so the answer can say the history has holes rather than imply a
        // complete year. The note says the same thing in both languages.
        self::assertGreaterThan(0, $payload['buckets_not_measured']);
        self::assertSame(6, $payload['observations']);
        self::assertNotNull($this->note($this->reader(), ['metric' => 'revenue', 'grain' => 'month']));
    }

    // ─── what the model may not do ────────────────────────────────────────────────────────

    #[Test]
    public function the_model_cannot_choose_the_method(): void
    {
        // Not an oversight. A model that could name a method could pick the one whose line it
        // preferred, and backtesting only means anything when the choice is not a preference.
        $schema = (new ForecastTool(app(Outlook::class)))->schema();

        self::assertArrayNotHasKey('method', $schema['properties']);
        self::assertSame(['metric'], $schema['required']);
        self::assertFalse($schema['additionalProperties']);
        self::assertArrayNotHasKey('company_id', $schema['properties']);
        self::assertArrayNotHasKey('companies', $schema['properties']);
    }

    #[Test]
    public function the_horizon_is_bounded_however_far_ahead_the_model_asks(): void
    {
        $this->risingMonths($this->alpha);

        $payload = $this->forecast($this->reader(), [
            'metric' => 'revenue',
            'grain' => 'month',
            'horizon' => 500,
        ]);

        self::assertCount(12, $payload['projection']['points']);
    }

    #[Test]
    public function an_unknown_metric_is_refused_by_name(): void
    {
        $this->expectException(ToolRefused::class);

        $this->forecast($this->reader(), ['metric' => 'profit_next_year']);
    }

    #[Test]
    public function a_metric_this_reader_may_not_see_is_refused(): void
    {
        $this->risingMonths($this->alpha);

        $this->expectException(ToolRefused::class);

        // `collected_payments` reads the ledger. A dashboard-and-sales reader does not hold
        // `finance.view`, and the metric is refused before a figure is measured — the same
        // refusal `query_metrics` gives, from the same check.
        $this->forecast(
            $this->userWith([Permissions::AI_USE, Permissions::DASHBOARD_VIEW, Permissions::DASHBOARD_VIEW_FORECASTS, Permissions::SALES_VIEW], [$this->alpha->id]),
            ['metric' => 'collected_payments', 'grain' => 'month'],
        );
    }

    #[Test]
    public function an_unknown_period_is_refused_and_the_known_ones_are_named(): void
    {
        try {
            $this->forecast($this->reader(), ['metric' => 'revenue', 'range' => 'last_12_months']);
            self::fail('A period this system does not know should have been refused.');
        } catch (ToolRefused $e) {
            self::assertStringContainsString('last_365_days', $e->getMessage());
        }
    }

    #[Test]
    public function the_default_period_is_one_this_system_knows(): void
    {
        // The guard for the mistake this tool was written with: a default spelled
        // `last_12_months` refuses every call that omits a range, and only a call that omits one
        // finds it.
        $this->risingMonths($this->alpha);

        $payload = $this->forecast($this->reader(), ['metric' => 'revenue']);

        self::assertSame('month', $payload['grain']);
        self::assertTrue($payload['projection']['available']);
    }

    #[Test]
    public function another_companys_history_is_not_in_this_readers_projection(): void
    {
        $this->risingMonths($this->alpha, '100.000');
        $this->risingMonths($this->beta, '900.000', 9600, 'Beta Holdings');

        $alphaOnly = $this->userWith(
            [Permissions::AI_USE, Permissions::DASHBOARD_VIEW, Permissions::DASHBOARD_VIEW_FORECASTS, Permissions::SALES_VIEW],
            [$this->alpha->id],
        );

        $payload = $this->forecast($alphaOnly, ['metric' => 'revenue', 'grain' => 'month']);

        // Alpha's months run 100, 200, 300 … Beta's run nine times larger. A leak would show up
        // as a first bucket that is not alpha's.
        self::assertSame('100.000', $payload['rows'][0]['metrics']['revenue']['value']);
        self::assertStringNotContainsString('Beta Holdings', json_encode($payload, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function the_tool_is_registered_and_the_forecasting_specialist_may_call_it(): void
    {
        self::assertContains('forecast', app(ToolRegistry::class)->keys());

        $profile = AgentRegistry::all()[AgentRegistry::FORECASTING];

        self::assertContains('forecast', $profile->tools);
        self::assertSame(['forecast'], $profile->tasks);
        // One metric over time names no customer and no product, so the ceiling stays internal.
        self::assertSame(Classification::INTERNAL, $profile->sensitivityCeiling);
    }

    // ─── end to end ───────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_question_about_next_quarter_is_answered_with_the_computed_projection(): void
    {
        $this->risingMonths($this->alpha);

        $model = $this->model();
        $this->profile($model);
        $user = $this->reader();
        $this->actingAs($user);

        $answerer = $this->answerer([
            $this->calls('forecast', ['metric' => 'revenue', 'grain' => 'month', 'horizon' => 3]),
            $this->says(
                'The projection is drawn by the application from eleven measured months, '
                .'using the method its own backtest scored best, and the table shows the measured '
                .'months and the projected ones separately.',
            ),
        ]);

        $answer = $answerer->answer($user, $this->scope($user), 'What will revenue be over the next quarter?');

        self::assertTrue($answer->wasAnswered());
        self::assertSame('forecast', $answer->task?->task);
        self::assertSame(AgentRegistry::FORECASTING, $answer->task?->agent->key);

        $table = $this->blockOfType($answer, Block::TABLE);
        self::assertNotNull($table);
        self::assertSame(['period', 'basis', 'revenue'], array_column($table['columns'], 'key'));
        self::assertSame(['Period', 'Basis', 'Revenue (orders)'], array_column($table['columns'], 'label'));

        // Both halves reach the reader, told apart in the table itself.
        $bases = array_column($table['rows'], 'basis');
        self::assertContains('measured', $bases);
        self::assertContains('projected', $bases);
    }

    #[Test]
    public function a_projection_the_model_writes_for_itself_is_not_grounded(): void
    {
        $this->risingMonths($this->alpha);

        $model = $this->model();
        $this->profile($model);
        $user = $this->reader();
        $this->actingAs($user);

        // No tool call at all: the model simply extends the series in prose. This is the
        // §15 failure the whole tool exists to prevent, and what must happen is that the
        // figure is marked as unmeasured rather than published as a forecast.
        $answerer = $this->answerer([
            $this->says('Revenue next month will be 1,200.000 KWD, and 1,300.000 KWD the month after.'),
        ]);

        $answer = $answerer->answer($user, $this->scope($user), 'What will revenue be next month?');

        self::assertNull($this->blockOfType($answer, Block::TABLE));
        self::assertSame([], $answer->sources);
        self::assertNotNull($this->blockOfType($answer, Block::NOTE));
    }

    // ─── fixtures ─────────────────────────────────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function forecast(User $user, array $arguments): array
    {
        return (new ForecastTool(app(Outlook::class)))
            ->run($arguments, $this->context($user))
            ->payload();
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{en: string, ar: string}|null
     */
    private function note(User $user, array $arguments): ?array
    {
        return (new ForecastTool(app(Outlook::class)))->run($arguments, $this->context($user))->note;
    }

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

    private function context(User $user): ToolContext
    {
        return new ToolContext($user, $this->scope($user), 'en');
    }

    /** @param  list<string>  $permissions */
    private function reader(array $permissions = [
        Permissions::AI_USE,
        Permissions::DASHBOARD_VIEW,
        Permissions::DASHBOARD_VIEW_FORECASTS,
        Permissions::SALES_VIEW,
    ]): User
    {
        return $this->userWith($permissions, [$this->alpha->id]);
    }

    private function scope(User $user): CompanyContext
    {
        return app(CompanyContext::class)->resolve($user);
    }

    /** @param  list<array<string, mixed>>  $replies */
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

    /**
     * Eleven complete months, each one step larger than the last.
     *
     * The current month is left empty on purpose: a part-elapsed bucket is the forecast trap
     * that has its own test, and every other test here wants a clean series.
     */
    private function risingMonths(
        Company $company,
        string $step = '100.000',
        int $firstOdooId = 9000,
        string $customer = 'Gulf Trading Co',
    ): void {
        for ($back = 11; $back >= 1; $back--) {
            $this->order(
                $company,
                $firstOdooId + $back,
                $this->monthBack($back)->addDays(5),
                (string) (((12 - $back) * (float) $step)),
                $customer,
            );
        }

        $this->checkpoints($company);
    }

    /** The month that lies so many months back, by the day of the business: for some hours another one than the server's. */
    private function monthBack(int $months): CarbonImmutable
    {
        return CarbonImmutable::parse(BusinessTime::today()->toDateString())->startOfMonth()->subMonthsNoOverflow($months);
    }

    private function order(
        Company $company,
        int $odooId,
        CarbonImmutable $on,
        string $total,
        string $customer = 'Gulf Trading Co',
    ): void {
        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $company->id,
            'name' => 'SO/'.$odooId,
            'partner_odoo_id' => 501,
            'commercial_partner_odoo_id' => 501,
            'partner_name' => $customer,
            'date_order' => $on->format('Y-m-d').' 09:00:00',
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
            'odoo_id' => $odooId * 10,
            'sales_order_id' => $order->id,
            'order_odoo_id' => $order->odoo_id,
            'company_id' => $company->id,
            'product_id' => $this->product->id,
            'product_odoo_id' => $this->product->odoo_id,
            'name' => $this->product->name,
            'product_uom_qty' => '1',
            'qty_delivered' => '1',
            'qty_invoiced' => '1',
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
    }

    /** @param  array<string, mixed>  $backfill */
    private function checkpoints(Company $company, array $backfill = []): void
    {
        // Both spellings: `sale.order` is the step the freshness line reads, `sales_orders` the
        // one `HistoricalCoverage` reads for how far back the mirror reaches. A fixture that
        // writes only the first leaves coverage unbounded and a partial backfill invisible.
        foreach (['sale.order', 'sale.order.line', 'sales_orders', 'sales_order_lines'] as $step) {
            SyncCheckpoint::query()->updateOrCreate(
                [
                    'odoo_connection_id' => $this->connectionId,
                    'company_id' => $company->id,
                    'step_key' => $step,
                ],
                ['model' => $step, 'last_success_at' => now()->subMinutes(10), ...$backfill],
            );
        }
    }
}
