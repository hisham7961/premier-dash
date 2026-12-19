<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\TaxPresentation;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\ReportFile;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What a file says about the tax basis of the figures in it.
 *
 * Three separate silences were found here. The footer printed the switch's internal code,
 * so an Arabic export read "عرض الضريبة: tax_only". A report that does not follow the
 * switch printed nothing at all, so a reader holding a net report with the switch set to
 * "including tax" could not tell which of the two they had. And in a report that does
 * follow the switch, only revenue has a gross basis to move to — the average order value,
 * the profit and the margin beside it stay net, and nothing said so.
 *
 * A file is read months later by somebody who did not ask for it, which is why each of the
 * three matters more in a file than on a screen.
 */
final class TaxPresentationNoteTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->companyId = $first->id;

        $product = Product::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 9311,
            'company_id' => null,
            'name' => 'Surgical masks',
            'default_code' => 'SKU-9311',
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'list_price' => '2.000',
            'standard_price' => '1.000',
            'currency_code' => 'KWD',
            'active' => true,
            'synced_at' => now(),
        ]);

        $order = SalesOrder::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 9400,
            'company_id' => $this->companyId,
            'name' => 'SO/9400',
            'partner_odoo_id' => 410,
            'commercial_partner_odoo_id' => 410,
            'partner_name' => 'صيدلية الرميثية',
            'date_order' => '2026-06-10 09:00:00',
            'state' => 'sale',
            'invoice_status' => 'invoiced',
            'delivery_status' => 'full',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '0',
            'amount_tax' => '0',
            'amount_total' => '0',
            'synced_at' => now(),
        ]);

        SalesOrderItem::query()->create([
            'odoo_connection_id' => $connection->id,
            'odoo_id' => 94000,
            'sales_order_id' => $order->id,
            'order_odoo_id' => $order->odoo_id,
            'company_id' => $this->companyId,
            'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id,
            'name' => $product->name,
            'product_uom_qty' => '50',
            'qty_delivered' => '50',
            'qty_invoiced' => '50',
            'price_unit' => '2.000',
            'discount' => '0',
            'price_subtotal' => '100.000',
            'price_tax' => '5.000',
            'price_total' => '105.000',
            'purchase_price' => '1.000',
            'currency_code' => 'KWD',
            'sequence' => 10,
            'order_date' => $order->date_order,
            'synced_at' => now(),
        ]);

        // The reports read here group by customer, and a grouping by customer is now
        // authorised in `AnalyticsQuery::fromArray` as the figure beside it always was. The
        // fixture holds the permission rather than relying on nothing asking for it.
        $this->user = $this->userWith(
            [Permissions::REPORTS_EXPORT, Permissions::SALES_VIEW, Permissions::FINANCE_VIEW,
                Permissions::SALES_VIEW_CUSTOMERS],
            [$first->id],
        );
        $this->contextFor($this->user, [$first->id]);
    }

    /**
     * @return list<string>
     */
    private function notes(string $report, string $tax, string $locale): array
    {
        $built = app(ReportFile::class)->build(
            ReportCatalogue::get($report),
            ['from' => '2026-06-01', 'to' => '2026-06-30', 'tax' => $tax],
            $this->user,
            $locale,
        );

        return array_values(array_map('strval', $built['notes']));
    }

    #[Test]
    public function the_footer_names_the_tax_presentation_rather_than_its_code(): void
    {
        $english = implode(' | ', $this->notes('sales_by_customer', TaxPresentation::TAX_ONLY, 'en'));

        self::assertStringContainsString('Tax presentation: Tax only', $english);
        self::assertStringNotContainsString('tax_only', $english);
    }

    #[Test]
    public function the_arabic_footer_is_in_arabic(): void
    {
        $arabic = implode(' | ', $this->notes('sales_by_customer', TaxPresentation::TAX_ONLY, 'ar'));

        self::assertStringContainsString('عرض الضريبة: الضريبة فقط', $arabic);

        // The defect itself: an English machine code sitting inside an Arabic sentence.
        self::assertStringNotContainsString('tax_only', $arabic);
    }

    #[Test]
    public function a_report_the_switch_does_not_reach_says_so(): void
    {
        $english = implode(' | ', $this->notes('invoices', TaxPresentation::INCLUDING, 'en'));
        $arabic = implode(' | ', $this->notes('invoices', TaxPresentation::INCLUDING, 'ar'));

        self::assertStringContainsString('the tax setting does not change this report', $english);
        self::assertStringContainsString('Excluding tax', $english);
        self::assertStringContainsString('إعداد الضريبة لا يغيّر هذا التقرير', $arabic);
        self::assertStringContainsString('بدون الضريبة', $arabic);
    }

    #[Test]
    public function the_ordinary_net_reading_of_such_a_report_adds_no_note(): void
    {
        // The disclosure exists because the two readings differ. On the default setting they
        // do not, and a footer that repeats itself on every ordinary export stops being read.
        $english = implode(' | ', $this->notes('invoices', TaxPresentation::EXCLUDING, 'en'));

        self::assertStringNotContainsString('Tax presentation', $english);
    }

    #[Test]
    public function a_gross_report_names_the_figures_that_stayed_net(): void
    {
        $english = implode(' | ', $this->notes('sales_by_customer', TaxPresentation::INCLUDING, 'en'));

        // Only revenue has a gross sibling. These three are computed from net columns and
        // cannot follow it, which is the whole of the finding.
        self::assertStringContainsString('These figures stay net of tax', $english);
        self::assertStringContainsString('Average order value', $english);
        self::assertStringContainsString('Gross profit (orders)', $english);
        self::assertStringContainsString('Gross margin (orders)', $english);

        // Revenue did follow it, so it is not in the list of figures that did not.
        self::assertStringNotContainsString('net of tax, having no gross basis: Revenue', $english);
    }

    #[Test]
    public function the_same_disclosure_reaches_an_arabic_reader(): void
    {
        $arabic = implode(' | ', $this->notes('sales_by_customer', TaxPresentation::INCLUDING, 'ar'));

        self::assertStringContainsString('تبقى هذه الأرقام بدون الضريبة', $arabic);
        self::assertStringContainsString('متوسط قيمة الطلب', $arabic);
    }

    #[Test]
    public function the_net_reading_of_a_responding_report_names_its_basis_without_the_caveat(): void
    {
        $english = implode(' | ', $this->notes('sales_by_customer', TaxPresentation::EXCLUDING, 'en'));

        // Every figure is net here, so naming a subset of them would be noise.
        self::assertStringContainsString('Tax presentation: Excluding tax', $english);
        self::assertStringNotContainsString('These figures stay net of tax', $english);
    }
}
