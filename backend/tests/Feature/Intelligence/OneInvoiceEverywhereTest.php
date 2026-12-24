<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Dashboards\WidgetKind;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Reconciliation\InvoiceLineRefresh;
use App\Domain\Sync\MapperRegistry;
use App\Domain\Sync\PostSyncPasses;
use App\Domain\Sync\SyncRunner;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventedShop;
use Tests\Support\TableOdooProvider;
use Tests\TestCase;

/**
 * The same invoices, read out of Odoo once and asked for on every page that counts them.
 *
 * What June holds is worked out by hand at the head of {@see InventedShop}: 44 units sold, 4 of them credited,
 * 6 sent back without a credit note, so 40 units and 218.000 invoiced on balance and 80.000 of cost. January to
 * May hold the same sale each, for the forecast and the advice on ordering, which look at several months.
 */
final class OneInvoiceEverywhereTest extends TestCase
{
    use RefreshDatabase;

    private const JUNE = ['range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30'];

    private OdooConnection $account;

    private Company $shop;

    private User $reader;

    private int $goods;

    private int $board;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-07-15 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        Storage::fake((string) config('premier.exports.disk'));

        [$this->account, $this->shop] = $this->seedCompanies();
        $this->account->forceFill(['provider' => 'json2', 'server_series' => '19.0', 'server_major' => 19])->save();

        foreach (array_diff(MapperRegistry::keys(), ['subscription_plans']) as $step) {
            $job = $this->runner()->run($step, 'initial');
            self::assertSame('succeeded', $job->status, $step.': '.$job->error_summary);
        }

        (new PostSyncPasses($this->account))->runAll();

