<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\PostedTax;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Company;
use App\Models\CurrencyRate;
use App\Models\Jurisdiction;
use App\Models\LegalRuleVersion;
use App\Models\Tax;
use App\Models\User;
use App\Providers\Legal\TaxMeasures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HoldsReceipts;
use Tests\Support\PreparesFilings;
use Tests\TestCase;

/**
 * The tax the books recorded beside the tax the approved rules work out to.
 *
 * Every measure has a column of its own. What moves one side is moved here, and the other side is
 * looked at to see that it stayed where it was.
 */
final class TaxReconciliationTest extends TestCase
{
    use HoldsReceipts;
    use PreparesFilings;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAFilingDesk();
    }

    #[Test]
    public function every_measure_stands_in_a_column_of_its_own(): void
    {
        // The authority was paid 10 in November, for October.
        $this->journalEntry($this->company, '2026-11-15', [['2200', '10', '0'], ['1010', '0', '10']], 'bank', 'TAX/OCT');

        self::assertSame([
            // Fifty charged and five given back. Five in every hundred of 900 is the same.
            TaxMeasures::CHARGED => ['45.000', '45.000', '0.000'],
            TaxMeasures::COLLECTED => ['0.000', null, null],
            // Suppliers charged 15, and the rule gives back two fifths of it.
            TaxMeasures::RECOVERABLE => ['15.000', '6.000', '-9.000'],
            TaxMeasures::NET => ['30.000', '39.000', '9.000'],
            TaxMeasures::PAID => ['10.000', null, null],
            // The accounts held 45 less 15 less the 10 that was paid. Of November's 39 nothing was.
            TaxMeasures::OUTSTANDING => ['20.000', '39.000', null],
        ], $this->table());

        // No figure anywhere is the two halves put together.
        $printed = array_merge(...array_values($this->table()));
        self::assertNotContains('90.000', $printed);
        self::assertNotContains('69.000', $printed);
    }

    /** Drafts, cancelled documents, removed lines and other months are not what was recorded. */
    #[Test]
    public function what_is_recorded_is_the_posted_tax_lines_and_nothing_else(): void
    {
        $this->document($this->company, '2026-11-06', '400.000', '20.000', state: 'draft');
        $this->document($this->company, '2026-11-07', '400.000', '20.000', state: 'cancel');
        $this->document($this->company, '2026-11-08', '400.000', '20.000', 'in_invoice', state: 'draft');
        $this->document($this->company, '2026-10-31', '400.000', '20.000');
        $gone = $this->document($this->company, '2026-11-09', '400.000', '20.000');
        DB::table('invoice_taxes')->where('invoice_id', $gone->id)->update(['removed_at' => now()]);
        DB::table('invoice_items')->where('invoice_id', $gone->id)->update(['removed_at' => now()]);
        DB::table('invoices')->where('id', $gone->id)->update(['removed_at' => now()]);

        self::assertSame(['45.000', '15.000', '30.000'], $this->column(0, TaxMeasures::CHARGED, TaxMeasures::RECOVERABLE, TaxMeasures::NET));

        // A supplier's credit note takes away from what may come back.
        $this->document($this->company, '2026-11-22', '100.000', '5.000', 'in_refund');
        self::assertSame(['45.000', '10.000', '35.000'], $this->column(0, TaxMeasures::CHARGED, TaxMeasures::RECOVERABLE, TaxMeasures::NET));
    }

    #[Test]
    public function a_change_of_the_rule_moves_what_is_worked_out_and_nothing_that_was_recorded(): void
    {
        $before = $this->table();
        $this->theRateBecomes(['rate' => '10', 'unit' => 'percent', 'tax' => TaxType::VAT]);
        $after = $this->table();

        self::assertSame(array_column($before, 0), array_column($after, 0));
        self::assertSame(['45.000', '90.000'], [$before[TaxMeasures::CHARGED][1], $after[TaxMeasures::CHARGED][1]]);
        self::assertSame(['0.000', '45.000'], [$before[TaxMeasures::CHARGED][2], $after[TaxMeasures::CHARGED][2]]);
    }

    /** Odoo charged the wrong tax. The record says what was charged; the rule goes by the sale. */
    #[Test]
    public function a_change_of_the_posted_tax_moves_what_was_recorded_and_nothing_that_is_worked_out_on_sales(): void
    {
        $before = $this->table();
        DB::table('invoice_taxes')->where('tax_amount', '50')->update(['tax_amount' => '80', 'tax_amount_company' => '80']);
        KpiCacheVersion::raise((int) $this->company->odoo_connection_id);
        $after = $this->table();

        self::assertSame(['45.000', '75.000'], [$before[TaxMeasures::CHARGED][0], $after[TaxMeasures::CHARGED][0]]);
        self::assertSame($before[TaxMeasures::CHARGED][1], $after[TaxMeasures::CHARGED][1]);
        self::assertSame('-30.000', $after[TaxMeasures::CHARGED][2]);
    }

    /** Paying the authority changes what is owed. The tax on sales less the tax on purchases stays. */
    #[Test]
    public function what_is_still_owed_is_the_liability_less_what_was_paid_and_never_the_net_of_the_period(): void
    {
        self::assertSame(['39.000'], $this->column(1, TaxMeasures::OUTSTANDING));
        $this->paid('14.000');

        $table = $this->table();
        self::assertSame('25.000', $table[TaxMeasures::OUTSTANDING][1]);
        self::assertSame(['30.000', '39.000'], array_slice($table[TaxMeasures::NET], 0, 2));

        // The bill of a supplier changes the net of the books and not one fils of what is owed: a
        // return was handed in and says what is due.
        $this->handedIn($this->approvedFiling())->assertCreated();
        $this->document($this->company, '2026-11-26', '200.000', '10.000', 'in_invoice');

        $table = $this->table();
        self::assertSame('20.000', $table[TaxMeasures::NET][0]);
        self::assertSame('25.000', $table[TaxMeasures::OUTSTANDING][1]);
        self::assertSame(['filed', '39.000', '14.000', '25.000'], [
            $this->book()['periods'][0]['basis'], $this->book()['periods'][0]['due']['value'],
            $this->book()['periods'][0]['paid']['value'], $this->book()['periods'][0]['outstanding']['value'],
        ]);
    }

    /** @return iterable<string, array{0: string, 1: string, 2: string, 3: ?string}> */
    public static function days(): iterable
    {
        yield 'both months' => ['2026-10-01', '2026-11-30', '49.000', null];
        yield 'a day too many' => ['2026-10-01', '2026-12-01', '', Unavailable::NOTHING_TO_COMPARE];
        yield 'a day too few' => ['2026-10-02', '2026-11-30', '', Unavailable::NOTHING_TO_COMPARE];
    }

    /** Two monthly returns cover the two months. They say nothing about a day more or a day less. */
    #[Test]
    #[DataProvider('days')]
    public function what_is_owed_over_several_periods_is_stated_only_where_they_cover_the_days(string $from, string $to, string $owed, ?string $why): void
    {
        $this->document($this->company, '2026-10-05', '200.000', '10.000');
        $this->paid('5.000');
        $this->paid('1.000', ['period_from' => '2026-10-01', 'period_to' => '2026-10-31']);
        // October: 10 less the 1 that was paid. November: 39 less the 5.
        $book = $this->book($from, $to);
        $outstanding = array_column($book['measures'], null, 'key')[TaxMeasures::OUTSTANDING]['modelled'];

        self::assertCount(2, $book['periods']);
        self::assertSame($why === null ? '43.000' : null, $outstanding['value']);
        self::assertSame($why, $outstanding['reason'] ?? null);
    }

    /** October's purchases carried more tax than its sales. That comes back when it comes back, and pays nothing of November. */
    #[Test]
    public function what_an_authority_owes_back_for_one_month_lowers_nothing_that_is_owed_for_another(): void
    {
        $this->document($this->company, '2026-10-05', '200.000', '10.000');
        $this->document($this->company, '2026-10-06', '2000.000', '100.000', 'in_invoice');
        $this->paid('5.000');
        $this->paid('1.000', ['period_from' => '2026-10-01', 'period_to' => '2026-10-31']);
        // October: 10 less the 40 that comes back and the 1 that was paid. November: 39 less the 5.
        $book = $this->book('2026-10-01', '2026-11-30');

        self::assertSame(['-31.000', '34.000'], collect($book['periods'])->sortBy('period.from')->pluck('outstanding.value')->values()->all());
        self::assertSame('34.000', array_column($book['measures'], null, 'key')[TaxMeasures::OUTSTANDING]['modelled']['value']);
    }

    #[Test]
    public function what_purchases_carried_is_told_apart_by_what_each_tax_was_declared_to_be(): void
    {
        $this->document($this->company, '2026-11-13', '100.000', '4.000', 'in_invoice', taxOdooId: $this->taxSortedAs('non_recoverable'));
        $this->document($this->company, '2026-11-14', '100.000', '7.000', 'in_invoice', taxOdooId: $this->taxSortedAs('recoverable'));
        DB::table('invoice_taxes')->whereIn('tax_odoo_id', [901, 902])->update(['tax_id' => DB::raw('(select id from taxes where taxes.odoo_id = invoice_taxes.tax_odoo_id limit 1)')]);

        $book = $this->book();
        $parts = array_column($book['on_purchases'], null, 'key');

        self::assertSame(['7.000', '15.000', '4.000'], [
            $parts[PostedTax::RECOVERABLE]['amount']['value'], $parts[PostedTax::UNDECLARED]['amount']['value'], $parts[PostedTax::NOT_RECOVERABLE]['amount']['value'],
        ]);
        self::assertSame('22.000', $this->table()[TaxMeasures::RECOVERABLE][0]);
        // A part that holds nothing is not a line of noughts.
        self::assertArrayNotHasKey(PostedTax::WITHHELD, $parts);
    }

    /** A law that taxes in dollars, over books kept in dinars. The two are compared in dollars. */
    #[Test]
    public function a_difference_is_taken_in_the_currency_of_the_tax(): void
    {
        $this->theRateBecomes(['rate' => '10', 'unit' => 'percent', 'tax' => TaxType::VAT, 'tax_currency' => 'USD', 'conversion_basis' => 'period_end']);
        CurrencyRate::query()->create([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => 77001, 'currency_code' => 'USD',
            'base_currency_code' => 'KWD', 'rate_date' => '2026-11-30', 'rate' => '2.5', 'inverse_rate' => '0.4', 'source' => 'odoo', 'synced_at' => now(),
        ]);

        $charged = array_column($this->book()['measures'], null, 'key')[TaxMeasures::CHARGED];

        // 45 dinars at two and a half; 10 in every hundred of 900 dinars at the same.
        self::assertSame(['45.000', 'KWD'], [$charged['recorded']['value'], $charged['recorded']['currency']]);
        self::assertSame(['112.50', 'USD'], [$charged['restated']['value'], $charged['restated']['currency']]);
        self::assertSame(['225.00', 'USD'], [$charged['modelled']['value'], $charged['modelled']['currency']]);
        self::assertSame(['112.50', 'USD'], [$charged['difference']['value'], $charged['difference']['currency']]);
    }

    #[Test]
    public function with_no_approved_rate_the_record_stands_alone_and_there_is_no_difference(): void
    {
        $this->movedToAnotherCountry();

        $measures = array_column($this->book()['measures'], null, 'key');

        self::assertSame('45.000', $measures[TaxMeasures::CHARGED]['recorded']['value']);
        self::assertSame(Unavailable::NO_RATE_RULE_IN_FORCE, $measures[TaxMeasures::CHARGED]['modelled']['reason']);
        self::assertSame(Unavailable::NOTHING_TO_COMPARE, $measures[TaxMeasures::CHARGED]['difference']['reason']);
        self::assertSame(Unavailable::WORKED_OUT_FROM_AN_UNKNOWN, $measures[TaxMeasures::OUTSTANDING]['modelled']['reason']);
    }

    #[Test]
    public function books_that_were_never_read_record_nothing_and_not_nought(): void
    {
        DB::table('sync_checkpoints')->delete();
        $second = Company::query()->where('odoo_connection_id', $this->company->odoo_connection_id)->whereKeyNot($this->company->id)->firstOrFail();
        $this->link($this->entity, $second);
        $this->openBook($second);

        foreach ($this->book(by: $this->userWithEverything([(int) $second->id]))['measures'] as $measure) {
            self::assertSame('unavailable', $measure['recorded']['state'], $measure['key']);
            self::assertNull($measure['recorded']['value'], $measure['key']);
        }
    }

    /** Two states charge a tax on sales. Neither is owed the other's, and there is no sum of what is owed. */
    #[Test]
    public function where_states_tax_sales_each_is_owed_its_own(): void
    {
        $country = $this->movedToAnotherCountry();

        foreach (['YY-N' => 'Northshire', 'YY-S' => 'Southshire'] as $code => $name) {
            $state = Jurisdiction::query()->create([
                'code' => $code, 'level' => 'state', 'country_code' => 'YY', 'parent_id' => $country->id, 'name' => $name, 'name_ar' => $name,
                'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
            ]);
            $this->approvedRule($state, RuleOutcome::RATE,
                ['rate' => '4', 'unit' => 'percent', 'tax' => TaxType::SALES], key: 'sales.standard', packCode: 'FIX.'.strtolower(substr($code, -1)).'.sales', topic: 'sales_tax');
        }

        $book = $this->book();
        $measures = array_column($book['measures'], null, 'key');

        self::assertSame(TaxType::SALES, $book['tax']['key']);
        self::assertSame('45.000', $measures[TaxMeasures::CHARGED]['recorded']['value']);
        self::assertSame(Unavailable::NO_RATE_RULE_IN_FORCE, $measures[TaxMeasures::RECOVERABLE]['modelled']['reason']);
        self::assertSame(Unavailable::NOTHING_TO_COMPARE, $measures[TaxMeasures::OUTSTANDING]['modelled']['reason']);
        self::assertSame(['Northshire', 'Southshire'], array_column(array_column($book['periods'], 'place'), 'name'));
    }

    #[Test]
    public function each_half_costs_its_own_grant_and_the_difference_costs_both(): void
    {
        $sees = function (string ...$grants): array {
            $reader = $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::TAX_VIEW_EXPOSURE, ...$grants], [(int) $this->company->id]);
            $charged = array_column($this->book(by: $reader)['measures'], null, 'key')[TaxMeasures::CHARGED];

            return [$charged['recorded']['value'], $charged['modelled']['value'], $charged['difference']['value'], $charged['difference']['reason'] ?? null];
        };

        self::assertSame(['45.000', null, null, Unavailable::NOT_PERMITTED], $sees(Permissions::FINANCE_VIEW_TAX));
        self::assertSame([null, '45.000', null, Unavailable::NOT_PERMITTED], $sees(Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE));
        self::assertSame(['45.000', '45.000', '0.000', null], $sees(Permissions::FINANCE_VIEW_TAX, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE));

        // Neither half opens without the grant for amounts of tax, whatever else is held.
        $bothAndNotIt = [Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE];

        foreach ([[Permissions::LEGAL_VIEW], $bothAndNotIt, [Permissions::LEGAL_VIEW, Permissions::TAX_VIEW_EXPOSURE]] as $held) {
            $this->callAs($this->userWith($held, [(int) $this->company->id]), 'GET', $this->url())->assertForbidden();
        }
    }

    /** What the parts of the purchases, the accounts and the periods hold are figures too. */
    #[Test]
    public function nothing_recorded_or_worked_out_reaches_a_reader_beside_the_columns(): void
    {
        $modelledOnly = $this->book(by: $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE], [(int) $this->company->id]));
        self::assertSame([[], []], [$modelledOnly['on_purchases'], $modelledOnly['accounts']]);

        $recordedOnly = $this->book(by: $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE], [(int) $this->company->id]));
        self::assertSame([], $recordedOnly['periods']);
        self::assertNotSame([], $recordedOnly['accounts']);
    }

    /** One entity, two companies, two readers. A reader sees the books of the company they hold. */
    #[Test]
    public function two_sets_of_books_are_listed_and_not_added_and_each_reader_sees_their_own(): void
    {
        $second = Company::query()->where('odoo_connection_id', $this->company->odoo_connection_id)->whereKeyNot($this->company->id)->firstOrFail();
        $this->link($this->entity, $second);
        $this->openBook($second);
        $this->document($second, '2026-11-09', '2000.00', '100.00');

        $all = $this->answer($this->userWithEverything([(int) $this->company->id, (int) $second->id]));
        self::assertSame([$this->company->id, $second->id], array_column(array_column($all['books'], 'company'), 'id'));
        self::assertSame(['45.000', '100.00'], array_map(
            static fn (array $book): string => array_column($book['measures'], null, 'key')[TaxMeasures::CHARGED]['recorded']['value'], $all['books'],
        ));
        self::assertTrue($all['every_book_is_here']);

        $one = $this->answer($this->userWithEverything([(int) $second->id]));
        self::assertSame([$second->id], array_column(array_column($one['books'], 'company'), 'id'));
        self::assertFalse($one['every_book_is_here']);
    }

    /** Holding one company of an entity opens the entity. It does not open its other company's books. */
    #[Test]
    public function the_books_of_a_company_a_reader_does_not_hold_are_answered_nowhere_in_the_tax_centre(): void
    {
        $second = Company::query()->where('odoo_connection_id', $this->company->odoo_connection_id)->whereKeyNot($this->company->id)->firstOrFail();
        $this->link($this->entity, $second);
        $reader = $this->userWithEverything([(int) $second->id]);
        $asked = '?company_id='.$this->company->id.'&from=2026-11-01&to=2026-11-30';
        $of = '/api/v1/legal/entities/'.$this->entity->id;

        $this->callAs($reader, 'GET', $of.'/tax-settlements'.$asked)->assertNotFound();
        $this->callAs($reader, 'GET', $of.'/tax-lateness'.$asked)->assertNotFound();
        $this->callAs($reader, 'GET', $of.'/tax-alternatives'.$asked)->assertNotFound();
        $this->callAs($reader, 'GET', $of.'/tax-withholding'.$asked)->assertNotFound();
        $this->callAs($reader, 'GET', $of.'/tax-working'.$asked.'&kind=vat_return')->assertNotFound();
        $this->callAs($reader, 'POST', $of.'/tax-workings', ['company_id' => $this->company->id, 'kind' => 'vat_return', 'from' => '2026-11-01', 'to' => '2026-11-30'])->assertNotFound();
        $this->callAs($reader, 'GET', $of.'/tax-adjustments'.$asked)->assertNotFound();
        $this->callAs($reader, 'POST', $of.'/tax-adjustments', [
            'company_id' => $this->company->id, 'period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'direction' => 'added_back',
            'name' => 'Fixture cost', 'basis' => 'Written for this test.',
        ])->assertUnprocessable()->assertJsonPath('problems', ['not_these_books']);
        $this->callAs($reader, 'POST', $of.'/tax-payments', $this->payment('1.000'))->assertUnprocessable()->assertJsonPath('problems', ['not_these_books']);

        // The same questions about the company they hold are answered.
        foreach (['/tax-settlements', '/tax-lateness', '/tax-alternatives'] as $path) {
            $this->callAs($reader, 'GET', $of.$path.str_replace('company_id='.$this->company->id, 'company_id='.$second->id, $asked))->assertOk();
        }
    }

    #[Test]
    public function another_companys_staff_and_a_mistyped_year_get_no_answer(): void
    {
        $other = Company::query()->where('odoo_connection_id', $this->company->odoo_connection_id)->whereKeyNot($this->company->id)->firstOrFail();

        $this->callAs($this->userWithEverything([(int) $other->id]), 'GET', $this->url())->assertNotFound();
        $this->callAs($this->owner, 'GET', $this->url('2006-11-01'))->assertUnprocessable()->assertJsonValidationErrors(['to']);
        $this->callAs($this->owner, 'GET', $this->url('2026-11-30', '2026-11-01'))->assertUnprocessable();
    }

    // ------------------------------------------------------------------ helpers

    /** @return array<string, array{0: ?string, 1: ?string, 2: ?string}> each measure's three columns */
    private function table(): array
    {
        return array_map(
            static fn (array $measure): array => [$measure['recorded']['value'], $measure['modelled']['value'] ?? null, $measure['difference']['value'] ?? null],
            array_column($this->book()['measures'], null, 'key'),
        );
    }

    /** @return list<?string> */
    private function column(int $place, string ...$measures): array
    {
        $table = $this->table();

        return array_map(static fn (string $measure): ?string => $table[$measure][$place], $measures);
    }

    /** @return array<string, mixed> */
    private function book(string $from = '2026-11-01', string $to = '2026-11-30', ?User $by = null): array
    {
        $books = $this->answer($by ?? $this->owner, $from, $to)['books'];
        self::assertCount(1, $books);

        return $books[0];
    }

    /** @return array<string, mixed> */
    private function answer(User $by, string $from = '2026-11-01', string $to = '2026-11-30'): array
    {
        return $this->callAs($by, 'GET', $this->url($from, $to))->assertOk()->json('data');
    }

    private function url(string $from = '2026-11-01', string $to = '2026-11-30'): string
    {
        return '/api/v1/legal/entities/'.$this->entity->id.'/tax-reconciliation?from='.$from.'&to='.$to;
    }

    /** @param  array<string, mixed>  $with */
    private function paid(string $amount, array $with = []): void
    {
        $this->callAs($this->owner, 'POST', '/api/v1/legal/entities/'.$this->entity->id.'/tax-payments', $this->payment($amount, ['document_id' => $this->receiptOf($this->entity), ...$with]))->assertCreated();
    }

    /**
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    private function payment(string $amount, array $with = []): array
    {
        return [
            'company_id' => $this->company->id, 'jurisdiction_id' => $this->jurisdiction->id, 'tax' => TaxType::VAT,
            'period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'amount' => $amount, 'currency' => 'KWD',
            'paid_on' => '2026-12-09', 'reference' => 'FIX-'.$amount, ...$with,
        ];
    }

    /** One nobody has written a rule about. */
    private function movedToAnotherCountry(): Jurisdiction
    {
        $country = Jurisdiction::query()->create([
            'code' => 'YY', 'level' => 'country', 'country_code' => 'YY', 'name' => 'Otherland', 'name_ar' => 'بلاد أخرى',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
        $this->entity->forceFill(['jurisdiction_id' => $country->id, 'country_code' => 'YY'])->save();

        return $country;
    }

    /** @param  array<string, string>  $outcome */
    private function theRateBecomes(array $outcome): void
    {
        $this->supersedeApprovedRule(
            LegalRuleVersion::query()->whereRelation('rule', 'key', 'vat.standard')->sole(), $outcome, effectiveFrom: '2026-01-01',
        );
    }

    /** A tax the owner sorted, by its number in Odoo. */
    private function taxSortedAs(string $category): int
    {
        static $number = 900;
        $tax = Tax::query()->withoutGlobalScopes()->create([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => ++$number, 'company_id' => $this->company->id,
            'name' => 'Fixture '.$category, 'type_tax_use' => 'purchase', 'amount_type' => 'percent', 'amount' => '5', 'classification' => 'rated',
        ]);
        DB::table('tax_category_assignments')->insert([
            'company_id' => $this->company->id, 'tax_id' => $tax->id, 'category' => $category, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $number;
    }
}
