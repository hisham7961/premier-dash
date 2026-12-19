<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Reporting\Definition\StatusLabels;
use App\Models\AccountingEntry;
use App\Models\AccountingEntryLine;
use App\Models\OdooConnection;
use App\Models\Partner;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Access\PartnerIdentityIsolationTest;
use Tests\Support\Ledger;
use Tests\TestCase;

/**
 * One definition of a collection, wherever the question is asked.
 *
 * `Payment::scopeCollections` is the house rule and has been since cycle 1: settled, external,
 * inbound, **and from a customer**. The V2 engine restated four of those five conditions and
 * dropped the fifth, so a supplier refund arriving in the bank — an inbound payment with
 * `partner_type = 'supplier'` — was money collected on the Statistics Centre, in the Explorer, in
 * the Reports Centre and to the AI, and was not money collected on the finance screen that reads
 * the model scope. The same gap swept in rows Odoo left unclassified.
 *
 * §8 forbids a second financial calculation per screen and §59 forbids duplicate financial
 * calculation engines outright. The test that matters is therefore not "does the engine exclude a
 * supplier refund" on its own but the agreement: over one body of payments, the engine and the
 * model's own scope must return the same figure.
 *
 * The second half of the file is about which partner a collection belongs to. Every other fact
 * source keys the customer dimension on `coalesce(commercial_partner_odoo_id, partner_odoo_id)` —
 * the invoicing parent, so a company that orders through three site contacts is one customer.
 * Payments keyed on the bare contact, so the same company appeared once per contact and its
 * collections were split between those rows.
 */
