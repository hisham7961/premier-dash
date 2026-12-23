<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Derived\DerivedFigures;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Obligations\FactEvidence;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Status\MissingFacts;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsASale;
use Tests\Support\KeepsBooks;
use Tests\Support\NothingSoldBefore;
use Tests\TestCase;

/**
 * What a legal entity's books add up to over a window — V4 §10, and M4d.
 *
 * Every `derived` input answered `nothing_computed_it_yet` until this existed, so a registration
 * threshold read `unknown` however much the business sold. These tests ask whether the figures
 * that close that gap are the ones a threshold can actually be tested against.
 *
 * **A figure is a sum of amounts Odoo posted, and nothing else.** Drafts, removed rows and the
 * cost-of-sale postings §13's P1 found are each excluded, and a credit note reduces rather than
 * adds.
 *
 * **Two readings of each side, and they are not the same figure.** What was sold and what tax was
 * charged on are different questions, and a pack's threshold has to say which it means.
 *
 * **A window has to mean something on a date.** `fiscal_year` comes from the entity's own
 * recorded period and is refused where nobody recorded one, rather than falling back to a
 * calendar year its accounts do not have.
 *
 * **A gap is not a nought.** "This business sold nothing" and "nobody could work out what it
 * sold" are different statements, and a threshold rule reading the first answers **no** where the
 * truth is unknown — which §9 forbids.
 */
final class DerivedFiguresTest extends TestCase
{
    use BuildsASale, KeepsBooks, RefreshDatabase;

    private const AS_OF = '2026-12-20';

    private User $reader;

    private int $companyId;

    private int $connectionId;

