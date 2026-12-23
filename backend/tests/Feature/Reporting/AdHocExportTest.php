<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Access\Permissions;
use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\ReportExport;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Taking a ranking off the screen, over a ledger small enough to rank by hand.
 *
 * The same three customers as the comparison tests, over the same two months, all in KWD:
 *
 *                  May 2026      June 2026     change        change %
 *   Aseel            1.000         100.000      +99.000      +9,900.00
 *   Badr            90.000          80.000      −10.000          −11.11
 *   Carmel          50.000          60.000      +10.000          +20.00
 *   Delta                —          40.000            —             new
 *
 * Delta is here for the case a declared report never has to face: a group with nothing to
 * compare against, whose change percentage is not zero and is not blank.
 *
 * Every test opens the file the endpoint produced and reads it. A test that asserted on the
 * JSON the endpoint answered with would not have caught a single one of the defects these
 * found.
 */
final class AdHocExportTest extends TestCase
{
    use RefreshDatabase;
    use RequiresPdfToolchain;

    private int $companyId;

    private User $user;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->dir = sys_get_temp_dir().'/premier-adhoc-'.bin2hex(random_bytes(4));
        mkdir($this->dir);

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->companyId = $first->id;

        $brand = ProductBrand::query()->create([
            'name' => 'Nordmed', 'name_ar' => 'نوردميد', 'slug' => 'nordmed',
            'is_active' => true, 'sort_order' => 1,
        ])->id;

        $product = $this->product($connection->id, 911, 'Saline 500ml', $brand);

        $ledger = [
            ['2026-05-10', 201, 'Aseel Pharmacies', '1.000'],
            ['2026-05-12', 202, 'Badr Medical', '90.000'],
            ['2026-05-15', 203, 'Carmel Clinics', '50.000'],
            ['2026-06-10', 201, 'Aseel Pharmacies', '100.000'],
            ['2026-06-12', 202, 'Badr Medical', '80.000'],
            ['2026-06-15', 203, 'Carmel Clinics', '60.000'],
            ['2026-06-18', 204, '=HYPERLINK("http://x")Delta Supply', '40.000'],
        ];

        $odooId = 7000;

        foreach ($ledger as [$date, $partner, $name, $net]) {
            $order = $this->order($connection->id, ++$odooId, 'SO/'.$odooId, $date, $partner, $name);
            $this->line($order, $product, $net);
        }