        $this->reader = $this->userWithEverything([$this->shop->id]);
        $this->actingAs($this->reader);
        $this->goods = (int) DB::table('products')->where('odoo_id', InventedShop::GOODS[0])->value('id');
        $this->board = (int) $this->postJson('/api/v1/dashboards', ['name' => 'Invoiced', 'widgets' => [
            ['id' => 'w1', 'kind' => WidgetKind::KPI, 'metrics' => ['invoiced_qty']], ['id' => 'w2', 'kind' => WidgetKind::KPI, 'metrics' => ['invoiced_revenue']],
        ]])->assertCreated()->json('data.id');
    }

    protected function tearDown(): void
    {
        CurrencyPrecision::flush();
        parent::tearDown();
    }

    #[Test]
    public function every_reader_says_the_same_quantity_of_the_same_invoices(): void
    {
        self::assertSame(array_fill_keys(self::READERS, ['40', 'ok']), $this->invoicedUnits());
    }

    #[Test]
    public function every_reader_says_the_same_amount_and_the_books_agree(): void
    {
        self::assertSame(array_fill_keys(['customer', 'products of the customer', 'explorer', 'dashboard', 'dashboard of the reader', 'assistant'], ['218.000', 'ok']), $this->invoicedMoney());

        // From the journal: every sale of the entry and the down payment, less the credit note, and what the goods cost.
        $lines = array_column($this->ask('reports/profit_and_loss')['data']['rows'], 'amount', 'line');
        self::assertSame(['218.000', '80.000', '138.000'], [$lines['Total income'], $lines['Total cost of sales'], $lines['Gross profit']]);
        self::assertSame(['138.000', 'ok'], self::said($this->ask('dashboard')['data']['headline']['gross_profit']['current']));
    }

    /** Two lines that say the same are two sales. A heading, a note and what the sale cost are none. */
    #[Test]
    public function the_document_shows_the_four_lines_a_customer_was_sent_and_the_books_hold_all_of_them(): void
    {
        $invoice = (int) DB::table('invoices')->where('odoo_id', 801)->value('id');
        $shown = $this->getJson("/api/v1/invoices/{$invoice}")->assertOk()->json('data.items');

        self::assertSame([[10.0, 50.0, 'goods'], [10.0, 50.0, 'goods'], [2.0, 108.0, 'goods'], [1.0, 30.0, 'down_payment']], array_map(
            static fn (array $line): array => [(float) $line['quantity'], (float) $line['subtotal'], $line['counts_as']],
            $shown,
        ));
        // Three sales, the down payment, what is owed for it and six halves of the cost.
        self::assertSame(11, DB::table('accounting_entry_lines')->where('move_odoo_id', 801)->whereNotNull('account_code')->count());
        self::assertSame(0.0, (float) DB::table('accounting_entry_lines')->where('move_odoo_id', 801)->sum('balance'));
    }

    #[Test]
    public function what_was_credited_and_what_was_sent_back_are_two_figures(): void
    {
        $said = $this->tool('query_metrics', ['metrics' => ['returned_qty', 'returned_value', 'returned_goods_qty'], ...self::JUNE])['totals'];
        self::assertSame([['4', 'ok'], ['20.000', 'ok'], ['6', 'ok']], array_map(self::said(...), array_values($said)));

        $report = $this->ask('reports/returns_and_credits')['data']['totals'];
        self::assertSame([['4', 'ok'], ['20.000', 'ok']], [self::said($report['returned_qty']), self::said($report['returned_value'])]);

        $product = $this->product();
        self::assertSame([['4', 'ok'], ['20.000', 'ok']], [self::said($product['returned_qty']), self::said($product['returned_value'])]);
    }

    /** The order asks for what the invoice bills, two dozens as twenty-four, and the down payment is no unit of it. */
    #[Test]
    public function the_readers_of_the_order_count_the_same_goods(): void
    {
        $report = $this->ask('reports/sales_by_product')['data']['rows'];
        self::assertSame([['44', 'ok'], ['208.000', 'ok']], [self::said($report[0]['metrics']['qty_ordered']), self::said($report[0]['metrics']['revenue'])]);
        self::assertMatchesRegularExpression('/Amoxicillin 500mg"?,"?208\.000"?,(KWD,)?44,/', $this->fileOf('exports', ['report' => 'sales_by_product', 'format' => 'csv', 'mode' => 'sync', ...self::JUNE]));

        self::assertSame([['44', 'ok'], ['208.000', 'ok']], [self::said($this->product()['qty_delivered']), self::said($this->product()['revenue'])]);

        // 44 a month over the 31 days of July.
        $advice = $this->ask('analytics/reorder', ['products' => [$this->goods]])['data'][0];
        self::assertSame(['Units', '1.419'], [$advice['unit'], $advice['demand_per_day']]);
        self::assertSame('1.419', $this->tool('reorder_suggestions', ['product_ids' => [$this->goods]])['lines'][0]['demand_per_day']);
    }

    /**
     * One line of June and the two halves of its cost, as a release before this one left them: of no known kind.
     * Those three say ten each, so the sum is twenty too high, and nobody divides it by anything.
     */
    #[Test]
    public function a_line_that_is_still_to_be_read_again_makes_the_quantity_an_estimate_everywhere(): void
    {
        $this->asAnEarlierReleaseLeftIt();

        self::assertSame(array_fill_keys(self::READERS, ['60', 'estimated']), $this->invoicedUnits());
        self::assertSame(array_fill(0, 6, ['218.000', 'ok']), array_values($this->invoicedMoney()), 'the two halves cancel each other out');
        self::assertStringContainsString('3 of the 6 invoice lines', $this->fileOfUnits(), 'the file says why');
        self::assertSame(['4', 'ok'], self::said($this->product()['returned_qty']), 'no line of the credit note is in doubt');
        self::assertSame(['44', 'ok'], self::said($this->product()['qty_delivered']), 'nor is the order');
    }

    #[Test]
    public function once_it_is_read_again_every_reader_is_sure_again_and_nothing_is_gone(): void
    {
        $this->asAnEarlierReleaseLeftIt();
        $held = DB::table('invoice_items')->count();

        self::assertSame(2, $this->runner()->run(InvoiceLineRefresh::STEP, 'reconcile')->records_removed, 'the two halves of the cost');

        self::assertSame(array_fill_keys(self::READERS, ['40', 'ok']), $this->invoicedUnits());
        self::assertSame($held, DB::table('invoice_items')->count());
    }

    // ── Who reads the invoices ───────────────────────────────────────────────────────────

    private const READERS = ['products of the customer', 'explorer', 'file', 'dashboard of the reader', 'forecast', 'assistant', 'assistant, forecast'];

    /** @return array<string, array{0: string, 1: string}> the units invoiced in June, as each of them says it */
    private function invoicedUnits(): array
    {
        $june = static fn (array $rows, string $key): array => array_values(array_filter($rows, static fn (array $row): bool => str_starts_with((string) $row[$key], '2026-06')))[0];
        preg_match('/^"?Amoxicillin 500mg"?,(\d+)(?:,(\w+))?/m', $this->fileOfUnits(), $file);

        $forecast = $this->ask('analytics/forecast', ['metric' => 'invoiced_qty', 'grain' => 'month', 'range' => 'last_365_days', 'start' => null, 'end' => null])['data'];
        $doubtful = array_column($forecast['estimated'] ?? [], 'bucket');
        $month = $june($forecast['history'], 'bucket');

        return array_combine(self::READERS, [
            self::said($this->ofTheCustomer()['data'][0]['quantity']),
            self::said($this->ask('analytics/query', ['metrics' => ['invoiced_qty'], 'dimensions' => ['product'], 'filters' => ['product' => [$this->goods]]])['data']['rows'][0]['metrics']['invoiced_qty']),
            [$file[1] ?? '', ($file[2] ?? 'Measured') === 'Measured' ? 'ok' : 'estimated'],
            self::said($this->widget(0, 'invoiced_qty')),
            [$month['value'], ($month['state'] ?? 'ok') === 'ok' && ! in_array($month['bucket'], $doubtful, true) ? 'ok' : 'estimated'],
            self::said($this->tool('query_metrics', ['metrics' => ['invoiced_qty'], ...self::JUNE])['totals']['invoiced_qty']),
            self::said($june($this->tool('forecast', ['metric' => 'invoiced_qty', 'grain' => 'month'])['rows'], 'period')['metrics']['invoiced_qty']),
        ]);
    }

    /** @return array<string, array{0: string, 1: string}> */
    private function invoicedMoney(): array
    {
        return [
            'customer' => self::said($this->ask('customers/'.$this->customer())['data']['window']['invoiced']),
            'products of the customer' => self::said($this->ofTheCustomer()['meta']['total']),
            'explorer' => self::said($this->ask('analytics/query', ['metrics' => ['invoiced_revenue']])['data']['totals']['invoiced_revenue']),
            'dashboard' => self::said($this->ask('dashboard')['data']['headline']['net_invoiced_sales']['current']),
            'dashboard of the reader' => self::said($this->widget(1, 'invoiced_revenue')),
            'assistant' => self::said($this->tool('query_metrics', ['metrics' => ['invoiced_revenue'], ...self::JUNE])['totals']['invoiced_revenue']),
        ];
    }

    private function customer(): string
    {
        return $this->account->id.':'.InventedShop::CUSTOMER[0];
    }

    /** @return array<string, mixed> */
    private function ofTheCustomer(): array
    {
        return $this->ask('customers/'.$this->customer().'/products', ['basis' => 'period']);
    }

    /** @return array<string, array<string, mixed>> the figures of the product's own page */
    private function product(): array
    {
        return $this->ask('products/'.$this->goods)['data']['performance']['period'];
    }

    /** @return array<string, mixed> */
    private function widget(int $place, string $metric): array
    {
        return $this->ask('dashboards/'.$this->board.'/render')['data']['widgets'][$place]['totals'][$metric];
    }

    private function fileOfUnits(): string
    {
        return $this->fileOf('analytics/query/export', ['metrics' => ['invoiced_qty'], 'dimensions' => ['product'], 'filters' => ['product' => [$this->goods]], 'format' => 'csv', ...self::JUNE]);
    }

    /** @param  array<string, mixed>  $with */
    private function fileOf(string $address, array $with): string
    {
        $made = $this->postJson('/api/v1/'.$address, [...$with, 'from' => self::JUNE['start'], 'to' => self::JUNE['end'], 'companies' => [$this->shop->id]])->assertCreated();

        return $this->get((string) $made->json('data.download_url'))->assertOk()->streamedContent();
    }

    /**
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    private function ask(string $address, array $with = []): array
    {
        $query = array_filter([...self::JUNE, 'companies' => [$this->shop->id], ...$with], static fn (mixed $value): bool => $value !== null);

        return (array) $this->getJson('/api/v1/'.$address.'?'.http_build_query($query))->assertOk()->json();
    }

    /**
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    private function tool(string $name, array $with): array
    {
        $context = new ToolContext($this->reader, app(CompanyContext::class)->resolve($this->reader, [$this->shop->id]), 'en');

        return (array) json_decode((string) json_encode(app(ToolRegistry::class)->invoke($name, $with, $context)->payload()), true);
    }

    /** @return array{0: string, 1: string} */
    private static function said(mixed $figure): array
    {
        if (! is_array($figure)) {
            return [(string) $figure, 'ok'];
        }

        $value = $figure['value'] ?? $figure['amount'] ?? null;

        return [(string) (is_array($value) ? $value['amount'] : $value), (string) ($figure['state'] ?? 'ok')];
    }

    private function runner(): SyncRunner
    {
        return new SyncRunner($this->account, new TableOdooProvider(InventedShop::tables(monthsBefore: 5), pageSize: 50));
    }

    private function asAnEarlierReleaseLeftIt(): void
    {
        $line = (array) DB::table('invoice_items')->where('odoo_id', InventedShop::THE_REPEATED_LINE)->first();
        DB::table('invoice_items')->where('id', $line['id'])->update(['display_type' => null, 'is_downpayment' => null]);
        unset($line['id']);

        foreach ([8023 => '-20', 8024 => '20'] as $half => $amount) {
            DB::table('invoice_items')->insert([...$line, 'odoo_id' => $half, 'display_type' => null, 'is_downpayment' => null, 'price_unit' => '2', 'price_subtotal' => $amount, 'price_total' => $amount]);
        }
    }
}
