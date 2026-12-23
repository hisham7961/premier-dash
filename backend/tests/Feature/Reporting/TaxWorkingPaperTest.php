<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Reporting\Statements\TaxWorkingPaper;
use App\Models\AccountingEntryLine;
use App\Models\Company;
use App\Models\CurrencyRate;
use App\Models\Invoice;
use App\Models\InvoiceTax;
use App\Models\SyncCheckpoint;
use App\Models\Tax;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsBooks;
use Tests\TestCase;

/**
 * The paper a reviewer checks a period's tax with: which entries, at which rate, in which currency.
 */
final class TaxWorkingPaperTest extends TestCase
{
    use KeepsBooks;
    use RefreshDatabase;

    private const FROM = '2026-11-01';

    private const TO = '2026-11-30';

    private Company $company;

    private Company $other;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company, $this->other] = $this->seedCompanies();
        $this->owner = $this->userWith([], [(int) $this->company->id], true);
        $this->contextFor($this->owner, [(int) $this->company->id]);

        $this->openBook($this->company);
        $this->booksRead($this->company, '2026-12-09 22:00:00');

        // At home: 1,000 at five percent, 40,000 at zero, a return, and a purchase.
        $this->taxed('2026-11-03', '1000.000', '50.000', 'Fixture 5%', '5.0000');
        $this->taxed('2026-11-05', '40000.000', '0.001', 'Fixture nil', '0.0000');
        $this->taxed('2026-11-09', '200.000', '10.000', 'Fixture 5%', '5.0000', 'out_refund');
        $this->taxed('2026-11-12', '300.000', '15.000', 'Fixture 5%', '5.0000', 'in_invoice');

        // And one priced in another currency, on two days with one rate between them.
        $this->rate('USD', '2026-11-14', '0.308');
        $this->rate('USD', '2026-11-20', '0.310');
        $this->foreign('2026-11-15', '100', '5', '30.700', '1.535');
        $this->foreign('2026-11-16', '200', '10', '61.600', '3.080');
        $this->foreign('2026-11-21', '100', '5', '31.000', '1.550');

        // Not November's, not posted, and no longer in Odoo.
        $this->taxed('2026-12-01', '9000.000', '450.000', 'Fixture 5%', '5.0000');
        $this->document($this->company, '2026-11-18', '777.000', '38.850', state: 'draft');
        $gone = $this->taxed('2026-11-19', '600.000', '30.000', 'Fixture 5%', '5.0000');
        $gone->update(['removed_at' => now()]);
        Invoice::query()->withoutGlobalScopes()->whereKey($gone->invoice_id)->update(['removed_at' => now()]);
    }

    /** Which figures, by what and over what are declared, and declared figures are what it holds. */
    #[Test]
    public function every_figure_in_it_is_a_declared_one(): void
    {
        $paper = $this->paper();

        self::assertSame(TaxWorkingPaper::METRICS, $paper['declared']['metrics']);
        self::assertSame(['tax', 'tax_direction'], $paper['declared']['dimensions']);
        self::assertNull($paper['declared']['grain'], 'the whole period, in one bucket');
        self::assertEqualsCanonicalizing(TaxWorkingPaper::METRICS, array_keys($paper['totals']));

        foreach ($paper['declared']['metrics'] as $metric) {
            self::assertTrue(MetricRegistry::has($metric), $metric);
        }

        foreach ($paper['declared']['dimensions'] as $dimension) {
            self::assertTrue(DimensionRegistry::has($dimension), $dimension);
        }
    }

    #[Test]
    public function a_line_names_the_entries_behind_it(): void
    {
        $line = $this->line('Fixture 5%', 'collected', 'KWD');

        self::assertSame('5%', $line['recorded_rate']);
        self::assertSame('800.000', $line['base']->jsonSerialize()['value'], 'the return is taken off');
        self::assertSame('40.000', $line['amount']->jsonSerialize()['value']);
        self::assertCount(2, $line['records']);

        // Each one is a posted line of the ledger, in this company, on an account that holds tax.
        foreach ($line['records'] as $id) {
            $entry = AccountingEntryLine::query()->where('odoo_id', $id)->sole();
            self::assertSame((int) $this->company->id, (int) $entry->company_id);
            self::assertSame('2200', $entry->account_code);
        }
    }

    /** The rate stated is the one every other figure on the platform is converted at. */
    #[Test]
    public function the_exchange_rate_stated_is_the_converters_own(): void
    {
        $lines = array_values(array_filter($this->paper()['lines'], static fn (array $line): bool => $line['document_currency'] === 'USD'));

        // Two days at one rate are one line, and the day at another rate is another.
        self::assertSame(['0.308', '0.31'], array_column($lines, 'exchange_rate'));
        self::assertSame([2, 1], array_column($lines, 'postings'));

        $held = app(CurrencyConverter::class)->rateOn('USD', 'KWD', CarbonImmutable::parse('2026-11-15'), (int) $this->company->id);
        self::assertTrue(BigDecimal::of($lines[0]['exchange_rate'])->isEqualTo($held));

        // 15 USD at 0.308 is 4.620. The entries hold 4.615, and the paper shows both.
        self::assertSame('4.620', $lines[0]['at_that_rate']->jsonSerialize()['value']);
        self::assertSame('4.615', $lines[0]['amount']->jsonSerialize()['value']);
        self::assertSame('15.00', $lines[0]['in_document_currency']->jsonSerialize()['value']);
    }

    #[Test]
    public function a_day_no_rate_is_held_for_says_so_and_states_none(): void
    {
        CurrencyRate::query()->delete();
        app()->forgetInstance(CurrencyConverter::class);

        $line = $this->line('Fixture 5%', 'collected', 'USD');

        self::assertNull($line['exchange_rate']);
        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $line['at_that_rate']->reason);
        self::assertNull($line['at_that_rate']->jsonSerialize()['value']);
        // What Odoo posted does not depend on a rate held here.
        self::assertSame('6.165', $line['amount']->jsonSerialize()['value']);
    }

    /**
     * The total is asked for on its own. Its rate is the whole tax over the whole base: the lines'
     * rates average to something near three percent, and the business paid a tenth of one.
     */
    #[Test]
    public function totals_are_worked_out_again_and_not_added_up(): void
    {
        $paper = $this->paper();
        $base = $paper['totals']['taxable_base_collected'];
        $tax = $paper['totals']['tax_collected'];

        self::assertSame('40923.300', $base->jsonSerialize()['value']);
        self::assertSame('46.166', $tax->jsonSerialize()['value']);
        self::assertSame('31.166', $paper['totals']['tax_net']->jsonSerialize()['value']);
        self::assertTrue($paper['lines_agree_with_totals']);

        $whole = TaxWorkingPaper::effectiveRate($tax->money()->amount, $base->money()->amount);
        $lines = array_filter($paper['lines'], static fn (array $line): bool => $line['direction'] === 'collected');
        $average = array_reduce(
            $lines,
            static fn (BigDecimal $sum, array $line): BigDecimal => $sum->plus($line['effective_rate']),
            BigDecimal::zero(),
        )->dividedBy(count($lines), 4, RoundingMode::HalfUp);

        self::assertSame('0.1128', $whole);
        self::assertTrue($average->isGreaterThan('3'));
    }

    /** Every part of one tax names the whole of what it was charged on, in the lines and in the totals. */
    #[Test]
    public function a_tax_posted_in_two_parts_is_charged_on_its_base_once(): void
    {
        $purchase = InvoiceTax::query()->where('move_type', 'in_invoice')->sole();
        $purchase->update(['tax_part_odoo_id' => 71, 'tax_amount_company' => '9.000', 'tax_amount' => '9.000']);
        $purchase->replicate()->forceFill([
            'odoo_id' => 990071, 'tax_part_odoo_id' => 72, 'tax_amount_company' => '6.000', 'tax_amount' => '6.000',
        ])->save();

        $paper = $this->paper();
        $bought = array_values(array_filter($paper['lines'], static fn (array $line): bool => $line['direction'] === 'paid'));

        self::assertCount(1, $bought);
        self::assertSame(['300.000', '15.000'], [$bought[0]['base']->jsonSerialize()['value'], $bought[0]['amount']->jsonSerialize()['value']]);
        self::assertSame('300.000', $paper['totals']['taxable_base_paid']->jsonSerialize()['value']);
        self::assertTrue($paper['lines_agree_with_totals']);
    }

    /** The register: a row to an entry, its ids, and the totals under the last page only. */
    #[Test]
    public function every_row_of_the_register_leads_to_its_entry(): void
    {
        $rows = $this->register(perPage: 100)['data']['rows'];
        $records = array_values(array_filter($rows, static fn (array $row): bool => ! isset($row['level'])));
        $totals = array_values(array_filter($rows, static fn (array $row): bool => isset($row['level'])));

        self::assertCount(7, $records);

        foreach ($records as $row) {
            $posted = InvoiceTax::query()->where('odoo_id', $row['line_id'])->sole();
            self::assertSame((string) $posted->move_odoo_id, $row['entry_id']);
            self::assertSame((int) $posted->invoice_id, $row['source']['id']);
        }

        $foreign = array_values(array_filter($records, static fn (array $row): bool => $row['document_currency'] === 'USD'));
        self::assertSame(['0.308', '0.308', '0.31'], array_column($foreign, 'exchange_rate'));
        self::assertSame('0.307000', $foreign[0]['rate_in_the_entry'], 'what the entry itself was posted at');
        self::assertNull(array_values(array_filter($records, static fn (array $row): bool => $row['document_currency'] === 'KWD'))[0]['exchange_rate']);

        self::assertSame(['46.166', '15.000', '31.166'], array_column($totals, 'tax_amount'));
        self::assertSame('الإجمالي على المبيعات', $totals[0]['tax_ar']);

        $first = $this->register(perPage: 5);
        self::assertSame(7, $first['meta']['total']);
        self::assertCount(5, $first['data']['rows'], 'no totals under a page that is not the last');
        self::assertCount(2 + 3, $this->register(perPage: 5, page: 2)['data']['rows']);
    }

    #[Test]
    public function books_nobody_has_read_have_no_paper(): void
    {
        SyncCheckpoint::query()->where('step_key', 'invoice_taxes')->delete();

        $paper = $this->paper();

        self::assertSame([], $paper['lines']);
        self::assertNull($paper['lines_agree_with_totals']);

        foreach ($paper['totals'] as $metric => $total) {
            self::assertSame(Unavailable::NEVER_SYNCED, $total->reason, $metric);
        }
    }

    /** A paper that listed the lines that did arrive would be signed for less than was charged. */
    #[Test]
    public function a_document_whose_tax_lines_never_arrived_leaves_no_paper(): void
    {
        InvoiceTax::query()->withoutGlobalScopes()->where('tax_amount_company', '50')->delete();
        $paper = $this->paper();

        self::assertSame([], $paper['lines']);

        foreach ($paper['totals'] as $metric => $total) {
            self::assertSame(Unavailable::TAX_LINES_NOT_MIRRORED, $total->reason, $metric);
        }
    }

    #[Test]
    public function the_close_shows_the_paper_and_says_where_its_entries_are_listed(): void
    {
        $period = $this->actingAs($this->owner)
            ->postJson('/api/v1/legal/closing/periods', ['company_id' => $this->company->id, 'scope' => 'month', 'as_of' => self::FROM])
            ->assertCreated()->json('data.id');
        $address = '/api/v1/legal/closing/periods/'.$period.'/tax-working-paper';

        $paper = $this->actingAs($this->owner)->getJson($address)->assertOk()->json('data');
        self::assertSame('ok', $paper['state']);
        self::assertSame(TaxWorkingPaper::METRICS, $paper['declared']['metrics']);
        self::assertSame('46.166', $paper['totals']['tax_collected']['value']);
        self::assertSame(['report' => 'tax_working_paper', 'from' => self::FROM, 'to' => self::TO], $paper['register']);
        self::assertSame('account.move.line', $paper['lines'][0]['records_are']);

        // Somebody who may see the close and not the tax is told which of the two it is.
        $reader = $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW], [(int) $this->company->id]);
        $withheld = $this->actingAs($reader)->getJson($address)->assertOk()->json('data');
        self::assertSame([Unavailable::NOT_PERMITTED, null, []], [$withheld['reason_code'], $withheld['totals'], $withheld['lines']]);
    }

    #[Test]
    public function a_reader_without_the_tax_grant_has_no_register(): void
    {
        $reader = $this->userWith([Permissions::REPORTS_VIEW, Permissions::FINANCE_VIEW], [(int) $this->company->id]);

        $this->actingAs($reader)->getJson('/api/v1/reports/tax_working_paper?range=custom&start=2026-11-01&end=2026-11-30')->assertNotFound();
    }

    /** Asking without a reader is for a calculation made for the books. Anywhere else it is a way in. */
    #[Test]
    public function a_question_without_a_reader_is_refused_outside_the_books(): void
    {
        $context = MetricContext::from(app(CompanyContext::class), DateRange::of(self::FROM, self::TO), 'KWD');

        $asked = app(CompanyContext::class)->runOver([(int) $this->company->id], fn (): array => $this->paper()['totals']);
        self::assertSame('46.166', $asked['tax_collected']->jsonSerialize()['value']);

        $this->expectException(LogicException::class);
        AnalyticsQuery::forTheBooks(TaxWorkingPaper::panel(), $context);
    }

    // ── Fixtures ──────────────────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function paper(): array
    {
        return app(TaxWorkingPaper::class)->of($this->company, self::FROM, self::TO);
    }

    /** @return array<string, mixed> */
    private function line(string $tax, string $direction, string $currency): array
    {
        return collect($this->paper()['lines'])->sole(
            static fn (array $line): bool => $line['tax'] === $tax && $line['direction'] === $direction && $line['document_currency'] === $currency,
        );
    }

    /** @return array<string, mixed> */
    private function register(int $perPage, int $page = 1): array
    {
        return $this->actingAs($this->owner)
            ->getJson('/api/v1/reports/tax_working_paper?range=custom&start='.self::FROM.'&end='.self::TO.'&per_page='.$perPage.'&page='.$page)
            ->assertOk()->json();
    }

    private function taxed(string $date, string $untaxed, string $tax, string $name, string $rate, string $type = 'out_invoice'): InvoiceTax
    {
        $record = Tax::query()->firstOrCreate(
            ['odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => crc32($name) % 100000, 'company_id' => $this->company->id],
            ['name' => $name, 'type_tax_use' => 'sale', 'amount_type' => 'percent', 'amount' => $rate, 'synced_at' => now()],
        );
        $invoice = $this->document($this->company, $date, $untaxed, $tax, $type);

        return tap(InvoiceTax::query()->where('invoice_id', $invoice->id)->sole())->update(['tax_id' => $record->id]);
    }

    /** A document in dollars, with the amounts Odoo posted for it in dinars. */
    private function foreign(string $date, string $untaxed, string $tax, string $inBooks, string $taxInBooks): void
    {
        $this->taxed($date, $inBooks, $taxInBooks, 'Fixture 5%', '5.0000')->update(['currency_code' => 'USD', 'tax_amount' => $tax]);
    }

    private function rate(string $currency, string $date, string $rate): void
    {
        CurrencyRate::query()->create([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'currency_code' => $currency, 'base_currency_code' => 'KWD',
            'rate_date' => $date, 'rate' => $rate, 'source' => 'test',
            'inverse_rate' => (string) BigDecimal::one()->dividedBy($rate, 12, RoundingMode::HalfUp),
        ]);
    }
}