final class CollectionsDefinitionTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private User $user;

    private QueryEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;

        $this->user = $this->userWithEverything([$this->companyId]);
        $this->engine = app(QueryEngine::class);
    }

    // ─── One definition ───────────────────────────────────────────────────────────────────

    /**
     * A supplier sending money back is not a customer paying.
     *
     * An overpaid supplier refunding the difference raises an inbound `account.payment` with
     * `partner_type = 'supplier'`. It is real money arriving, and it is not a collection: it is a
     * purchase being partly unwound. Counting it inflates collections and, with it, the collection
     * rate — the ratio an owner reads to decide whether to chase anyone.
     */
    #[Test]
    public function a_supplier_refund_is_not_a_collection(): void
    {
        $this->payment(7001, 'customer', '82.500');
        $this->payment(7002, 'supplier', '20.000');

        self::assertSame('82.500', $this->collections());
    }

    /**
     * Odoo leaves `partner_type` empty on a payment raised outside the sales or purchase flow.
     *
     * The house rule asks for `customer` and therefore drops those rows. It is the right answer
     * for the same reason the rest of this project refuses a figure it cannot stand behind: an
     * unclassified payment is not evidence of a customer collection, and counting it would make
     * the figure depend on how the row happened to be created.
     */
    #[Test]
    public function a_payment_odoo_left_unclassified_is_not_a_collection(): void
    {
        $this->payment(7003, 'customer', '82.500');
        $this->payment(7004, null, '15.000');

        self::assertSame('82.500', $this->collections());
    }

    /**
     * The agreement itself, which is the finding.
     *
     * Four kinds of inbound money, only one of which is a collection, plus an outbound payment and
     * an internal transfer for company. Whatever the figure is, both engines must say it.
     */
    #[Test]
    public function the_engine_and_the_model_scope_agree_over_the_same_payments(): void
    {
        $this->payment(7010, 'customer', '82.500');
        $this->payment(7011, 'supplier', '20.000');
        $this->payment(7012, null, '15.000');
        $this->payment(7013, 'customer', '10.000', type: 'outbound');
        $this->payment(7014, 'customer', '500.000', internal: true);
        $this->payment(7015, 'customer', '7.250', state: 'draft');

        // The company scope is resolved per request, so outside one it admits nothing; the
        // comparison supplies the same company and window the engine was given instead.
        $scope = Payment::query()->withoutCompanyScope()->collections()
            ->where('company_id', $this->companyId)
            ->whereBetween('date', ['2026-05-01', '2026-05-31'])
            ->sum('amount');

        self::assertSame('82.500', $this->collections());
        self::assertSame('82.500', number_format((float) $scope, 3, '.', ''));
    }

    /**
     * The count travels with the sum.
     *
     * `payment_count` and `average_payment` read the same fact source, so a filter added for the
     * money and not for the count would leave the engine disagreeing with itself — three payments
     * averaging one payment's worth.
     */
    #[Test]
    public function the_payment_count_counts_the_same_payments_as_the_sum(): void
    {
        $this->payment(7020, 'customer', '82.500');
        $this->payment(7021, 'supplier', '20.000');
        $this->payment(7022, null, '15.000');

        self::assertSame('1', $this->metric('payment_count'));
    }

    /**
     * The third surface, and the one the title of this file has always promised.
     *
     * Agreement between `Payment::scopeCollections()` and the engine is two readings of one
     * table. The figure an owner actually reads on the finance screen is a third,
     * `FinanceMetrics::collections()`, computed from the ledger — and `MetricRegistry`'s
     * `collections` tells the reader in so many words that "the dashboard answers the same
     * question from the ledger instead, under 'Cash collected (books)'". Nothing tested that
     * sentence, and it was false: the ledger figure counted every liquidity debit whose move had
     * any non-liquidity counterpart, so over the facts below it answered 51,000.000 against the
     * register's 1,000.000 — the whole drawdown of difference, under the same word.
     *
     * One body of facts: a customer pays 1,000, recorded both as an `account.payment` and as the
     * journal entry that payment posts; and the business draws 50,000 on its facility, which is
     * a journal entry and no customer's money. Whatever the figure is, all three must say it.
     */
    #[Test]
    public function the_ledger_and_the_payment_register_agree_on_one_body_of_facts(): void
    {
        $this->payment(7070, 'customer', '1000.000');

        // The same receipt as Odoo posts it: bank debited, the receivable it settles credited.
        $this->entry(9700, '2026-05-12', [
            ['bank', 'asset_cash', '1000', '0', 'bank'],
            ['recv', 'asset_receivable', '0', '1000', 'bank'],
        ]);

        // A drawdown on the overdraft facility. Money arriving, nobody's debt settled.
        $this->entry(9701, '2026-05-12', [
            ['bank', 'asset_cash', '50000', '0', 'bank'],
            ['loan', 'liability_non_current', '0', '50000', 'bank'],
        ]);

        $scope = Payment::query()->withoutCompanyScope()->collections()
            ->where('company_id', $this->companyId)
            ->whereBetween('date', ['2026-05-01', '2026-05-31'])
            ->sum('amount');

        $ledger = app(FinanceMetrics::class)->collections($this->context());

        self::assertSame('1000.000', $this->collections(), 'the engine');
        self::assertSame('1000.000', number_format((float) $scope, 3, '.', ''), 'the model scope');
        self::assertTrue($ledger->isAvailable(), 'the ledger figure: '.(string) $ledger->reason);
        self::assertSame('1000.000', $ledger->money()->toResponseString(), 'the ledger');
    }

    // ─── Which customer a collection belongs to ───────────────────────────────────────────

    /**
     * One company ordering through two site contacts is one customer.
     *
     * The contacts are `res.partner` rows in their own right and a payment can be booked against
     * either. Keyed on the contact, Al Rayan Trading appeared twice in a collections breakdown
     * with its money divided between the two rows — and ranked below a single-contact customer
     * that collected less in total.
     */
    #[Test]
    public function two_contacts_of_one_company_are_one_row_in_a_collections_breakdown(): void
    {
        $this->partner(900, 'Al Rayan Trading', commercialParent: null);
        $this->partner(901, 'Al Rayan Trading — Salmiya branch', commercialParent: 900);
        $this->partner(902, 'Al Rayan Trading — Shuwaikh branch', commercialParent: 900);

        $this->payment(7030, 'customer', '60.000', partnerOdooId: 901);
        $this->payment(7031, 'customer', '40.000', partnerOdooId: 902);

        $rows = $this->byCustomer();

        self::assertCount(1, $rows, 'one company, one row');
        self::assertSame('100.000', (string) $rows[0]->metrics['collections']->decimal());
    }

    /**
     * A payment booked against the company itself joins its own contacts' payments.
     *
     * `partners.commercial_partner_odoo_id` on a parent row points at the parent, so the key has
     * to fall back to the partner's own id rather than assume a parent is always recorded.
     */
    #[Test]
    public function a_payment_against_the_company_itself_joins_its_contacts(): void
    {
        $this->partner(900, 'Al Rayan Trading', commercialParent: null);
        $this->partner(901, 'Al Rayan Trading — Salmiya branch', commercialParent: 900);

        $this->payment(7040, 'customer', '60.000', partnerOdooId: 900);
        $this->payment(7041, 'customer', '40.000', partnerOdooId: 901);

        $rows = $this->byCustomer();

        self::assertCount(1, $rows);
        self::assertSame('100.000', (string) $rows[0]->metrics['collections']->decimal());

        // And the row carries the company's name, not the branch's. Keyed on the parent and
        // labelled from whichever contact the grouping saw first, this row held Al Rayan's whole
        // collections under the name of one of its branches.
        self::assertSame('Al Rayan Trading', $rows[0]->labels['customer']);
    }

    /**
     * A partner the mirror has never seen still has to be answerable for.
     *
     * The join is a left join precisely so a payment against a partner row that has not synced yet
     * keeps its figure rather than vanishing from the breakdown.
     */
    #[Test]
    public function a_payment_against_an_unknown_partner_keeps_its_own_row(): void
    {
        $this->payment(7050, 'customer', '25.000', partnerOdooId: 999);

        $rows = $this->byCustomer();

        self::assertCount(1, $rows);
        self::assertSame('25.000', (string) $rows[0]->metrics['collections']->decimal());
    }

    /**
     * An Odoo id means nothing outside the database that issued it.
     *
     * A second connection is an ordinary state of this product, not a hypothetical. The admin
     * connection manager (`OdooConnectionController`) creates them, the test harness seeds two
     * (`TestCase::seedTwoConnections()`), and the performance benchmark this platform publishes
     * its own numbers from runs on two. The docblock here used to assert the opposite — "nothing
     * in the product creates a second connection today, so no figure on the owner's screen is
     * wrong for want of this" — and that premise is what let the cross-account grouping defect be
     * filed as theoretical through a review round and two audits. It is deleted rather than
     * softened: a false premise in a comment is an argument the next omission will use.
     *
     * The failure mode is silent and severe: two unrelated partners sharing an id read as one
     * counterparty, and one company's collections are attributed to another's customer. This case
     * covers the JOIN. The GROUPING KEY beside it is covered by
     * {@see CrossConnectionGroupIdentityTest} and
     * {@see PartnerIdentityIsolationTest}, which is the half that was in
     * fact wrong — the join carried `odoo_connection_id` and the key did not.
     */
    #[Test]
    public function a_partner_from_another_odoo_database_does_not_capture_the_join(): void
    {
        $this->partner(901, 'Al Rayan Trading — Salmiya branch', commercialParent: 900);

        $other = OdooConnection::query()->create([
            'name' => 'Second database', 'base_url' => 'https://second.odoo.com', 'provider' => 'mock',
            'is_active' => true, 'timeout_seconds' => 30, 'max_concurrency' => 2, 'max_retries' => 1,
            'page_size' => 100, 'circuit_state' => 'closed', 'consecutive_failures' => 0,
            'health_state' => 'unknown',
        ]);

        // The same Odoo id in the other database, belonging to somebody else entirely.
        Partner::query()->create([
            'odoo_connection_id' => $other->id, 'odoo_id' => 901, 'company_id' => null,
            'name' => 'An unrelated business', 'display_name' => 'An unrelated business',
            'is_company' => true, 'commercial_partner_odoo_id' => 55_555, 'is_customer' => true,
            'is_supplier' => false, 'active' => true, 'synced_at' => now(),
        ]);

        $this->payment(7060, 'customer', '30.000', partnerOdooId: 901);

        $rows = $this->byCustomer();

        self::assertCount(1, $rows);
        // The group key is the counterparty identity — the account and the commercial partner —
        // not the commercial partner's Odoo id. Asserted on the bare id this could not fail on a
        // cross-account merge: the merged row carried the same id as the correct one.
        self::assertSame($this->connectionId.':900', (string) $rows[0]->keys['customer']);
        self::assertSame('Al Rayan Trading — Salmiya branch', $rows[0]->labels['customer']);
    }

    /**
     * Every state that counts as settled is a state this platform can render.
     *
     * `SETTLED_STATES` carried `reconciled`, from a pre-14 `account.payment` series, and
     * `StatusLabels::PAYMENT_STATUS` — the whole of this platform's payment vocabulary — has
     * never contained it. A payment arriving in that state would have been counted as money
     * that moved and then rendered with no label at all.
     *
     * No figure was ever wrong, because a value Odoo never sends matches no row in a
     * `whereIn`. The cost was a reader who could not tell which Odoo series contributes which
     * value, and the invitation to write `reconciled`-specific logic for a state that never
     * arrives. This is the part of that which is decidable from the tree: the two lists agree.
     */
    #[Test]
    public function every_settled_state_has_a_label_in_this_platforms_vocabulary(): void
    {
        $vocabulary = StatusLabels::sets()[StatusLabels::PAYMENT_STATUS];

        // Not vacuous: the set has to be a set of payment states, or every value would "pass".
        self::assertArrayHasKey('posted', $vocabulary);
        self::assertArrayHasKey('draft', $vocabulary);

        $unlabelled = array_values(array_diff(Payment::SETTLED_STATES, array_keys($vocabulary)));

        self::assertSame(
            [],
            $unlabelled,
            'Payment::SETTLED_STATES counts these as settled and StatusLabels::PAYMENT_STATUS '
            .'cannot render them: '.implode(', ', $unlabelled),
        );
    }

    /**
     * The large-payment detector asks the same question as every KPI built on `scopeSettled`.
     *
     * It used to hold its own copy of the list — the same three values, which was this list
     * minus `reconciled` — so the detector and the figures would have disagreed the moment
     * either moved. The duplicate is gone; this is what keeps it gone.
     */
    #[Test]
    public function the_large_payment_detector_reads_the_shared_definition(): void
    {
        $source = (string) file_get_contents(
            base_path('app/Domain/Notifications/Detectors/LargePaymentDetector.php'),
        );

        self::assertStringContainsString('Payment::SETTLED_STATES', $source);
        self::assertStringNotContainsString("'paid', 'in_process', 'posted'", $source);
    }

    // ─── Fixtures ─────────────────────────────────────────────────────────────────────────

    private function context(): MetricContext
    {
        return MetricContext::from(
            app(CompanyContext::class)->resolve($this->user, [$this->companyId]),
            DateRange::of('2026-05-01', '2026-05-31'),
            'KWD',
        );
    }

    private function collections(): string
    {
        return $this->metric('collections');
    }

    private function metric(string $id): string
    {
        $context = $this->context();

        $result = $this->engine->run(
            AnalyticsQuery::fromArray(['metrics' => [$id]], $this->user, $context->range),
            $context,
        );

        $metric = $result->totals[$id];

        self::assertTrue($metric->isAvailable(), "{$id} came back unavailable: ".(string) $metric->reason);

        return (string) $metric->decimal();
    }

    /** @return list<ResultRow> */
    private function byCustomer(): array
    {
        $context = $this->context();

        $result = $this->engine->run(
            AnalyticsQuery::fromArray(
                ['metrics' => ['collections'], 'dimensions' => ['customer']],
                $this->user,
                $context->range,
            ),
            $context,
        );

        return is_array($result->rows) ? $result->rows : iterator_to_array($result->rows);
    }

    private function partner(int $odooId, string $name, ?int $commercialParent): void
    {
        Partner::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'name' => $name,
            'display_name' => $name,
            'is_company' => $commercialParent === null,
            'commercial_partner_odoo_id' => $commercialParent ?? $odooId,
            'is_customer' => true,
            'is_supplier' => false,
            'active' => true,
            'synced_at' => now(),
        ]);
    }

    /**
     * A posted journal entry, in the shape the ledger figures read.
     *
     * @param  list<array{0: string, 1: string, 2: string, 3: string, 4?: string}>  $lines
     */
    private function entry(int $odooId, string $date, array $lines): void
    {
        $entry = AccountingEntry::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'name' => 'JE-'.$odooId,
            'date' => $date,
            'state' => 'posted',
            'move_type' => 'entry',
            'amount_total_signed' => '0',
            'currency_code' => 'KWD',
        ]);

        foreach ($lines as $index => [$label, $accountType, $debit, $credit]) {
            AccountingEntryLine::query()->create([
                'odoo_connection_id' => $this->connectionId,
                'odoo_id' => $odooId * 100 + $index,
                'company_id' => $this->companyId,
                'move_odoo_id' => $odooId,
                'accounting_entry_id' => $entry->id,
                'move_name' => $entry->name,
                'move_type' => 'entry',
                'move_state' => 'posted',
                'account_code' => strtoupper($label),
                'account_type' => $accountType,
                'internal_group' => str_starts_with($accountType, 'asset') ? 'asset' : 'liability',
                'journal_type' => $lines[$index][4] ?? 'general',
                'date' => $date,
                'name' => $label,
                'debit' => $debit,
                'credit' => $credit,
                'balance' => Ledger::balance($debit, $credit),
                'currency_code' => 'KWD',
                'company_currency_code' => 'KWD',
                'amount_residual' => '0',
                'reconciled' => false,
            ]);
        }
    }

    private function payment(
        int $odooId,
        ?string $partnerType,
        string $amount,
        string $type = 'inbound',
        bool $internal = false,
        string $state = 'paid',
        int $partnerOdooId = 500,
    ): void {
        Payment::query()->create([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'company_id' => $this->companyId,
            'name' => 'PAY/'.$odooId,
            'payment_type' => $type,
            'partner_type' => $partnerType,
            'partner_odoo_id' => $partnerOdooId,
            'partner_name' => 'Partner '.$partnerOdooId,
            'state' => $state,
            'date' => '2026-05-12',
            'amount' => $amount,
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'is_internal_transfer' => $internal,
            'synced_at' => now(),
        ]);
    }
}