        // `sales.view_customers` because every export below is a ranking BY customer, and a
        // grouping by customer is now authorised in `AnalyticsQuery::fromArray` as the figure
        // beside it always was. It was not here before because nothing checked it: a reader
        // holding `sales.view` alone could take the customer book out as a CSV. The fixture
        // states what this reader must hold rather than relying on nobody asking.
        $this->user = $this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::REPORTS_EXPORT, Permissions::SALES_VIEW,
                Permissions::SALES_VIEW_CUSTOMERS],
            [$this->companyId],
        );
        $this->contextFor($this->user, [$this->companyId]);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($this->dir);

        parent::tearDown();
    }

    // ------------------------------------------------------------ the view

    #[Test]
    public function the_file_is_the_page_that_was_on_the_screen(): void
    {
        $lines = $this->rows($this->take(limit: 2));

        self::assertCount(2, $lines, 'Two rows were displayed; two belong in the file.');
        self::assertSame('Aseel Pharmacies', $lines[0][0]);
        self::assertSame('Badr Medical', $lines[1][0]);
    }

    #[Test]
    public function a_file_of_a_page_says_which_page_of_how_many_it_is(): void
    {
        $text = $this->contents($this->take(limit: 2));

        self::assertStringContainsString('This is the displayed page: 2 of 4.', $text);
        self::assertStringContainsString(
            'This is the displayed page: 4 of 4.',
            $this->contents($this->take(limit: 20)),
            'A page with room for more than there is says what it holds and not what it could.',
        );
    }

    #[Test]
    public function the_whole_ranking_can_be_taken_instead_of_the_page(): void
    {
        $file = $this->take(limit: 2, scope: 'all');

        self::assertCount(4, $this->rows($file), 'All four customers traded in the period.');
        self::assertStringContainsString('This file covers all 4 groups.', $this->contents($file));
    }

    #[Test]
    public function the_whole_ranking_by_movement_is_in_the_order_the_file_says_it_is_in(): void
    {
        $file = $this->take(limit: 1, sort: 'change:revenue', scope: 'all');

        self::assertStringContainsString('Ordered by change in Revenue (orders) (descending).', $this->contents($file));
        self::assertSame(['99.000', '40.000', '10.000', '-10.000'], array_column($this->rows($file), 3));
    }

    #[Test]
    public function a_comparison_that_is_cut_at_the_limit_of_a_file_does_not_say_it_is_whole(): void
    {
        config(['premier.exports.max_rows' => 3]);

        $file = $this->take(limit: 1, scope: 'all');

        self::assertCount(3, $this->rows($file));
        self::assertStringContainsString('This file holds the first 3 of 4 groups', $this->contents($file));
    }

    #[Test]
    public function the_order_in_the_file_is_the_order_that_was_asked_for(): void
    {
        $byMovement = $this->rows($this->take(limit: 4, sort: 'change:revenue'));

        self::assertSame('Aseel Pharmacies', $byMovement[0][0], '+99.000 is the largest rise.');
        self::assertSame('Badr Medical', $byMovement[3][0], 'and the only fall is last.');

        $ascending = $this->rows($this->take(limit: 1, sort: 'change:revenue', direction: 'asc'));

        self::assertSame('Badr Medical', $ascending[0][0]);
    }

    #[Test]
    public function the_order_is_stated_in_the_file_rather_than_left_to_be_inferred(): void
    {
        self::assertStringContainsString(
            'Ordered by percentage change in Revenue (orders) (descending).',
            $this->contents($this->take(limit: 4, sort: 'change_percent:revenue')),
        );

        self::assertStringContainsString(
            'Ordered by Revenue (orders) (descending).',
            $this->contents($this->take(limit: 4)),
        );
    }

    // ------------------------------------------------------- the comparison

    #[Test]
    public function each_figure_brings_its_earlier_period_its_change_and_its_percentage(): void
    {
        $file = $this->take(limit: 4);

        self::assertSame(
            ['Customer', 'Revenue (orders)', 'Revenue (orders) (Previous period)', 'Revenue (orders) change', 'Revenue (orders) change %'],
            $this->headers($file),
        );

        $aseel = $this->rows($file)[0];

        self::assertSame(['Aseel Pharmacies', '100.000', '1.000', '99.000', '9900.00'], $aseel);
    }

    #[Test]
    public function the_window_the_figures_were_measured_against_is_named_with_its_dates(): void
    {
        self::assertStringContainsString(
            'Compared against: Previous period (2026-05-02 to 2026-05-31).',
            $this->contents($this->take(limit: 4)),
        );
    }

    #[Test]
    public function a_group_with_nothing_to_compare_against_says_so_rather_than_nothing(): void
    {
        $delta = $this->row($this->take(limit: 4, scope: 'all'), 'Delta Supply');

        self::assertSame('40.000', $delta[1], 'It traded 40.000 this period.');
        self::assertSame(
            'New — there was nothing in the comparison period.',
            $delta[4],
            'A blank cell reads as zero growth and a 0 reads as none; neither is true.',
        );
    }

    #[Test]
    public function an_unpaired_export_carries_one_column_for_each_figure(): void
    {
        $file = $this->take(limit: 4, compare: 'none');

        self::assertSame(['Customer', 'Revenue (orders)'], $this->headers($file));
        self::assertStringNotContainsString('Compared against', $this->contents($file));
    }

    // ---------------------------------------------------------- the figures

    #[Test]
    public function money_is_written_at_the_currency_s_own_precision(): void
    {
        $text = $this->contents($this->take(limit: 4));

        self::assertStringContainsString('100.000', $text, 'three decimals for the dinar');
        self::assertStringNotContainsString('100.000000', $text, 'not the six the mirror stores');
    }

    #[Test]
    public function a_name_that_would_be_read_as_a_formula_is_defused(): void
    {
        $text = $this->contents($this->take(limit: 4, scope: 'all'));

        self::assertStringContainsString('\'=HYPERLINK', $text, 'a leading apostrophe makes it text');
        self::assertStringNotContainsString(',=HYPERLINK', $text);
    }

    #[Test]
    public function the_file_is_written_in_the_language_the_reader_was_reading(): void
    {
        $file = $this->take(limit: 4, locale: 'ar');

        self::assertSame(
            ['العميل', 'الإيراد (حسب أوامر البيع)', 'الإيراد (حسب أوامر البيع) (الفترة السابقة)', 'التغير في الإيراد (حسب أوامر البيع)', 'نسبة التغير في الإيراد (حسب أوامر البيع)'],
            $this->headers($file),
        );

        self::assertStringContainsString('مرتب حسب الإيراد (حسب أوامر البيع)', $this->contents($file));
        self::assertStringContainsString('المقارنة: الفترة السابقة', $this->contents($file));
    }

    #[Test]
    public function a_workbook_is_produced_as_readily_as_a_csv(): void
    {
        $response = $this->ask(['format' => 'xlsx', 'limit' => 4]);

        $response->assertCreated();
        self::assertSame('xlsx', $response->json('data.format'));
        self::assertSame(4, $response->json('data.row_count'));

        $export = ReportExport::query()->latest('id')->firstOrFail();

        self::assertNotNull($export->file_path);
        self::assertTrue(Storage::disk('local')->exists($export->file_path));
        self::assertStringStartsWith('PK', (string) $export->file()?->contents());
    }

    #[Test]
    public function an_arabic_pdf_keeps_a_minus_sign_and_a_latin_name_the_right_way_round(): void
    {
        $this->requireHeadlessBrowser();

        $response = $this->ask(
            ['format' => 'pdf', 'limit' => 4, 'scope' => 'all', 'compare' => 'previous_period'],
            'ar',
        );

        $response->assertCreated();

        $export = ReportExport::query()->latest('id')->firstOrFail();

        self::assertSame('completed', $export->status, (string) $export->error);

        $path = $this->dir.'/ranking-ar.pdf';
        file_put_contents($path, (string) $export->file()?->contents());

        self::assertStringStartsWith('%PDF', (string) file_get_contents($path));

        $text = $this->textOf($path);

        /*
         * An Arabic page is laid out right to left and the text in a cell inherits that, so
         * without an explicit direction the bidirectional algorithm moves a minus sign to
         * the far end of the figure: -10.000 prints as 10.000-, which a reader takes for a
         * different number. The same thing moves a Latin name's full stop to its front.
         *
         * Both were seen in a rendered Arabic revenue-by-customer file before the writer
         * marked each cell's own direction. Extracting the text again is how it stays fixed.
         */
        self::assertStringContainsString('-10.000', $text, 'the minus belongs before the digits');
        self::assertStringNotContainsString('10.000-', $text, 'and never after them');
        self::assertStringContainsString('Delta Supply', $text);
    }

    // ----------------------------------------------------------- the record

    #[Test]
    public function the_question_the_file_answered_is_on_its_audit_row(): void
    {
        $this->take(limit: 2, sort: 'change:revenue');

        $export = ReportExport::query()->latest('id')->firstOrFail();

        self::assertSame('analytics.view', $export->report_key);
        self::assertSame($this->user->id, $export->user_id);
        self::assertSame('page', $export->filters['scope']);
        self::assertSame('previous_period', $export->filters['compare']);
        self::assertSame(['customer'], $export->filters['query']['dimensions']);
        self::assertSame('change:revenue', $export->filters['query']['sort']);
    }

    #[Test]
    public function the_file_comes_down_through_the_same_single_use_token_as_any_report(): void
    {
        $url = $this->take(limit: 2, raw: true)->json('data.download_url');

        self::assertIsString($url);

        $token = (string) mb_substr($url, (int) mb_strrpos($url, '/') + 1);

        $this->getJson('/api/v1/exports/download/'.$token)
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=utf-8');
    }

    // ---------------------------------------------------------- the refusals

    #[Test]
    public function looking_at_a_ranking_is_not_permission_to_carry_it_out_of_the_building(): void
    {
        // Holding the customer book, and not the export grant. Without the first the refusal
        // below would be about the grouping rather than about carrying the file out, and this
        // test would pass while proving nothing — which is what it did the moment
        // `AnalyticsQuery` began authorising the grouping.
        $reader = $this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW, Permissions::SALES_VIEW_CUSTOMERS],
            [$this->companyId],
        );
        $this->contextFor($reader, [$this->companyId]);

        $this->actingAs($reader)
            ->postJson('/api/v1/analytics/query/export', [
                'format' => 'csv', 'metrics' => ['revenue'], 'dimensions' => ['customer'],
                'range' => 'custom', 'start' => '2026-06-01', 'end' => '2026-06-30',
            ])
            ->assertForbidden();

        self::assertSame(0, ReportExport::query()->count(), 'and nothing was written on the way out');
    }

    #[Test]
    public function a_figure_the_reader_may_not_see_is_refused_before_a_row_is_written(): void
    {
        $this->ask(['metrics' => ['revenue', 'gross_profit'], 'limit' => 4])
            ->assertForbidden()
            ->assertJsonPath('error', 'forbidden');

        self::assertSame(0, ReportExport::query()->where('status', 'completed')->count());
    }

    #[Test]
    public function a_format_this_platform_does_not_write_is_refused(): void
    {
        $this->ask(['format' => 'docx', 'limit' => 4])->assertStatus(422);
    }

    // --------------------------------------------------------------- plumbing

    /**
     * Ask for the file the screen is showing.
     *
     * @return TestResponse|string the file's contents, or the response
     */
    private function take(
        int $limit,
        string $sort = 'revenue',
        string $direction = 'desc',
        string $scope = 'page',
        string $compare = 'previous_period',
        string $locale = 'en',
        bool $raw = false,
    ): mixed {
        $response = $this->ask([
            'limit' => $limit,
            'sort' => $sort,
            'direction' => $direction,
            'scope' => $scope,
            'compare' => $compare,
        ], $locale);

        $response->assertCreated();

        if ($raw) {
            return $response;
        }

        $export = ReportExport::query()->latest('id')->firstOrFail();

        self::assertSame('completed', $export->status, (string) $export->error);

        return (string) $export->file()?->contents();
    }

    /** @param array<string, mixed> $body */
    private function ask(array $body, string $locale = 'en'): TestResponse
    {
        return $this->actingAs($this->user)
            ->withHeader('X-Locale', $locale)
            ->postJson('/api/v1/analytics/query/export', [
                'format' => 'csv',
                'metrics' => ['revenue'],
                'dimensions' => ['customer'],
                'range' => 'custom',
                'start' => '2026-06-01',
                'end' => '2026-06-30',
                'currency' => 'KWD',
                'totals' => true,
                ...$body,
            ]);
    }

    private function contents(mixed $file): string
    {
        return (string) $file;
    }

    /** Every data row of the file, past the provenance block and the header. */
    private function rows(mixed $file): array
    {
        $lines = $this->parse($file);

        return array_values(array_slice($lines, 1));
    }

    /** @return list<string> */
    private function headers(mixed $file): array
    {
        return $this->parse($file)[0] ?? [];
    }

    /** @return list<list<string>> */
    private function parse(mixed $file): array
    {
        $rows = [];

        foreach (explode("\n", (string) $file) as $line) {
            $line = trim(str_replace("\xEF\xBB\xBF", '', $line));

            if ($line === '') {
                continue;
            }

            $fields = str_getcsv($line, ',', '"', '');

            // The provenance block is commented — and quoted, which is why it has to be
            // parsed before it can be recognised.
            if (($fields[0] ?? null) === null || str_starts_with((string) $fields[0], '#')) {
                continue;
            }

            $rows[] = $fields;
        }

        return $rows;
    }

    /** @return list<string> */
    private function row(mixed $file, string $name): array
    {
        foreach ($this->rows($file) as $row) {
            if (str_contains($row[0] ?? '', $name)) {
                return $row;
            }
        }

        self::fail("No row for '{$name}'.");
    }

    /**
     * The PDF's text, by way of poppler.
     *
     * The bidi control characters are stripped first: poppler wraps every Arabic run in
     * embedding marks, so a perfectly correct line fails a literal comparison on the
     * invisible characters between its parts.
     */
    private function textOf(string $path): string
    {
        $this->requirePdfText();

        exec('pdftotext '.escapeshellarg($path).' - 2>/dev/null', $lines);

        return (string) preg_replace(
            '/[\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u',
            '',
            implode("\n", $lines),
        );
    }

    private function product(int $connectionId, int $odooId, string $name, int $brandId): Product
    {
        return Product::query()->create([
            'odoo_connection_id' => $connectionId, 'odoo_id' => $odooId, 'company_id' => null,
            'name' => $name, 'default_code' => 'SKU-'.$odooId,
            'product_type' => 'consu', 'is_storable' => true, 'uom_name' => 'Units',
            'product_brand_id' => $brandId, 'list_price' => '5.000', 'standard_price' => '3.000',
            'currency_code' => 'KWD', 'active' => true, 'synced_at' => now(),
        ]);
    }

    private function order(int $connectionId, int $odooId, string $name, string $date, int $partnerOdooId, string $partnerName): SalesOrder
    {
        return SalesOrder::query()->create([
            'odoo_connection_id' => $connectionId, 'odoo_id' => $odooId, 'company_id' => $this->companyId,
            'name' => $name, 'partner_odoo_id' => $partnerOdooId,
            'commercial_partner_odoo_id' => $partnerOdooId, 'partner_name' => $partnerName,
            'date_order' => $date.' 09:00:00', 'state' => 'sale',
            'invoice_status' => 'invoiced', 'delivery_status' => 'full',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
            'amount_untaxed' => '0', 'amount_tax' => '0', 'amount_total' => '0',
            'salesperson_odoo_id' => 7, 'salesperson_name' => 'Noura', 'synced_at' => now(),
        ]);
    }

    private function line(SalesOrder $order, Product $product, string $net): SalesOrderItem
    {
        static $odooId = 80000;

        return SalesOrderItem::query()->create([
            'odoo_connection_id' => $order->odoo_connection_id,
            'odoo_id' => ++$odooId,
            'sales_order_id' => $order->id,
            'order_odoo_id' => $order->odoo_id,
            'company_id' => $this->companyId,
            'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id,
            'product_brand_id' => $product->product_brand_id,
            'name' => $product->name,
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
}