    private Jurisdiction $jurisdiction;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $company] = $this->seedCompanies();
        $this->companyId = (int) $company->id;
        $this->connectionId = (int) $connection->id;

        // The figures read `legal_entity_facts` through the scope, not around it — the same
        // guard `FactEvidence` reads them behind — so a fixture that never resolves it is
        // testing a caller who reaches nothing. Resolved here once, for a reader who holds the
        // company the entities are linked to.
        $this->reader = $this->userWithEverything([$this->companyId]);

        $this->jurisdiction = Jurisdiction::query()->create([
            'code' => 'AE',
            'level' => 'country',
            'country_code' => 'AE',
            'name' => 'United Arab Emirates',
            'name_ar' => 'الإمارات العربية المتحدة',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    /** Puts the entities this test has created into the reader's scope, after they exist. */
    private function inScope(): void
    {
        app(CompanyContext::class)->resolve($this->reader);
        app(LegalEntityContext::class)->resolve($this->reader);
    }

    // ── A figure is a sum of what Odoo posted ─────────────────────────────────────────

    #[Test]
    public function turnover_is_the_untaxed_value_of_posted_customer_documents(): void
    {
        $entity = $this->linkedEntity();

        $this->sale('1000.000', tax: '50.000');
        $this->sale('400.000', tax: '20.000');

        self::assertSame('1400.000', $this->figure($entity, DerivedFigure::TURNOVER)->decimal());
    }

    #[Test]
    public function a_credit_note_reduces_turnover_and_a_draft_or_removed_row_is_not_in_it(): void
    {
        $entity = $this->linkedEntity();

        $this->sale('1000.000', tax: '50.000');
        $this->sale('200.000', tax: '10.000', moveType: 'out_refund', sign: -1);
        $this->sale('5000.000', tax: '250.000', state: 'draft');
        $this->sale('7000.000', tax: '350.000', removed: true);

        self::assertSame('800.000', $this->figure($entity, DerivedFigure::TURNOVER)->decimal());
    }

    #[Test]
    public function a_cost_of_sale_posting_is_not_turnover(): void
    {
        $entity = $this->linkedEntity();

        $this->sale('1000.000', tax: '50.000');

        // §13's P1. Odoo posts the cost of the sale onto the invoice carrying the revenue line's
        // product, as a debit and a credit.
        //
        // **One half removed, and that is the point.** A cost posting whose two halves are both
        // present cancels out of any monetary total, which is exactly why P1's absence went
        // unnoticed for so long and why a fixture with both halves proves nothing here: delete
        // the narrowing and the figure is unchanged. The two halves are separate rows, and
        // `SyncRunner::markRemoved` marks them one at a time — so a partial sync, or a line Odoo
        // itself removed, leaves one standing. Then the pair does not cancel, and turnover
        // silently includes what the goods cost.
        $this->sale('600.000', on: ['display_type' => 'cogs']);
        $this->sale('-600.000', on: ['display_type' => 'cogs'], removed: true);

        self::assertSame('1000.000', $this->figure($entity, DerivedFigure::TURNOVER)->decimal());
    }

    #[Test]
    public function the_taxable_reading_is_a_different_figure_from_the_whole_of_trade(): void
    {
        $entity = $this->linkedEntity();

        $this->sale('1000.000', tax: '50.000');
        // A sale nobody charged tax on: present in turnover, absent from the taxable reading,
        // because `invoice_taxes` has no row for it. A pack's threshold has to say which it
        // means, and collapsing them would decide that on every pack's behalf.
        $this->sale('400.000', tax: null);

        self::assertSame('1400.000', $this->figure($entity, DerivedFigure::TURNOVER)->decimal());
        self::assertSame('1000.000', $this->figure($entity, DerivedFigure::TAXABLE_TURNOVER)->decimal());
    }

    #[Test]
    public function the_purchase_side_reads_supplier_documents_and_not_customer_ones(): void
    {
        $entity = $this->linkedEntity();

        $this->sale('1000.000', tax: '50.000');
        $this->sale('300.000', tax: '15.000', moveType: 'in_invoice');

        self::assertSame('300.000', $this->figure($entity, DerivedFigure::PURCHASES)->decimal());
        self::assertSame('300.000', $this->figure($entity, DerivedFigure::TAXABLE_PURCHASES)->decimal());
        self::assertSame('1000.000', $this->figure($entity, DerivedFigure::TURNOVER)->decimal());
    }

    #[Test]
    public function only_companies_linked_with_a_verified_link_are_counted(): void
    {
        $entity = $this->linkedEntity();
        $other = $this->secondCompany();
        $this->link($entity, 'proposed', $other);

        $this->sale('1000.000', tax: '50.000');
        $this->sale('900.000', tax: '45.000', companyId: $other);

        $answer = (new DerivedFigures)->for(
            $entity,
            DerivedFigure::TURNOVER,
            'rolling_12_months',
            CarbonImmutable::parse(self::AS_OF),
        );

        self::assertSame('1000.000', $answer['metric']->decimal());
        self::assertSame(1, $answer['companies_counted']);
        self::assertSame(1, $answer['companies_excluded_unverified']);
    }

    // ── A window has to mean something on a date ──────────────────────────────────────

    #[Test]
    public function a_rolling_year_is_the_twelve_months_ending_on_the_date(): void
    {
        $entity = $this->linkedEntity();

        $this->sale('100.000', tax: '5.000', date: '2026-12-20');
        $this->sale('200.000', tax: '10.000', date: '2025-12-21');
        // The day before the window opens. One day out, and a business that crossed a threshold
        // this morning reads as one that did not.
        $this->sale('900.000', tax: '45.000', date: '2025-12-20');

        $answer = (new DerivedFigures)->for(
            $entity,
            DerivedFigure::TURNOVER,
            'rolling_12_months',
            CarbonImmutable::parse(self::AS_OF),
        );

        self::assertSame('2025-12-21', $answer['from']);
        self::assertSame('2026-12-20', $answer['to']);
        self::assertSame('300.000', $answer['metric']->decimal());
    }

    #[Test]
    public function a_calendar_year_runs_from_the_first_of_january_to_the_date(): void
    {
        $entity = $this->linkedEntity();

        $this->sale('100.000', tax: '5.000', date: '2026-01-01');
        $this->sale('700.000', tax: '35.000', date: '2025-12-31');

        $answer = $this->answer($entity, DerivedFigure::TURNOVER, 'calendar_year');

        self::assertSame('2026-01-01', $answer['from']);
        self::assertSame('100.000', $answer['metric']->decimal());
    }

    #[Test]
    public function a_fiscal_year_comes_from_the_entity_own_recorded_period(): void
    {
        $entity = $this->linkedEntity();
        $this->recordFiscalPeriod($entity, month: 4, day: 1);

        $this->sale('100.000', tax: '5.000', date: '2026-04-01');
        $this->sale('900.000', tax: '45.000', date: '2026-03-31');

        $answer = $this->answer($entity, DerivedFigure::TURNOVER, 'fiscal_year');

        self::assertSame('2026-04-01', $answer['from']);
        self::assertSame('100.000', $answer['metric']->decimal());
    }

    #[Test]
    public function a_fiscal_year_that_began_last_calendar_year_is_placed_there(): void
    {
        $entity = $this->linkedEntity();
        // A December year-start, asked about in December: the year that governs this date began
        // this month, not eleven months ago — and the one before it began last December.
        $this->recordFiscalPeriod($entity, month: 12, day: 25);

        $answer = $this->answer($entity, DerivedFigure::TURNOVER, 'fiscal_year');

        self::assertSame('2025-12-25', $answer['from']);
    }

    #[Test]
    public function a_fiscal_year_nobody_recorded_is_refused_and_not_read_as_a_calendar_one(): void
    {
        $entity = $this->linkedEntity();

        $answer = $this->answer($entity, DerivedFigure::TURNOVER, 'fiscal_year');

        // A business whose year ends in March, measured against a calendar year, is measured
        // against a window its own accounts do not have.
        self::assertSame(Metric::UNAVAILABLE, $answer['metric']->state);
        self::assertSame('no_fiscal_period_is_recorded_for_this_entity', $answer['gap']);
        self::assertNull($answer['from']);
    }

    #[Test]
    public function since_inception_needs_a_formation_date(): void
    {
        $withOne = $this->linkedEntity(formationDate: '2024-06-01');
        $this->sale('100.000', tax: '5.000', date: '2024-06-02');

        self::assertSame('2024-06-01', $this->answer($withOne, DerivedFigure::TURNOVER, 'since_inception')['from']);

        // No link at all: a company may be live-linked to one entity only, which the schema
        // enforces, and the window is refused before the companies are read anyway.
        $without = $this->linkedEntity(name: 'No Formation Date FZ-LLC', linkState: null);
        $answer = $this->answer($without, DerivedFigure::TURNOVER, 'since_inception');

        self::assertSame('no_formation_date_is_recorded_for_this_entity', $answer['gap']);
    }

    #[Test]
    public function a_window_this_platform_cannot_place_on_a_date_is_refused_by_name(): void
    {
        $entity = $this->linkedEntity();

        // `half_year` is in the rule vocabulary and names no window without saying which one.
        // Answered with a gap rather than with the nearest window that happens to be built.
        $answer = $this->answer($entity, DerivedFigure::TURNOVER, 'half_year');

        self::assertSame('this_platform_cannot_place_that_window_on_a_date', $answer['gap']);
        self::assertNull($answer['window']);
    }

    // ── A gap is not a nought ─────────────────────────────────────────────────────────

    #[Test]
    public function an_entity_with_no_verified_company_is_a_gap_and_not_a_zero(): void
    {
        $entity = $this->linkedEntity(linkState: 'proposed');

        $answer = $this->answer($entity, DerivedFigure::TURNOVER, 'rolling_12_months');

        // Nought is a claim. "This business sold nothing" is a different statement from "nobody
        // could work out what it sold", and a threshold rule reading the first answers no.
        self::assertSame(Metric::UNAVAILABLE, $answer['metric']->state);
        self::assertSame(Unavailable::NO_COMPANY_IN_SCOPE, $answer['metric']->reason);
        self::assertSame('no_company_is_linked_to_this_entity_with_a_verified_link', $answer['gap']);
    }

    #[Test]
    public function an_entity_whose_companies_disagree_on_a_currency_adds_nothing(): void
    {
        $entity = $this->linkedEntity(currency: null);
        $other = $this->secondCompany(currency: 'AED');
        $this->link($entity, 'verified', $other);
        $this->reader->companies()->attach($other);

        $answer = $this->answer($entity, DerivedFigure::TURNOVER, 'rolling_12_months');

        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $answer['metric']->reason);
        self::assertSame('this_entity_states_no_currency_and_its_companies_do_not_agree', $answer['gap']);
    }

    #[Test]
    public function a_figure_this_platform_does_not_compute_is_named_rather_than_guessed(): void
    {
        $entity = $this->linkedEntity();

        $answer = $this->answer($entity, 'gross_profit', 'rolling_12_months');

        // Profit needs a cost basis, and a statutory threshold decided by an inventory valuation
        // this platform estimated is a figure nobody could defend.
        self::assertSame('this_platform_does_not_compute_that_figure', $answer['gap']);
        self::assertNull($answer['figure']);
    }

    #[Test]
    public function a_figure_carries_its_own_currency_and_the_window_it_was_measured_over(): void
    {
        $entity = $this->linkedEntity();
        $this->sale('1000.000', tax: '50.000');

        $answer = $this->answer($entity, DerivedFigure::TURNOVER, 'rolling_12_months');

        // "Turnover" without a window is not a figure, and an amount without a currency is not
        // money: both travel with it so a reader can say what was measured.
        self::assertSame('KWD', $answer['currency']);
        self::assertSame('rolling_12_months', $answer['window']);
        self::assertSame(DerivedFigure::TURNOVER, $answer['figure']);
        self::assertSame('KWD', $answer['metric']->jsonSerialize()['currency']);
    }

    /**
     * The invoice says it charged tax and its tax lines never arrived. What was sold is known; what
     * was taxed is not, and the months before would show it as a dip.
     */
    #[Test]
    public function taxable_sales_missing_a_documents_tax_lines_are_unknown_and_turnover_is_not(): void
    {
        $entity = $this->linkedEntity();
        $this->sale('1000.000', tax: '50.000');
        $this->sale('400.000', tax: '20.000', date: '2026-06-16');
        DB::table('invoice_taxes')->where('invoice_date', '2026-06-16')->delete();

        self::assertSame(Unavailable::TAX_LINES_NOT_MIRRORED, $this->figure($entity, DerivedFigure::TAXABLE_TURNOVER)->reason);
        self::assertSame('1400.000', $this->figure($entity, DerivedFigure::TURNOVER)->decimal());

        $months = static fn (string $figure): array => (new DerivedFigures)->seriesFor(
            $entity,
            $figure,
            CarbonImmutable::parse('2026-05-01'),
            CarbonImmutable::parse('2026-06-30'),
        );

        self::assertSame(Unavailable::TAX_LINES_NOT_MIRRORED, $months(DerivedFigure::TAXABLE_TURNOVER)['unavailable_reason']);
        self::assertSame([], $months(DerivedFigure::TAXABLE_TURNOVER)['buckets']);
        self::assertNull($months(DerivedFigure::TURNOVER)['unavailable_reason']);
        self::assertCount(2, $months(DerivedFigure::TURNOVER)['buckets']);

        // What reads a series reads the same names from one that could not be measured.
        self::assertEqualsCanonicalizing(array_keys($months(DerivedFigure::TURNOVER)), array_keys($months(DerivedFigure::TAXABLE_TURNOVER)));
    }

    /** @return iterable<string, array{string, string, string, string}> */
    public static function eitherSideOfTrade(): iterable
    {
        yield 'sales' => ['out_invoice', DerivedFigure::TAXABLE_TURNOVER, DerivedFigure::TURNOVER, 'No sale in these books carries a tax, so how much of them is taxable is not known.'];
        yield 'purchases' => ['in_invoice', DerivedFigure::TAXABLE_PURCHASES, DerivedFigure::PURCHASES, 'No purchase in these books carries a tax, so how much of them is taxable is not known.'];
    }

    /** Trade nobody taxed says nothing about how much of it is taxable, over a window or by month. */
    #[Test]
    #[DataProvider('eitherSideOfTrade')]
    public function trade_that_carries_no_tax_is_not_nought_of_taxable_trade(string $moveType, string $taxable, string $all, string $why): void
    {
        $entity = $this->linkedEntity();
        $this->sale('1000.000', moveType: $moveType);

        $answer = $this->answer($entity, $taxable, 'rolling_12_months');

        self::assertSame([Unavailable::DATA_NOT_AVAILABLE, $why], [$answer['metric']->reason, $answer['metric']->detail]);
        self::assertSame('no_document_of_this_side_carries_a_tax', $answer['gap']);
        self::assertTrue(DerivedFigures::isUntaxed($answer['metric']));
        self::assertSame('1000.000', $this->figure($entity, $all)->decimal());
        self::assertFalse(DerivedFigures::isUntaxed($this->figure($entity, $all)));

        $months = (new DerivedFigures)->seriesFor($entity, $taxable, CarbonImmutable::parse('2026-05-01'), CarbonImmutable::parse('2026-06-30'));
        self::assertSame([[], Unavailable::DATA_NOT_AVAILABLE], [$months['buckets'], $months['unavailable_reason']]);
    }

    /** The end of it: a rule that asks whether a limit was passed answers that it cannot tell. */
    #[Test]
    public function a_rule_about_taxable_sales_cannot_tell_from_books_that_tax_nothing_or_were_read_in_part(): void
    {
        $entity = $this->linkedEntity();
        $declared = ['sold' => [
            'type' => RuleInputs::DECIMAL, 'source' => RuleInputs::FROM_DERIVED, 'unit' => 'currency:KWD',
            'derived_key' => DerivedFigure::TAXABLE_TURNOVER, 'period' => 'rolling_12_months',
        ]];
        $asks = function () use ($entity, $declared): array {
            [$evidence, $gaps] = FactEvidence::gather($entity, $declared, CarbonImmutable::parse(self::AS_OF));
            $verdict = RuleEvaluator::evaluate(['compare' => ['input' => 'sold', 'op' => '>=', 'value' => '375000']], $declared, $evidence);

            return [$verdict->isUnknown(), $verdict->isYes(), $gaps['sold'] ?? null];
        };

        $this->sale('900000.000');
        self::assertSame([true, false, 'no_document_of_this_side_carries_a_tax'], $asks());

        $this->sale('500000.000', tax: '25000.000', date: '2026-07-01');
        self::assertSame([false, true, null], $asks());

        $this->booksRead(Company::query()->findOrFail($this->companyId), '2026-12-19 22:00:00', heldFrom: '2026-02-01');
        self::assertSame([true, false, 'part_of_the_window_has_not_been_read'], $asks());

        foreach (['no_document_of_this_side_carries_a_tax', 'part_of_the_window_has_not_been_read'] as $gap) {
            self::assertArrayHasKey($gap, MissingFacts::GAPS);
        }
    }

    // ── Fixtures ──────────────────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function answer(LegalEntity $entity, string $figure, string $window): array
    {
        return (new DerivedFigures)->for($entity, $figure, $window, CarbonImmutable::parse(self::AS_OF));
    }

    private function figure(LegalEntity $entity, string $figure): Metric
    {
        return $this->answer($entity, $figure, 'rolling_12_months')['metric'];
    }

    /** @param  array{display_type?: ?string}  $on */
    private function sale(
        string $base,
        ?string $tax = null,
        string $moveType = 'out_invoice',
        string $state = 'posted',
        int $sign = 1,
        bool $removed = false,
        string $date = '2026-06-15',
        ?int $companyId = null,
        array $on = [],
    ): void {
        $companyId ??= $this->companyId;

        $this->aSale(
            connectionId: (int) DB::table('companies')->where('id', $companyId)->value('odoo_connection_id'),
            companyId: $companyId,
            moveType: $moveType,
            base: $base,
            tax: $tax,
            state: $state,
            sign: $sign,
            removed: $removed,
            date: $date,
            on: $on,
        );
    }

    private function linkedEntity(
        string $name = 'Derived Figures Fixture FZ-LLC',
        ?string $currency = 'KWD',
        ?string $formationDate = null,
        ?string $linkState = 'verified',
    ): LegalEntity {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => $name,
            'country_code' => 'AE',
            'jurisdiction_id' => $this->jurisdiction->id,
            'functional_currency' => $currency,
            'formation_date' => $formationDate,
        ]);

        if ($linkState !== null) {
            $this->link($entity, $linkState);
        }

        $this->inScope();

        return $entity;
    }

    private function link(LegalEntity $entity, string $state, ?int $companyId = null): void
    {
        $companyId ??= $this->companyId;

        DB::table('legal_entity_companies')->insert([
            'legal_entity_id' => $entity->id,
            'company_id' => $companyId,
            'odoo_connection_id' => DB::table('companies')->where('id', $companyId)->value('odoo_connection_id'),
            'link_state' => $state,
            'verified_by' => $state === 'verified' ? $this->userWithEverything()->id : null,
            'verified_at' => $state === 'verified' ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        NothingSoldBefore::of((int) $entity->id);
    }

    private function secondCompany(string $currency = 'KWD'): int
    {
        static $odooId = 8_000;
        $odooId++;

        return (int) DB::table('companies')->insertGetId([
            'odoo_connection_id' => $this->connectionId,
            'odoo_id' => $odooId,
            'name' => 'Second Company '.$odooId,
            'currency_code' => $currency,
            'country_code' => 'KW',
            'is_active' => true,
            'sequence' => 5,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function recordFiscalPeriod(LegalEntity $entity, int $month, int $day): void
    {
        LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'fact_key' => LegalFactKey::FISCAL_PERIOD,
            'value' => ['start_month' => $month, 'start_day' => $day],
            'provenance' => LegalFactKey::ASSERTED,
            'effective_from' => '2020-01-01',
            'recorded_at' => now(),
            'recorded_by' => $this->userWithEverything()->id,
        ]);
    }
}
