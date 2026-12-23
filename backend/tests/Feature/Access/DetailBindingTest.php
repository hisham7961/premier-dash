<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Permissions;
use App\Models\Approval;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Partner;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\Tax;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Every "open this record" endpoint, for someone who is not the owner.
 *
 * Route model binding resolves `/orders/{order}` by running a query, and every scoped model
 * carries the company scope, which fails closed to `1 = 0` until the caller's companies have
 * been resolved. `ResolveCompanyContext` was only appended to the API middleware group, so it
 * ran *after* binding — and every detail endpoint in the application answered 404 to every
 * user except the owner, whose scope is unrestricted and therefore never asks the question.
 *
 * It went unnoticed because the owner is who everything was demonstrated as, and because the
 * list endpoints were fine: those query inside the controller, by which time the scope exists.
 * So the dashboard looked complete and every "view details" in it was a dead end for staff.
 *
 * Both halves are asserted together, because the fix must not be a hole: the same record must
 * open for a colleague who was granted its company and stay a 404 for one who was not.
 */
final class DetailBindingTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private int $otherCompanyId;

    private int $thirdCompanyId;

    /** @var array<string, int> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;

        Partner::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 8000,
            'company_id' => $this->companyId,
            'name' => 'Cedar Clinic',
            'display_name' => 'Cedar Clinic',
            'is_company' => true,
            'is_customer' => true,
            'is_supplier' => true,
            'active' => true,
        ]);

        $this->ids['order'] = SalesOrder::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 8100, 'company_id' => $this->companyId,
            'name' => 'SO-8100', 'partner_odoo_id' => 8000, 'commercial_partner_odoo_id' => 8000,
            'state' => 'sale', 'date_order' => CarbonImmutable::parse('2026-06-05 09:00:00'),
            'amount_untaxed' => '1000.000', 'amount_tax' => '0.000', 'amount_total' => '1000.000',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD', 'invoice_status' => 'no',
        ])->id;

        $this->ids['invoice'] = Invoice::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 8200, 'company_id' => $this->companyId,
            'name' => 'INV-8200', 'partner_odoo_id' => 8000, 'commercial_partner_odoo_id' => 8000,
            'move_type' => 'out_invoice', 'state' => 'posted', 'payment_state' => 'not_paid',
            'invoice_date' => '2026-06-05', 'invoice_date_due' => '2026-07-05', 'date' => '2026-06-05',
            'amount_untaxed' => '1000.000', 'amount_tax' => '0.000', 'amount_total' => '1000.000',
            'amount_total_signed' => '1000.000', 'amount_residual' => '1000.000',
            'amount_residual_signed' => '1000.000',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
        ])->id;

        $this->ids['product'] = Product::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 8300, 'company_id' => $this->companyId,
            'name' => 'Nitrile gloves', 'default_code' => 'GLV-1', 'product_type' => 'consu', 'is_storable' => true, 'active' => true,
        ])->id;

        // A third company, on a second Odoo account, that nobody in this file is granted.
        $this->thirdCompanyId = Company::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => 3,
            'name' => 'Third Company',
            'currency_code' => 'KWD',
            'country_code' => 'KW',
            'is_active' => true,
            'sequence' => 3,
        ])->id;

        $this->ids['purchase-order'] = PurchaseOrder::query()->create([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 8400, 'company_id' => $this->companyId,
            'name' => 'PO-8400', 'partner_odoo_id' => 8000, 'partner_name' => 'Cedar Clinic',
            'state' => 'purchase', 'date_order' => CarbonImmutable::parse('2026-06-05 09:00:00'),
            'receipt_status' => 'pending', 'invoice_status' => 'to invoice',
            'amount_untaxed' => '1000.000', 'amount_tax' => '0.000', 'amount_total' => '1000.000',
            'currency_code' => 'KWD', 'company_currency_code' => 'KWD',
        ])->id;
    }

    /**
     * @return iterable<string, array{string, string, list<string>}>
     */
    public static function detailEndpoints(): iterable
    {
        yield 'sales order' => ['orders', 'order', [Permissions::SALES_VIEW]];
        yield 'invoice' => ['invoices', 'invoice', [Permissions::FINANCE_VIEW]];
        yield 'product' => ['products', 'product', [Permissions::PRODUCTS_VIEW]];
        yield 'purchase order' => ['purchase-orders', 'purchase-order', [Permissions::PURCHASES_VIEW]];
    }

    #[Test]
    #[DataProvider('detailEndpoints')]
    public function a_colleague_granted_the_company_can_open_the_record(
        string $path,
        string $key,
        array $permissions,
    ): void {
        $colleague = $this->userWith($permissions, [$this->companyId]);

        $this->actingAs($colleague)
            ->getJson('/api/v1/'.$path.'/'.$this->ids[$key])
            ->assertOk()
            ->assertJsonPath('data.id', $this->ids[$key]);
    }

    #[Test]
    #[DataProvider('detailEndpoints')]
    public function a_colleague_granted_only_the_other_company_cannot(
        string $path,
        string $key,
        array $permissions,
    ): void {
        // Still 404 and not 403: a 403 would confirm the record exists in a company the
        // caller cannot see, which turns the status code into a directory of it.
        $outsider = $this->userWith($permissions, [$this->otherCompanyId]);

        $this->actingAs($outsider)
            ->getJson('/api/v1/'.$path.'/'.$this->ids[$key])
            ->assertNotFound();
    }

    #[Test]
    public function the_owner_could_always_open_them_which_is_why_this_went_unnoticed(): void
    {
        $owner = $this->userWith([], [], isOwner: true);

        foreach ($this->ids as $key => $id) {
            $this->app['auth']->forgetGuards();

            $this->actingAs($owner)
                ->getJson('/api/v1/'.($key === 'purchase-order' ? 'purchase-orders' : $key.'s').'/'.$id)
                ->assertOk();
        }
    }

    #[Test]
    public function narrowing_the_company_parameter_still_narrows_the_binding(): void
    {
        // `?companies=` is read before binding now, so asking for a record while scoped to
        // the other company must not find it — the parameter narrows everything or nothing.
        $colleague = $this->userWith(
            [Permissions::SALES_VIEW],
            [$this->companyId, $this->otherCompanyId],
        );

        $this->actingAs($colleague)
            ->getJson('/api/v1/orders/'.$this->ids['order'].'?companies='.$this->otherCompanyId)
            ->assertNotFound();

        $this->app['auth']->forgetGuards();

        $this->actingAs($colleague)
            ->getJson('/api/v1/orders/'.$this->ids['order'].'?companies='.$this->companyId)
            ->assertOk();
    }

    /**
     * A configuration control the screen offers, for a company that is granted but not selected.
     *
     * Not a record endpoint: a *setting*. The tax screen lists every tax of every company the
     * reader was granted, and offers a category control beside each row. `assignCategory()` took
     * a route-model-bound `Tax`, and the binding resolves through the global company scope, which
     * is the **selection** — one company — while the screen that drew the row and the
     * `abort_unless($this->companies->isGranted(...))` on the next line both read the **grant**.
     * So the control was offered for every granted company and answered 404 for all but the
     * selected one, with the guard behind the binding never reached.
     *
     * `updateSettings()` on the line above takes an id for exactly this reason and was already
     * right. Both halves are asserted, because taking the id without keeping the grant check
     * would turn a 404 into a hole.
     */
    #[Test]
    public function a_configuration_endpoint_reaches_a_granted_company_that_is_not_selected(): void
    {
        $granted = $this->taxFor($this->companyId, 9100, 'KW VAT 5%');
        $alsoGranted = $this->taxFor($this->otherCompanyId, 9200, 'AE VAT 5%');
        $notGranted = $this->taxFor($this->thirdCompanyId, 9300, 'Another account\'s VAT');

        // Granted both, with the selector on the first — which is what a reader who has not
        // touched the company switcher is in.
        $reader = $this->userWith(
            [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_REGISTRATIONS, Permissions::TAX_MANAGE_SETTINGS],
            [$this->companyId, $this->otherCompanyId],
        );

        $this->actingAs($reader)
            ->putJson('/api/v1/tax/taxes/'.$granted.'/category', ['category' => 'standard'])
            ->assertAccepted();

        $this->app['auth']->forgetGuards();

        // The second company is granted and not selected. This is the half that failed.
        $this->actingAs($reader)
            ->putJson('/api/v1/tax/taxes/'.$alsoGranted.'/category', ['category' => 'standard'])
            ->assertAccepted();

        // Both were taken in, each for its own company, and wait for somebody else to agree.
        self::assertSame(
            [$this->companyId, $this->otherCompanyId],
            Approval::query()->withoutGlobalScopes()->pending()->orderBy('id')->pluck('company_id')->map(static fn ($id): int => (int) $id)->all(),
        );

        $this->app['auth']->forgetGuards();

        // And a company the reader was never granted stays a 404, so the fix did not widen the
        // boundary — it moved it from the binding to the check that was written for it.
        $this->actingAs($reader)
            ->putJson('/api/v1/tax/taxes/'.$notGranted.'/category', ['category' => 'standard'])
            ->assertNotFound();
    }

    #[Test]
    public function an_unauthenticated_caller_is_still_refused_before_anything_is_looked_up(): void
    {
        // Moving the scope ahead of binding must not have moved it ahead of authentication:
        // a guest resolves to no companies, and the answer has to stay 401 rather than 404.
        $this->getJson('/api/v1/orders/'.$this->ids['order'])->assertUnauthorized();
    }

    protected function userWith(array $permissions, array $companyIds = [], bool $isOwner = false): User
    {
        return parent::userWith($permissions, $companyIds, $isOwner);
    }

    /** One tax Odoo recorded at a real percentage, so `standard` is a candidate for it. */
    private function taxFor(int $companyId, int $odooId, string $name): int
    {
        return Tax::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $companyId,
            'name' => $name,
            'type_tax_use' => 'sale',
            'amount_type' => 'percent',
            'amount' => '5.0000',
            'active' => true,
            'classification' => 'rated',
        ])->id;
    }
}
