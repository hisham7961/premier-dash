<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Domain\Analytics\Kpi\InventoryMetrics;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\Detectors\ExpiringStockDetector;
use App\Domain\Notifications\Detectors\LargeOrderDetector;
use App\Domain\Notifications\Detectors\LowStockDetector;
use App\Domain\Notifications\Detectors\OverdueInvoiceDetector;
use App\Domain\Notifications\Detectors\SecurityEventDetector;
use App\Domain\Notifications\Detectors\SyncFailingDetector;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\InventoryBalance;
use App\Models\InventoryLocation;
use App\Models\InventoryLot;
use App\Models\InventoryThreshold;
use App\Models\Invoice;
use App\Models\OdooConnection;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SyncCheckpoint;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What each detector notices, and — more importantly — what it refuses to notice.
 *
 * The detectors run outside any request, so each must drop the company scope itself. These
 * tests therefore assert against a database with no authenticated user at all: if a detector
 * relied on a scope somebody else was supposed to open, it would quietly find nothing here.
 */
final class DetectorTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $connection;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connection = $connection;
        $this->company = $first;
    }

    #[Test]
    public function a_confirmed_order_is_noticed_and_a_quotation_is_not(): void
    {
        $this->order('SO001', 'sale');
        $this->order('SO002', 'draft');
        $this->order('SO003', 'cancel');

        $candidates = iterator_to_array((new LargeOrderDetector)->detect($this->window()));
        $titles = array_map(static fn ($candidate): string => $candidate->title, $candidates);

        // The order number is wrapped in isolate marks so an Arabic line cannot reorder it;
        // they are invisible, and the sentence either side of them is the readable part.
        self::assertSame(["Order \u{2068}SO001\u{2069} confirmed"], $titles);
        self::assertSame('Order SO001 confirmed', $this->readable($titles[0]));
    }

    #[Test]
    public function an_order_carries_its_own_currency_and_date_for_the_threshold_to_use(): void
    {
        $this->order('SO001', 'sale', amount: '8800.000000', currency: 'SAR');

        $candidate = iterator_to_array((new LargeOrderDetector)->detect($this->window()))[0];

        self::assertSame('8800.000000', $candidate->amount);
        self::assertSame('SAR', $candidate->amountCurrency);
        self::assertNotNull($candidate->amountDate);
    }

    #[Test]
    public function a_product_with_no_threshold_is_never_an_alert(): void
    {
        $withRule = $this->product(9001, 'Has a rule', 'SKU-1');
        $withoutRule = $this->product(9002, 'Has no rule', 'SKU-2');

        $this->location();
        $this->stock($withRule, '2');
        $this->stock($withoutRule, '2');

        InventoryThreshold::query()->create([
            'company_id' => $this->company->id,
            'product_id' => $withRule->id,
            'low_stock_qty' => '10',
            'expiry_warning_days' => 30,
            'priority' => 10,
            'is_active' => true,
        ]);

        $detector = new LowStockDetector(app(InventoryMetrics::class));
        $candidates = iterator_to_array($detector->detect($this->window()));

        self::assertCount(1, $candidates);
        self::assertSame(
            $withRule->id,
            $candidates[0]->data['product_id'],
            'A product with no rule is unconfigured, not healthy and not an alert. '
            .'Alerting on it would be inventing a threshold the owner never set.',
        );
    }

    #[Test]
    public function an_invoice_that_was_already_long_overdue_is_not_announced(): void
    {
        $now = CarbonImmutable::parse('2026-06-15 10:00', 'UTC');

        // 200 days late: every milestone was crossed long before anybody was watching.
        $this->invoice('INV/001', $now->subDays(200));

        // Crossed 30 days late today.
        $this->invoice('INV/002', $now->subDays(30));

        $candidates = iterator_to_array((new OverdueInvoiceDetector)->detect($this->window($now)));
        $numbers = array_map(static fn ($candidate): string => (string) $candidate->data['number'], $candidates);

        self::assertSame(['INV/002'], $numbers);
    }

    #[Test]
    public function an_invoice_is_announced_once_per_milestone_it_crosses(): void
    {
        $now = CarbonImmutable::parse('2026-06-15 10:00', 'UTC');
        $this->invoice('INV/001', $now->subDays(7));

        $candidates = iterator_to_array((new OverdueInvoiceDetector)->detect($this->window($now)));

        self::assertCount(1, $candidates);
        self::assertSame(7, $candidates[0]->data['milestone']);
        self::assertSame(7, $candidates[0]->days);
    }

    #[Test]
    public function a_paid_invoice_is_not_overdue_however_late_it_was(): void
    {
        $now = CarbonImmutable::parse('2026-06-15 10:00', 'UTC');
        $this->invoice('INV/001', $now->subDays(30), residual: '0');

        self::assertSame([], iterator_to_array((new OverdueInvoiceDetector)->detect($this->window($now))));
    }

    #[Test]
    public function a_credit_note_is_never_called_overdue(): void
    {
        $now = CarbonImmutable::parse('2026-06-15 10:00', 'UTC');
        $this->invoice('RINV/001', $now->subDays(30), moveType: 'out_refund');

        self::assertSame(
            [],
            iterator_to_array((new OverdueInvoiceDetector)->detect($this->window($now))),
            'A credit note\'s residual is money owed TO the customer. Calling it overdue inverts it.',
        );
    }

    #[Test]
    public function expiring_stock_is_found_only_where_there_is_stock_left(): void
    {
        $product = $this->product(9001, 'Perishable', 'SKU-P');
        $this->location();

        $withStock = $this->lot($product, 'LOT-A', $this->businessToday()->addDays(10));
        $this->lot($product, 'LOT-B', $this->businessToday()->addDays(10));

        $this->stock($product, '5', lotId: $withStock->id);

        $detector = new ExpiringStockDetector(app(InventoryMetrics::class));
        $candidates = iterator_to_array($detector->detect($this->window()));

        self::assertCount(1, $candidates);
        self::assertSame('LOT-A', $candidates[0]->data['lot']);
    }

    #[Test]
    public function an_expiry_candidate_counts_down_so_a_rule_can_be_read_as_notice_given(): void
    {
        $product = $this->product(9001, 'Perishable', 'SKU-P');
        $this->location();
        $lot = $this->lot($product, 'LOT-A', $this->businessToday()->addDays(10));
        $this->stock($product, '5', lotId: $lot->id);

        $detector = new ExpiringStockDetector(app(InventoryMetrics::class));
        $candidate = iterator_to_array($detector->detect($this->window()))[0];

        self::assertSame('at_most', $candidate->daysComparison);
        self::assertSame(10, $candidate->days);
    }

    #[Test]
    public function a_lot_outside_its_own_warning_window_is_not_an_alert(): void
    {
        $product = $this->product(9001, 'Perishable', 'SKU-P');
        $this->location();

        // Seven days' notice for this product. A lot ninety days out is not news yet, even
        // though another company's rule might search that far ahead.
        InventoryThreshold::query()->create([
            'company_id' => $this->company->id,
            'product_id' => $product->id,
            'low_stock_qty' => '0',
            'expiry_warning_days' => 7,
            'priority' => 10,
            'is_active' => true,
        ]);

        $far = $this->lot($product, 'LOT-FAR', $this->businessToday()->addDays(90));
        $near = $this->lot($product, 'LOT-NEAR', $this->businessToday()->addDays(3));
        $this->stock($product, '5', lotId: $far->id);
        $this->stock($product, '5', lotId: $near->id);

        $detector = new ExpiringStockDetector(app(InventoryMetrics::class));
        $candidates = iterator_to_array($detector->detect($this->window()));

        self::assertCount(1, $candidates);
        self::assertSame('LOT-NEAR', $candidates[0]->data['lot']);
        self::assertSame(7, $candidates[0]->data['warning_days']);
        self::assertFalse($candidates[0]->data['warning_is_default']);
    }

    #[Test]
    public function a_lot_with_no_rule_is_judged_against_the_stated_fallback(): void
    {
        $product = $this->product(9001, 'Perishable', 'SKU-P');
        $this->location();
        $lot = $this->lot($product, 'LOT-A', $this->businessToday()->addDays(10));
        $this->stock($product, '5', lotId: $lot->id);

        $detector = new ExpiringStockDetector(app(InventoryMetrics::class));
        $candidate = iterator_to_array($detector->detect($this->window()))[0];

        self::assertSame(
            (int) config('premier.notifications.expiry_fallback_days'),
            $candidate->data['warning_days'],
        );
        self::assertTrue(
            $candidate->data['warning_is_default'],
            'The alert says the window was a default, so nobody mistakes it for a rule they set.',
        );
    }

    #[Test]
    public function many_failing_sync_steps_make_one_alert_not_many(): void
    {
        foreach (range(1, 12) as $i) {
            $this->checkpoint("step_{$i}", failures: 5);
        }

        $candidates = iterator_to_array((new SyncFailingDetector)->detect($this->window()));

        self::assertCount(
            1,
            $candidates,
            'Twelve steps failing is one problem — usually one key or one host — not twelve.',
        );
        self::assertSame(12, $candidates[0]->data['failing_steps']);
    }

    /** One alert about Odoo would leave whoever reads it to find out which of the two has stopped. */
    #[Test]
    public function each_account_that_fails_has_its_own_alert_which_names_it_and_opens_it(): void
    {
        $second = $this->secondAccount();

        foreach ([$this->connection, $second] as $account) {
            $this->checkpoint('companies', failures: 5, account: $account);
            $this->checkpoint('invoices', failures: 5, account: $account);
        }

        $found = [];

        foreach ((new SyncFailingDetector)->detect($this->window()) as $candidate) {
            $found[$candidate->odooAccountId] = $candidate;
        }

        self::assertEqualsCanonicalizing([$this->connection->id, $second->id], array_keys($found));
        self::assertNotSame($found[$this->connection->id]->dedupeKey, $found[$second->id]->dedupeKey);

        foreach ([$this->connection, $second] as $account) {
            self::assertStringContainsString($account->name, $found[$account->id]->title);
            self::assertStringContainsString($account->name, $found[$account->id]->titleAr);
            self::assertSame("/admin/sync?connection={$account->id}", $found[$account->id]->deepLink);
        }
    }

    /** Nothing arrives from it because somebody wanted it so. */
    #[Test]
    public function an_account_switched_off_is_not_reported_as_failing(): void
    {
        $second = $this->secondAccount();
        $this->checkpoint('companies', failures: 5);
        $this->checkpoint('companies', failures: 5, lastSuccess: CarbonImmutable::now()->subMonth(), account: $second);
        $second->forceFill(['is_active' => false])->save();

        $found = iterator_to_array((new SyncFailingDetector)->detect($this->window()), false);

        self::assertSame([$this->connection->id], array_map(static fn (Candidate $one): ?int => $one->odooAccountId, $found));
    }

    #[Test]
    public function a_step_that_has_merely_blipped_is_not_an_alert(): void
    {
        $this->checkpoint('step_1', failures: 1, lastSuccess: CarbonImmutable::now());

        self::assertSame([], iterator_to_array((new SyncFailingDetector)->detect($this->window())));
    }

    #[Test]
    public function a_step_that_has_never_run_is_not_reported_as_failing(): void
    {
        // A fresh install: the sync has not reached this model yet. That is not a failure,
        // and reporting it as one on day one would be crying wolf.
        $this->checkpoint('step_1', failures: 0, lastSuccess: null);

        self::assertSame([], iterator_to_array((new SyncFailingDetector)->detect($this->window())));
    }

    #[Test]
    public function a_lockout_is_a_security_event_and_an_ordinary_sign_in_is_not(): void
    {
        $this->auditEntry('auth.login');
        $this->auditEntry('auth.locked_out');
        $this->auditEntry('auth.logout');

        $candidates = iterator_to_array((new SecurityEventDetector)->detect($this->window()));
        $actions = array_map(static fn ($candidate): string => (string) $candidate->data['action'], $candidates);

        self::assertSame(
            ['auth.locked_out'],
            $actions,
            'Telling the owner about every successful sign-in is how they learn to ignore the channel.',
        );
    }

    #[Test]
    public function a_security_notification_quotes_no_audit_context(): void
    {
        $this->auditEntry('auth.2fa_disabled', context: ['secret_ish' => 'should-never-appear']);

        $candidate = iterator_to_array((new SecurityEventDetector)->detect($this->window()))[0];

        self::assertStringNotContainsString('should-never-appear', (string) $candidate->body);
        self::assertStringNotContainsString('should-never-appear', json_encode($candidate->data, JSON_THROW_ON_ERROR));
    }

    // ── Builders ─────────────────────────────────────────────────────────────────

    private function window(?CarbonImmutable $now = null): DetectionWindow
    {
        $now ??= CarbonImmutable::now();

        return new DetectionWindow($now->subMinutes(10), $now, isFirstRun: false);
    }

    private function order(
        string $name,
        string $state,
        string $amount = '12000.000000',
        string $currency = 'KWD',
    ): SalesOrder {
        return SalesOrder::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => crc32($name),
            'company_id' => $this->company->id,
            'name' => $name,
            'partner_name' => 'Gulfline Trading Co.',
            'date_order' => CarbonImmutable::now()->subHour(),
            'state' => $state,
            'currency_code' => $currency,
            'amount_untaxed' => $amount,
            'amount_tax' => '0',
            'amount_total' => $amount,
            'company_currency_code' => 'KWD',
            'synced_at' => CarbonImmutable::now(),
        ]);
    }

    private function invoice(
        string $name,
        CarbonImmutable $due,
        string $residual = '5000.000000',
        string $moveType = 'out_invoice',
    ): Invoice {
        return Invoice::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => crc32($name),
            'company_id' => $this->company->id,
            'name' => $name,
            'move_type' => $moveType,
            'state' => 'posted',
            'payment_state' => 'not_paid',
            'partner_name' => 'Orion Clinics Group',
            'invoice_date' => $due->subDays(30)->toDateString(),
            'date' => $due->subDays(30)->toDateString(),
            'invoice_date_due' => $due->toDateString(),
            'currency_code' => 'KWD',
            'amount_untaxed' => '5000.000000',
            'amount_tax' => '0',
            'amount_total' => '5000.000000',
            'amount_residual' => $residual,
            'amount_untaxed_signed' => '5000.000000',
            'amount_total_signed' => '5000.000000',
            'amount_residual_signed' => $residual,
            'company_currency_code' => 'KWD',
            'synced_at' => CarbonImmutable::now(),
        ]);
    }

    private function product(int $odooId, string $name, string $sku): Product
    {
        return Product::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => $odooId,
            'name' => $name,
            'default_code' => $sku,
            'product_type' => 'consu',
            'is_storable' => true,
            'uom_name' => 'Units',
            'list_price' => '10.000',
            'currency_code' => 'KWD',
            'active' => true,
        ]);
    }

    private function location(int $odooId = 8): InventoryLocation
    {
        return InventoryLocation::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => $odooId,
            'company_id' => $this->company->id,
            'name' => 'Stock',
            'usage' => 'internal',
            'is_leaf' => true,
            'active' => true,
        ]);
    }

    private function stock(Product $product, string $quantity, ?int $lotId = null, int $locationOdooId = 8): InventoryBalance
    {
        return InventoryBalance::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => random_int(100000, 999999),
            'company_id' => $this->company->id,
            'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id,
            'location_odoo_id' => $locationOdooId,
            'location_usage' => 'internal',
            'inventory_lot_id' => $lotId,
            'quantity' => $quantity,
            'reserved_quantity' => '0',
            'available_quantity' => $quantity,
            'synced_at' => CarbonImmutable::now(),
        ]);
    }

    /**
     * The start of today in the business timezone — the same instant the expiry detector
     * counts from.
     *
     * The lots in these tests used to be dated from `CarbonImmutable::now()`, which is UTC.
     * Between 21:00 and midnight UTC it is already tomorrow in Kuwait, so a lot written as
     * "ten days from now" was nine days from the detector's today, and
     * `an_expiry_candidate_counts_down_so_a_rule_can_be_read_as_notice_given` failed for
     * three hours out of every twenty-four. The product was right; the test was counting
     * from a different day than the code it was testing.
     */
    private function businessToday(): CarbonImmutable
    {
        return CarbonImmutable::now(config('premier.business_timezone', 'Asia/Kuwait'))->startOfDay();
    }

    private function lot(Product $product, string $name, CarbonImmutable $expiry): InventoryLot
    {
        return InventoryLot::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => crc32($name),
            'company_id' => $this->company->id,
            'name' => $name,
            'product_id' => $product->id,
            'product_odoo_id' => $product->odoo_id,
            'expiration_date' => $expiry->toDateString(),
            'product_qty' => '5',
            'synced_at' => CarbonImmutable::now(),
        ]);
    }

    private function secondAccount(): OdooConnection
    {
        $account = $this->connection->replicate()->fill(['name' => 'Second account', 'base_url' => 'https://second-account.odoo.example']);
        $account->save();

        return $account;
    }

    private function checkpoint(string $stepKey, int $failures, ?CarbonImmutable $lastSuccess = null, ?OdooConnection $account = null): SyncCheckpoint
    {
        return SyncCheckpoint::query()->create([
            'odoo_connection_id' => ($account ?? $this->connection)->id,
            'model' => 'sale.order',
            'step_key' => $stepKey,
            'consecutive_failures' => $failures,
            'last_success_at' => $lastSuccess,
            'backfill_complete' => true,
            'total_records' => 0,
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $context
     */
    #[Test]
    public function a_detector_that_could_not_read_everything_says_so(): void
    {
        // A ten-minute window normally holds a handful of events, so the limit only applies
        // after an outage or a bulk re-sync — which is when being quiet about it is worst.
        // The window moves on either way, so what was left unread is never offered again.
        config(['premier.notifications.detector_row_limit' => 3]);

        foreach (range(1, 5) as $ignored) {
            $this->auditEntry('auth.locked_out');
        }

        $detector = new SecurityEventDetector;
        $candidates = iterator_to_array($detector->detect($this->window()));

        self::assertCount(3, $candidates);
        self::assertTrue($detector->truncated());
    }

    #[Test]
    public function a_detector_that_read_its_whole_window_reports_no_truncation(): void
    {
        config(['premier.notifications.detector_row_limit' => 3]);

        $this->auditEntry('auth.locked_out');
        $this->auditEntry('auth.2fa_disabled');

        $detector = new SecurityEventDetector;
        $candidates = iterator_to_array($detector->detect($this->window()));

        self::assertCount(2, $candidates);
        self::assertFalse($detector->truncated());
    }

    /** The same line with the invisible direction marks taken back out. */
    private function readable(string $text): string
    {
        return str_replace(["\u{2068}", "\u{2069}"], '', $text);
    }

    private function auditEntry(string $action, ?array $context = null): void
    {
        AuditLog::query()->create([
            'actor_type' => 'user',
            'actor_label' => 'Somebody',
            'action' => $action,
            'ip' => '198.51.100.7',
            'context' => $context,
            'created_at' => CarbonImmutable::now(),
        ]);
    }
}
