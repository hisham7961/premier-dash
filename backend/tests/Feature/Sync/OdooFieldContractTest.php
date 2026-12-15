<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Odoo\Fixtures\DemoDatasetGenerator;
use App\Domain\Odoo\ModelRegistry;
use App\Domain\Odoo\Support\FixtureStore;
use App\Domain\Sync\Mappers\InvoiceMapper;
use App\Domain\Sync\Mappers\PaymentMapper;
use App\Domain\Sync\Mappers\SalesOrderMapper;
use App\Domain\Sync\PostSyncPasses;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\Partner;
use App\Models\Payment;
use App\Models\SalesOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What the mappers read out of Odoo, pinned against the field names Odoo 19 actually has.
 *
 * A mapper that reads a field Odoo removed does not fail loudly. `$record['gone'] ?? false`
 * is a perfectly good boolean, and the mirror fills with confident, wrong values that no
 * test notices because the demo fixture emits the same dead field. These tests read from
 * the Odoo side of the mapper — the record shape a real 19.0 database returns — so a field
 * that no longer exists shows up as a changed answer rather than as silence.
 */
final class OdooFieldContractTest extends TestCase
{
    use RefreshDatabase;

    private OdooConnection $connection;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        [$connection] = $this->seedCompanies();

        $this->connection = $connection;
        $this->company = Company::query()->where('odoo_id', 1)->firstOrFail();
    }

    // ── ODO-01: internal transfer detection ───────────────────────────────────────────

    #[Test]
    public function odoo_19_has_no_is_internal_transfer_field_to_read(): void
    {
        // The field was removed in 18.0. Asking a 19.0 database for it is an error, so the
        // registry must not list it as the only way to tell a transfer apart.
        $wanted = ModelRegistry::allFields('account.payment');

        self::assertContains(
            'paired_internal_transfer_payment_id',
            $wanted,
            'account.payment must request the field 18.0/19.0 actually carries the transfer pairing on',
        );
    }

    #[Test]
    public function a_payment_whose_transfer_status_odoo_never_told_us_is_unknown_not_false(): void
    {
        // A deployment that exposes neither field — the integration user cannot read the
        // pairing, say — leaves the question open. Writing `false` would answer it, and the
        // answer would put the company's own cash sweeps back into collections: cycle-1
        // FIN-02, which is the whole reason the column exists.
        $row = $this->mapPayment([
            'id' => 5001,
            'name' => 'PAY/2026/0001',
            'company_id' => [1, 'First Company'],
            'payment_type' => 'inbound',
            'partner_type' => 'customer',
            'partner_id' => [8100, 'Gulf Medical Supplies'],
            'date' => '2026-06-01',
            'amount' => '125.500',
            'currency_id' => [1, 'KWD'],
            'state' => 'paid',
        ]);

        self::assertNull(
            $row['is_internal_transfer'],
            'with no field to read, the transfer status is unknown and must be stored as unknown',
        );
    }

    #[Test]
    public function odoo_19_tells_a_transfer_apart_by_its_paired_payment(): void
    {
        $plain = $this->mapPayment($this->payment19(5002, pairedWith: false));
        $transfer = $this->mapPayment($this->payment19(5003, pairedWith: [5004, 'TRF/2026-06/01']));

        self::assertFalse(
            $plain['is_internal_transfer'],
            'a 19.0 payment with no paired half is a real receipt, and that is known, not unknown',
        );
        self::assertTrue(
            $transfer['is_internal_transfer'],
            'a 19.0 payment cross referenced to its other half is an internal transfer',
        );
    }

    #[Test]
    public function the_pre_18_boolean_is_still_honoured_where_it_exists(): void
    {
        // Odoo 17 and earlier carry is_internal_transfer and no usable pairing on a draft.
        // The owner may well point this at an older database, so the old field still wins
        // when the connected database exposes it.
        $row = $this->mapPayment([
            'id' => 5005,
            'name' => 'TRF/2026/0001',
            'company_id' => [1, 'First Company'],
            'payment_type' => 'outbound',
            'partner_type' => false,
            'partner_id' => false,
            'date' => '2026-06-01',
            'amount' => '3000.000',
            'currency_id' => [1, 'KWD'],
            'state' => 'paid',
            'is_internal_transfer' => true,
        ]);

        self::assertTrue($row['is_internal_transfer']);
    }

    #[Test]
    public function a_payment_of_unknown_transfer_status_is_kept_out_of_collections(): void
    {
        // The downstream contract for null. Every collections query is
        // `where('is_internal_transfer', false)`, and in Postgres that excludes null — so an
        // unknown payment cannot inflate a collected figure. It is counted nowhere until
        // Odoo says what it is.
        $this->storePayment(6001, 'PAY/KNOWN', false);
        $this->storePayment(6002, 'PAY/UNKNOWN', null);
        $this->storePayment(6003, 'TRF/KNOWN', true);

        $collected = Payment::query()
            ->withoutCompanyScope()
            ->collections()
            ->pluck('name')
            ->all();

        self::assertSame(['PAY/KNOWN'], $collected);
    }

    #[Test]
    public function the_demo_dataset_answers_the_question_the_mapper_asks(): void
    {
        // The two halves have to move together. While the generator emitted the dead field
        // the fixture agreed with the mapper and both were wrong, and every test passed —
        // which is how this survived a cycle. So the agreement itself is what gets pinned:
        // the demo's payments are read here by the real mapper, and a demo that stopped
        // describing its own internal transfers would fail rather than go quiet.
        $path = storage_path('framework/testing/demo-'.uniqid());

        try {
            $store = new FixtureStore($path);
            (new DemoDatasetGenerator($store, months: 2))->generate();

            self::assertArrayHasKey(
                'paired_internal_transfer_payment_id',
                $store->fields('account.payment'),
                'the capability probe should see the field in demo mode too',
            );

            $statuses = [];

            foreach ($store->records('account.payment') as $record) {
                $row = app(PaymentMapper::class)->map(
                    $record,
                    $this->connection,
                    new ReferenceResolver($this->connection->id),
                );

                if ($row !== null) {
                    $statuses[] = $row['is_internal_transfer'];
                }
            }

            self::assertNotSame([], $statuses, 'the demo dataset should contain payments');
            self::assertContains(true, $statuses, 'the demo dataset describes its own internal transfers');
            self::assertContains(false, $statuses, 'and its customer receipts, which are not transfers');
            self::assertNotContains(null, $statuses, 'nothing in the demo should be of unknown status');
        } finally {
            File::deleteDirectory($path);
        }
    }

    // ── CRM-01 / ARC-03: one customer identity through both documents ─────────────────

    #[Test]
    public function an_order_from_a_child_contact_is_booked_against_the_parent_customer(): void
    {
        $this->storePartner(9000, 'Gulf Medical Group', 9000);
        $this->storePartner(9001, 'Gulf Medical Group, Purchasing', 9000);

        $row = $this->mapSalesOrder(9001);

        self::assertSame(9001, $row['partner_odoo_id'], 'the ordering contact is kept as itself');
        self::assertSame(
            9000,
            $row['commercial_partner_odoo_id'],
            'revenue belongs to the invoicing parent, not to the desk that placed the order',
        );
    }

    #[Test]
    public function an_order_and_an_invoice_for_one_customer_share_one_identity(): void
    {
        // The defect this pins: the order came through partner_id and the invoice through
        // commercial_partner_id, so one real customer appeared twice and every
        // customer-level revenue figure was split between the halves.
        $this->storePartner(9000, 'Gulf Medical Group', 9000);
        $this->storePartner(9001, 'Gulf Medical Group, Purchasing', 9000);

        $order = $this->mapSalesOrder(9001);

        $invoice = app(InvoiceMapper::class)->map([
            'id' => 7001,
            'name' => 'INV/2026/0001',
            'move_type' => 'out_invoice',
            'state' => 'posted',
            'company_id' => [1, 'First Company'],
            'partner_id' => [9001, 'Gulf Medical Group, Purchasing'],
            'commercial_partner_id' => [9000, 'Gulf Medical Group'],
            'date' => '2026-06-02',
            'invoice_date' => '2026-06-02',
            'currency_id' => [1, 'KWD'],
            'amount_total' => '100.000',
        ], $this->connection, new ReferenceResolver($this->connection->id));

        self::assertNotNull($invoice);
        self::assertSame(
            $invoice['commercial_partner_odoo_id'],
            $order['commercial_partner_odoo_id'],
            'the same customer must have the same identity whichever document you arrive through',
        );
    }

    #[Test]
    public function an_order_mirrored_before_its_contact_is_repaired_by_the_post_sync_pass(): void
    {
        // Orders already in the mirror were written against the ordering contact and will
        // not be read again until Odoo touches them, so the pass has to go back for them.
        $this->storePartner(9000, 'Gulf Medical Group', 9000);
        $this->storePartner(9001, 'Gulf Medical Group, Purchasing', 9000);

        SalesOrder::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => 7100,
            'company_id' => $this->company->id,
            'name' => 'SO-STALE',
            'state' => 'sale',
            'partner_odoo_id' => 9001,
            'commercial_partner_odoo_id' => 9001,
            'partner_name' => 'Gulf Medical Group, Purchasing',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_total' => '100.000',
            'amount_untaxed' => '100.000',
            'amount_tax' => '0.000',
            'date_order' => '2026-06-01 00:00:00',
        ]);

        (new PostSyncPasses($this->connection))->refreshDenormalisedDates();

        self::assertSame(
            9000,
            (int) SalesOrder::query()
                ->withoutCompanyScope()
                ->where('odoo_id', 7100)
                ->value('commercial_partner_odoo_id'),
        );
    }

    // ── helpers ──────────────────────────────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    private function mapPayment(array $record): array
    {
        $mapper = app(PaymentMapper::class);
        $resolver = new ReferenceResolver($this->connection->id);
        $mapper->preload([$record], $resolver);

        $row = $mapper->map($record, $this->connection, $resolver);

        self::assertNotNull($row, 'the fixture payment should map');

        return $row;
    }

    /**
     * An account.payment as Odoo 19 returns it: no is_internal_transfer, a pairing instead.
     *
     * @param  array{0:int, 1:string}|false  $pairedWith
     * @return array<string, mixed>
     */
    private function payment19(int $id, array|false $pairedWith): array
    {
        return [
            'id' => $id,
            'name' => 'PAY/2026/'.$id,
            'company_id' => [1, 'First Company'],
            'payment_type' => 'inbound',
            'partner_type' => 'customer',
            'partner_id' => [8100, 'Gulf Medical Supplies'],
            'date' => '2026-06-01',
            'amount' => '125.500',
            'currency_id' => [1, 'KWD'],
            'state' => 'paid',
            'paired_internal_transfer_payment_id' => $pairedWith,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapSalesOrder(int $partnerOdooId): array
    {
        $record = [
            'id' => 7000 + $partnerOdooId,
            'name' => 'SO/2026/0001',
            'company_id' => [1, 'First Company'],
            'partner_id' => [$partnerOdooId, 'Gulf Medical Group, Purchasing'],
            'date_order' => '2026-06-01 09:00:00',
            'state' => 'sale',
            'currency_id' => [1, 'KWD'],
            'amount_total' => '100.000',
            'amount_untaxed' => '100.000',
            'amount_tax' => '0.000',
        ];

        $mapper = app(SalesOrderMapper::class);
        $resolver = new ReferenceResolver($this->connection->id);
        $mapper->preload([$record], $resolver);

        $row = $mapper->map($record, $this->connection, $resolver);

        self::assertNotNull($row, 'the fixture order should map');

        return $row;
    }

    private function storePartner(int $odooId, string $name, int $commercialOdooId): void
    {
        Partner::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => $odooId,
            'company_id' => $this->company->id,
            'commercial_partner_odoo_id' => $commercialOdooId,
            'parent_odoo_id' => $commercialOdooId === $odooId ? null : $commercialOdooId,
            'name' => $name,
            'display_name' => $name,
            'is_company' => $commercialOdooId === $odooId,
            'is_customer' => true,
            'is_supplier' => false,
            'customer_rank' => 1,
            'supplier_rank' => 0,
            'active' => true,
        ]);
    }

    private function storePayment(int $odooId, string $name, ?bool $transfer): void
    {
        DB::table('payments')->insert([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => $odooId,
            'company_id' => $this->company->id,
            'name' => $name,
            'payment_type' => 'inbound',
            'partner_type' => 'customer',
            'partner_odoo_id' => 8100,
            'partner_name' => 'Gulf Medical Supplies',
            'state' => 'paid',
            'date' => '2026-06-01',
            'amount' => '125.500',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'journal_type' => 'bank',
            'is_internal_transfer' => $transfer,
            'is_reconciled' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
