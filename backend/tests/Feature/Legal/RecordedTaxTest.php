<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Closing\ClosingScope;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxPosition;
use App\Domain\Reporting\Statements\RecordedTax;
use App\Models\AccountingEntryLine;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\KeepsBooks;
use Tests\Support\NothingSoldBefore;
use Tests\TestCase;

/**
 * The tax a set of books recorded for a period, beside the tax the approved rules work out to.
 *
 * Two answers to two questions. The figures here are small enough to add up by hand, which is the
 * point: a statement to a tax authority starts from them.
 */
final class RecordedTaxTest extends TestCase
{
    use BuildsAnApprovedRule;
    use KeepsBooks;
    use RefreshDatabase;

    private const FROM = '2026-11-01';

    private const TO = '2026-11-30';

    private Company $company;

    private Company $other;

    private Jurisdiction $jurisdiction;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company, $this->other] = $this->seedCompanies();
        $this->owner = $this->userWith([], [], true);
        $this->contextFor($this->owner);

        $this->jurisdiction = Jurisdiction::query()->create([
            'code' => 'KW', 'level' => 'country', 'country_code' => 'KW', 'name' => 'Kuwait', 'name_ar' => 'الكويت',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);

        $this->openBook($this->company);
        $this->booksRead($this->company, '2026-12-09 22:00:00');

        // Sold 1,000 and took 100 back; bought 300. Tax at five in every hundred throughout.
        $this->document($this->company, '2026-11-05', '1000.000', '50.000', name: 'INV/1');
        $this->document($this->company, '2026-11-20', '100.000', '5.000', 'out_refund');
        $this->document($this->company, '2026-11-12', '300.000', '15.000', 'in_invoice');
        // Not this month, and not this month's.
        $this->document($this->company, '2026-10-05', '200.000', '10.000');
    }

    #[Test]
    public function each_figure_is_what_the_books_say_it_is(): void
    {
        $figures = $this->recorded()['figures'];

        self::assertSame('45.000', self::shown($figures['charged']));
        self::assertSame('15.000', self::shown($figures['recoverable']));

        // Everything ever charged less everything ever recoverable, October included: 55 - 15.
        self::assertSame('40.000', self::shown($figures['outstanding']));

        // Nothing has been paid, by a customer or to the authority, and the books say so.
        self::assertSame(Metric::ESTIMATED, $figures['collected']->state);
        self::assertSame('0.000', self::shown($figures['collected']));
        self::assertSame('0.000', self::shown($figures['paid']));
    }

    /** Half an invoice paid is half of its tax collected. That is a share, and it says so. */
    #[Test]
    public function tax_is_collected_as_far_as_the_invoice_has_been_paid(): void
    {
        $this->receive('INV/1', '525.000', '2026-11-18');
        // Paid after the month ended, so it is not the month's.
        $this->receive('INV/1', '105.000', '2026-12-02');

        $collected = $this->recorded()['figures']['collected'];

        self::assertSame(Metric::ESTIMATED, $collected->state);
        self::assertSame('25.000', self::shown($collected));

        $wire = $collected->jsonSerialize();
        self::assertStringContainsString('share', $wire['basis']);
        self::assertStringContainsString('بقدر ما سُدِّد', $wire['basis_ar']);
    }

    /**
     * Odoo says an invoice charged tax and the lines saying how much never arrived. The rest of the
     * month's tax is a figure, and printing it as the month's would be a false one.
     */
    #[Test]
    public function a_document_whose_tax_lines_never_arrived_is_a_gap_and_not_a_nought(): void
    {
        DB::table('invoice_taxes')->where('company_id', $this->company->id)->where('tax_amount', '50')->delete();
        $figures = $this->recorded()['figures'];

        foreach (['charged', 'collected'] as $name) {
            self::assertSame(Unavailable::TAX_LINES_NOT_MIRRORED, $figures[$name]->reason, $name);
            self::assertNull(self::shown($figures[$name]), $name);
        }

        // Only the customers' side has the gap.
        self::assertSame('15.000', self::shown($figures['recoverable']));
    }

    #[Test]
    public function what_was_paid_to_the_authority_is_read_from_the_tax_accounts(): void
    {
        $this->journalEntry($this->company, '2026-11-15', [['2200', '10', '0'], ['1010', '0', '10']], 'bank', 'TAX/OCT');

        $figures = $this->recorded()['figures'];

        self::assertSame('10.000', self::shown($figures['paid']));
        self::assertSame('30.000', self::shown($figures['outstanding']));
    }

    /**
     * A closing entry moved the tax to another account first, and the payment went from there. What
     * was paid cannot be read off the tax accounts any more, and nought would be a false return.
     */
    #[Test]
    public function an_entry_that_hides_the_payment_makes_it_unknown_and_not_nought(): void
    {
        $this->journalEntry($this->company, '2026-10-31', [['2200', '10', '0'], ['2500', '0', '10']], name: 'TAXCLOSE/1');

        $paid = $this->recorded()['figures']['paid'];

        self::assertSame(Metric::UNAVAILABLE, $paid->state);
        self::assertSame(Unavailable::DATA_NOT_AVAILABLE, $paid->reason);
        self::assertStringContainsString('1', (string) $paid->jsonSerialize()['detail_ar']);
    }

    #[Test]
    public function a_month_before_the_books_begin_is_unknown_in_every_figure(): void
    {
        $this->booksRead($this->company, '2026-12-09 22:00:00', '2026-11-10');

        foreach ($this->recorded()['figures'] as $name => $figure) {
            self::assertSame(Metric::UNAVAILABLE, $figure->state, $name);
            self::assertSame(Unavailable::BEFORE_COVERAGE, $figure->reason, $name);
        }
    }

    #[Test]
    public function books_nobody_has_read_have_no_tax_figures_at_all(): void
    {
        SyncCheckpoint::query()->delete();

        foreach (app(RecordedTax::class)->of($this->other, self::FROM, self::TO)['figures'] as $name => $figure) {
            self::assertSame(Unavailable::NEVER_SYNCED, $figure->reason, $name);
        }
    }

    /** The accounts are the ones the documents' own tax was posted to, and nobody else's. */
    #[Test]
    public function the_accounts_come_from_the_documents_and_stay_inside_the_company(): void
    {
        $this->openBook($this->other);
        $this->booksRead($this->other, '2026-12-09 22:00:00');
        $this->document($this->other, '2026-11-05', '4000.00', '200.00');

        $recorded = $this->recorded();

        self::assertSame(['1700', '2200'], array_column($recorded['accounts'], 'code'));
        self::assertSame('45.000', self::shown($recorded['figures']['charged']));
    }

    // ── Beside the rules ──────────────────────────────────────────────────────────────

    /** One number, two readers of it. They must not be able to disagree. */
    #[Test]
    public function the_books_side_agrees_with_the_tax_position_of_the_entity(): void
    {
        $entity = $this->entity();
        $position = (new TaxPosition)->for($entity, self::FROM, self::TO, new TaxDisclosure(true, true));

        self::assertSame(
            self::shown($position['figures']['tax_collected']),
            self::shown($this->recorded()['figures']['charged']),
        );
    }

    #[Test]
    public function recorded_and_worked_out_are_two_figures_and_their_difference_is_a_third(): void
    {
        $this->entity();
        // Four in a hundred, where the books charged five.
        $version = $this->approvedRule($this->jurisdiction, RuleOutcome::RATE, ['rate' => '4', 'unit' => 'percent'], key: 'vat.standard', packCode: 'FIX.vat');

        $data = $this->taxOf($this->november(), $this->owner);

        self::assertSame('45.000', $data['recorded']['charged']['value']);
        self::assertSame('36.000', $data['modelled']['output_tax']['value']);
        self::assertSame('-9.000', $data['difference']['output_tax']['value']);
        self::assertSame([(int) $version->id], array_column($data['basis']['rates_in_force'], 'rule_version_id'));

        // No key appears on both sides, so nothing can read one as the other.
        self::assertSame([], array_intersect(array_keys($data['recorded']), array_keys($data['modelled'])));
        self::assertArrayNotHasKey('total', $data);
    }

    #[Test]
    public function books_that_belong_to_no_legal_entity_have_nothing_to_be_measured_against(): void
    {
        $data = $this->taxOf($this->november(), $this->owner);

        self::assertNull($data['legal_entity']);
        self::assertSame('45.000', $data['recorded']['charged']['value']);
        self::assertSame('unavailable', $data['modelled']['output_tax']['state']);
        self::assertStringContainsString('not linked to a legal entity', $data['modelled']['output_tax']['detail']);
        self::assertSame($data['modelled']['output_tax'], $data['difference']['output_tax']);
    }

    #[Test]
    public function a_reader_without_the_tax_grant_is_told_so_and_given_no_accounts(): void
    {
        $this->entity();
        $period = $this->november();
        $reader = $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW], [(int) $this->company->id]);

        $data = $this->taxOf($period, $reader);

        foreach ($data['recorded'] as $name => $figure) {
            self::assertNull($figure['value'], $name);
            self::assertSame(Unavailable::NOT_PERMITTED, $figure['reason'], $name);
        }

        self::assertSame([], $data['recorded_accounts']);
        self::assertStringNotContainsString('45.000', (string) json_encode($data));
    }

    #[Test]
    public function bank_and_cash_say_whose_figure_it_is_and_what_nobody_can_say(): void
    {
        $this->journalEntry($this->company, '2026-11-02', [['1010', '900', '0'], ['3000', '0', '900']], 'bank');
        $period = $this->november();

        $data = $this->actingAs($this->owner)->getJson('/api/v1/legal/closing/periods/'.$period.'/bank-and-cash')->assertOk()->json('data');

        // The cash box nobody used is there too, with the nought the ledger really holds.
        self::assertSame(['BNK1' => '900.000', 'CSH1' => '0.000'], array_column(array_map(
            static fn (array $row): array => ['code' => $row['code'], 'balance' => $row['recorded_balance']['value']],
            $data['journals'],
        ), 'balance', 'code'));

        foreach ($data['journals'] as $journal) {
            // The word for it is the ledger's. No key says a bank confirmed anything.
            self::assertArrayNotHasKey('statement_balance', $journal);
        }

        // What the bank says stands apart, and here nobody read a statement, which is said.
        self::assertSame(['unavailable', []], [$data['statements']['state'], $data['statements']['rows']]);
        self::assertNotSame('', trim((string) $data['statements']['reason']));
        self::assertStringContainsString('not bank statement balances', $data['what_this_is']['en']);

        $blind = $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW], [(int) $this->company->id]);
        $withheld = $this->actingAs($blind)->getJson('/api/v1/legal/closing/periods/'.$period.'/bank-and-cash')->assertOk()->json('data');

        self::assertSame(Unavailable::NOT_PERMITTED, $withheld['reason_code']);
        self::assertSame([], $withheld['journals']);
        self::assertNull($withheld['statements']);
        self::assertNotSame('', $withheld['reason_ar']);
    }

    #[Test]
    public function another_companys_period_answers_neither(): void
    {
        $period = $this->november();
        $stranger = $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE, Permissions::FINANCE_VIEW_BANK_BALANCES,
        ], [(int) $this->other->id]);

        $this->actingAs($stranger)->getJson('/api/v1/legal/closing/periods/'.$period.'/tax')->assertNotFound();
        $this->actingAs($stranger)->getJson('/api/v1/legal/closing/periods/'.$period.'/bank-and-cash')->assertNotFound();
    }

    // ── Fixtures ──────────────────────────────────────────────────────────────────────

    /** The figure as a reader is given it, in the currency's own places. */
    private static function shown(Metric $figure): ?string
    {
        return $figure->jsonSerialize()['value'];
    }

    /** @return array<string, mixed> */
    private function recorded(): array
    {
        $this->contextFor($this->owner);

        return app(RecordedTax::class)->of($this->company, self::FROM, self::TO);
    }

    private function november(): int
    {
        return (int) $this->actingAs($this->owner)->postJson('/api/v1/legal/closing/periods', [
            'company_id' => $this->company->id, 'scope' => ClosingScope::MONTH, 'as_of' => '2026-11-15',
        ])->assertCreated()->json('data.id');
    }

    /** @return array<string, mixed> */
    private function taxOf(int $period, User $reader): array
    {
        return $this->actingAs($reader)->getJson('/api/v1/legal/closing/periods/'.$period.'/tax')->assertOk()->json('data');
    }

    /** A customer pays part of an invoice, and Odoo matches the receipt to it. */
    private function receive(string $invoice, string $amount, string $on): void
    {
        $document = Invoice::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('name', $invoice)->sole();
        $move = $this->journalEntry($this->company, $on, [['1010', $amount, '0'], ['1100', '0', $amount]], 'bank');

        $lines = static fn (int $moveId): AccountingEntryLine => AccountingEntryLine::query()->withoutGlobalScopes()
            ->where('move_odoo_id', $moveId)->where('account_code', '1100')->sole();
        $debit = $lines((int) $document->odoo_id);
        $credit = $lines($move);

        DB::table('accounting_reconciliations')->insert([
            'odoo_connection_id' => $this->company->odoo_connection_id,
            'odoo_id' => ++$this->bookOdooId,
            'company_id' => $this->company->id,
            'debit_move_line_odoo_id' => $debit->odoo_id,
            'credit_move_line_odoo_id' => $credit->odoo_id,
            'amount' => $amount,
            'max_date' => $on,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function entity(): LegalEntity
    {
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Recorded Tax Fixture WLL', 'country_code' => 'KW',
            'jurisdiction_id' => $this->jurisdiction->id, 'functional_currency' => 'KWD',
        ]);

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'company_id' => $this->company->id,
            'odoo_connection_id' => $this->company->odoo_connection_id, 'link_state' => LegalEntityCompany::VERIFIED,
            'verified_by' => $this->owner->id, 'verified_at' => now(),
        ]);
        NothingSoldBefore::of((int) $entity->id);

        $this->contextFor($this->owner);

        return $entity;
    }
}
