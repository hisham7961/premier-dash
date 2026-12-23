<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\CreditsApplied;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalTaxCredit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\BuildsASale;
use Tests\Support\RunsATaxLedger;
use Tests\TestCase;

/**
 * A credit against a computed liability — V4 R10.16.
 *
 * Every liability here is computed: a rate somebody approved, on a sale the mirror holds. The
 * credits come through the register, approval and all. A test that handed the engine a figure of
 * its own would pass while the tax position went on ignoring the register entirely.
 *
 * The sale is 10,000 and the rate 5 per cent, so the estimate is 500. Odoo posted 480, and that is
 * deliberate: a credit has to be taken from what the rule says and not from what was recorded.
 */
final class TaxCreditTest extends TestCase
{
    use BuildsAnApprovedRule, BuildsASale, RefreshDatabase, RunsATaxLedger;

    private const QUARTER = ['from' => '2026-01-01', 'to' => '2026-03-31'];

    private const IN_THE_QUARTER = ['period_from' => '2026-01-01', 'period_to' => '2026-03-31'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedATaxLedger();
    }

    // ------------------------------------------------------------------ the three figures

    #[Test]
    public function an_approved_credit_reduces_the_computed_liability_and_all_three_figures_are_shown(): void
    {
        $this->aQuarterEstimatedAt500();
        $credit = $this->credit('120');

        $position = $this->position();
        $block = $position['credits'];

        $this->assertThreeFigures('500.000', '120.000', '380.000', $block);
        self::assertSame('0.000', $block['credit_unused']['value']);
        self::assertSame([$credit], array_column($block['counted'], 'credit_id'));
        self::assertSame('120.000', $block['counted'][0]['amount']['value']);
        self::assertSame([], $block['review_required']);
        self::assertSame([], $block['excluded']);

        // The estimate the rest of the position is about does not move. It is what is compared
        // with the tax Odoo posted, and a credit is no reason for the two to disagree.
        self::assertSame('500.000', $position['figures']['tax_estimated']['value']);
    }

    /** Nothing about a credit is more certain than the estimate it is taken from. */
    #[Test]
    public function every_figure_in_the_block_is_an_estimate_with_its_basis_in_both_languages(): void
    {
        $this->aQuarterEstimatedAt500();
        $this->credit('120');

        $block = $this->position()['credits'];

        foreach (['liability_before_credits', 'credits_applied', 'liability_after_credits', 'credit_unused'] as $figure) {
            self::assertSame(Metric::ESTIMATED, $block[$figure]['state'], $figure);
            self::assertSame('KWD', $block[$figure]['currency'], $figure);
            self::assertNotSame('', $block[$figure]['basis'], $figure);
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $block[$figure]['basis_ar'], $figure);
        }

        // The estimate said how much of the period it covered, and the figure somebody is most
        // likely to copy out of here has to carry that with it.
        self::assertStringContainsString('shapes of sale in the period', $block['liability_after_credits']['basis']);
    }

    /**
     * The three numbers a reader sees have to subtract. The estimate here is 500.5005 and the
     * credit 100.0005 at the column's six places; each rounded on its own, the difference would
     * print as 400.500 beside 500.501 and 100.001, or as 400.501 — whichever, one of the three
     * would look wrong to somebody checking it with a pencil.
     */
    #[Test]
    public function the_figures_add_up_as_they_are_printed(): void
    {
        $this->aQuarterEstimatedAt('10010.010');
        $this->credit('100.0005');

        $block = $this->position()['credits'];

        $this->assertThreeFigures('500.501', '100.001', '400.500', $block);
        self::assertSame(
            $block['liability_before_credits']['value'],
            bcadd($block['credits_applied']['value'], $block['liability_after_credits']['value'], 3),
        );
    }

    #[Test]
    public function several_credits_add_up_and_each_is_listed(): void
    {
        $this->aQuarterEstimatedAt500();
        $first = $this->credit('120');
        $second = $this->credit('80.250', ['period_from' => '2026-02-01', 'period_to' => '2026-02-28']);

        $block = $this->position()['credits'];

        $this->assertThreeFigures('500.000', '200.250', '299.750', $block);
        self::assertSame([$first, $second], array_column($block['counted'], 'credit_id'));
    }

    // ------------------------------------------------------------------ eligibility

    #[Test]
    public function a_credit_of_uncertain_eligibility_is_left_out_of_the_figure_and_put_up_for_review(): void
    {
        $this->aQuarterEstimatedAt500();
        $settled = $this->credit('50');
        $uncertain = $this->credit('120', ['eligibility' => LegalTaxCredit::UNCERTAIN]);

        $block = $this->position()['credits'];

        $this->assertThreeFigures('500.000', '50.000', '450.000', $block);
        self::assertSame([$settled], array_column($block['counted'], 'credit_id'));
        self::assertSame([$uncertain], array_column($block['review_required'], 'credit_id'));

        // What it would come to, and why it did not count, so that somebody can go and settle it.
        $row = $block['review_required'][0];
        self::assertSame('120.000', $row['amount']['value']);
        self::assertStringContainsString('fixture adviser', $row['amount']['basis']);
        self::assertSame([CreditsApplied::ELIGIBILITY_UNCERTAIN], array_column($row['reasons'], 'code'));
        self::assertStringContainsString('reduces nothing until somebody does', $row['reasons'][0]['reason']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $row['reasons'][0]['reason_ar']);

        self::assertStringContainsString('Waiting for their eligibility to be settled: 1.', $block['credits_applied']['basis']);
    }

    /** With nothing else on the register, the figure is a nought that says why it is one. */
    #[Test]
    public function an_uncertain_credit_on_its_own_reduces_nothing(): void
    {
        $this->aQuarterEstimatedAt500();
        $this->credit('120', ['eligibility' => LegalTaxCredit::UNCERTAIN]);

        $block = $this->position()['credits'];

        $this->assertThreeFigures('500.000', '0.000', '500.000', $block);
        self::assertCount(1, $block['review_required']);
        self::assertStringContainsString('Approved credits counted: 0.', $block['credits_applied']['basis']);
        self::assertStringContainsString('Waiting for their eligibility to be settled: 1.', $block['credits_applied']['basis']);
    }

    /**
     * Settling the doubt is a revision, and a revision counts once somebody approved it. Otherwise
     * whoever may propose could lower the figure by answering the question themselves.
     */
    #[Test]
    public function settling_the_eligibility_lowers_the_figure_only_once_it_is_approved(): void
    {
        $this->aQuarterEstimatedAt500();
        $uncertain = $this->credit('120', ['eligibility' => LegalTaxCredit::UNCERTAIN]);
        $settled = $this->revise(self::CREDITS, $uncertain, '120', ['eligibility' => LegalTaxCredit::ELIGIBLE]);

        $pending = $this->position()['credits'];
        $this->assertThreeFigures('500.000', '0.000', '500.000', $pending);
        self::assertSame([$uncertain], array_column($pending['review_required'], 'credit_id'));

        $this->carry(self::CREDITS, $settled);

        $decided = $this->position()['credits'];
        $this->assertThreeFigures('500.000', '120.000', '380.000', $decided);
        self::assertSame([$settled], array_column($decided['counted'], 'credit_id'));
        self::assertSame([], $decided['review_required']);
    }

    #[Test]
    public function a_credit_the_business_is_not_entitled_to_is_named_and_not_applied(): void
    {
        $this->aQuarterEstimatedAt500();
        $refused = $this->credit('120', ['eligibility' => LegalTaxCredit::INELIGIBLE]);

        $block = $this->position()['credits'];

        $this->assertThreeFigures('500.000', '0.000', '500.000', $block);
        $this->assertExcluded($block, $refused, [CreditsApplied::INELIGIBLE]);
        self::assertSame([], $block['review_required'], 'a settled answer asks nobody for anything');
    }

    // ------------------------------------------------------------------ what is on the register

    /**
     * The three states that are not an approval. A proposal is a request, and a business whose
     * estimate fell because somebody asked for something would be reading a figure nobody decided.
     */
    #[Test]
    public function a_credit_nobody_approved_is_not_on_the_register(): void
    {
        $this->aQuarterEstimatedAt500();
        $this->propose(self::CREDITS, '120', self::IN_THE_QUARTER);
        $this->close(self::CREDITS, $this->propose(self::CREDITS, '130', self::IN_THE_QUARTER), 'reject')->assertOk();
        $this->close(self::CREDITS, $this->propose(self::CREDITS, '140', self::IN_THE_QUARTER), 'withdraw')->assertOk();

        $block = $this->position()['credits'];

        self::assertSame(Unavailable::NO_CREDIT_ON_REGISTER, $block['credits_applied']['reason']);
        self::assertSame('500.000', $block['liability_after_credits']['value']);
        self::assertSame([[], [], []], [$block['counted'], $block['review_required'], $block['excluded']]);
    }

    /** Not a nought: nobody has looked, and a nought would say that somebody had. */
    #[Test]
    public function an_empty_register_is_not_a_measured_nought(): void
    {
        $this->aQuarterEstimatedAt500();

        $block = $this->position()['credits'];

        foreach (['credits_applied', 'credit_unused'] as $figure) {
            self::assertSame(Metric::UNAVAILABLE, $block[$figure]['state'], $figure);
            self::assertSame(Unavailable::NO_CREDIT_ON_REGISTER, $block[$figure]['reason'], $figure);
            self::assertNull($block[$figure]['value'], $figure);
        }

        self::assertSame('500.000', $block['liability_before_credits']['value']);
        self::assertSame('500.000', $block['liability_after_credits']['value']);
        self::assertStringContainsString('No credit against this tax is on the register', $block['liability_after_credits']['basis']);
    }

    #[Test]
    public function a_credit_and_its_replacement_are_never_both_counted(): void
    {
        $this->aQuarterEstimatedAt500();
        $old = $this->credit('120');
        $new = $this->carry(self::CREDITS, $this->revise(self::CREDITS, $old, '90'));

        $block = $this->position()['credits'];

        $this->assertThreeFigures('500.000', '90.000', '410.000', $block);
        self::assertSame([$new], array_column($block['counted'], 'credit_id'));
    }

    /** Asked by somebody who runs both and has asked to see both, so the scope hides neither. */
    #[Test]
    public function another_business_s_credit_is_nowhere_in_the_answer(): void
    {
        $this->aQuarterEstimatedAt500();

        // A second business in the same installation, run by its own people.
        [$mine, $company, $staff] = [$this->entity, $this->company, $this->staff];
        $this->company = Company::query()->withoutGlobalScopes()->where('currency_code', 'AED')->firstOrFail();
        $this->staff = [];
        $this->entity = $this->anEntityOwning($this->company, 'Second Fixture FZ-LLC');
        $this->credit('333');
        $both = $this->userWithEverything([(int) $company->id, (int) $this->company->id]);
        [$this->entity, $this->company, $this->staff] = [$mine, $company, $staff];

        $body = json_encode(
            $this->position([...self::QUARTER, 'entities' => 'all'], $both)['credits'],
            JSON_THROW_ON_ERROR,
        );

        self::assertStringNotContainsString('333', $body);
        self::assertStringContainsString(Unavailable::NO_CREDIT_ON_REGISTER, $body);
    }

    // ------------------------------------------------------------------ more than there is to take

    #[Test]
    public function credits_beyond_the_estimate_take_it_to_nought_and_the_rest_is_named_as_unused(): void
    {
        $this->aQuarterEstimatedAt500();
        $this->credit('300');
        $this->credit('350');

        $block = $this->position()['credits'];

        $this->assertThreeFigures('500.000', '500.000', '0.000', $block);
        self::assertSame('150.000', $block['credit_unused']['value']);
        self::assertStringContainsString('more than the estimate', $block['credits_applied']['basis']);
        self::assertStringContainsString('not stated by any approved rule', $block['credit_unused']['basis']);
    }

    /** More came back than was sold, so the estimate is already below nought. */
    #[Test]
    public function an_estimate_below_nought_is_not_taken_further(): void
    {
        $this->aRateOf('5');
        $this->sell('1000.000', '50.000');
        $this->sell('3000.000', '150.000', 'out_refund', sign: -1);
        $this->credit('120');

        $block = $this->position()['credits'];

        $this->assertThreeFigures('-100.000', '0.000', '-100.000', $block);
        self::assertSame('120.000', $block['credit_unused']['value']);
        self::assertStringContainsString('not above nought', $block['credits_applied']['basis']);
    }

    // ------------------------------------------------------------------ credits that do not fit

    /** @return iterable<string, array{0: string, 1: string}> */
    public static function periodsThatRunOutsideTheQuarter(): iterable
    {
        yield 'the half year around it' => ['2026-01-01', '2026-06-30'];
        yield 'starting a day before it' => ['2025-12-31', '2026-03-31'];
        yield 'ending a day after it' => ['2026-01-01', '2026-04-01'];
        yield 'touching its last day only' => ['2026-03-31', '2026-04-30'];
        yield 'touching its first day only' => ['2025-12-01', '2026-01-01'];
    }

    #[Test]
    #[DataProvider('periodsThatRunOutsideTheQuarter')]
    public function a_credit_that_runs_outside_the_period_is_named_and_not_divided(string $from, string $to): void
    {
        $this->aQuarterEstimatedAt500();
        $credit = $this->credit('120', ['period_from' => $from, 'period_to' => $to]);

        $block = $this->position()['credits'];

        $this->assertThreeFigures('500.000', '0.000', '500.000', $block);
        $this->assertExcluded($block, $credit, [CreditsApplied::COVERS_A_DIFFERENT_PERIOD]);

        // Asked about a period that holds all of it, it counts. The days it covers were the whole
        // of the objection.
        $whole = $this->position(['from' => '2025-12-01', 'to' => '2026-06-30'])['credits'];
        self::assertSame([$credit], array_column($whole['counted'], 'credit_id'));
        self::assertSame('120.000', $whole['credits_applied']['value']);
    }

    #[Test]
    public function a_credit_for_another_period_altogether_is_not_this_period_s_business(): void
    {
        $this->aQuarterEstimatedAt500();
        $this->credit('120', ['period_from' => '2025-10-01', 'period_to' => '2025-12-31']);
        $this->credit('130', ['period_from' => '2026-04-01', 'period_to' => '2026-06-30']);

        self::assertSame(
            Unavailable::NO_CREDIT_ON_REGISTER,
            $this->position()['credits']['credits_applied']['reason'],
        );
    }

    #[Test]
    public function a_credit_in_another_currency_or_jurisdiction_is_named_and_not_applied(): void
    {
        $this->aQuarterEstimatedAt500();
        $elsewhere = Jurisdiction::query()->create([
            'code' => 'KW',
            'level' => 'country',
            'country_code' => 'KW',
            'name' => 'Kuwait',
            'name_ar' => 'الكويت',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);

        $inDirhams = $this->credit('120', ['currency_code' => 'AED']);
        $inKuwait = $this->credit('130', ['jurisdiction_id' => (int) $elsewhere->id]);

        $block = $this->position()['credits'];

        $this->assertThreeFigures('500.000', '0.000', '500.000', $block);
        $this->assertExcluded($block, $inDirhams, [CreditsApplied::ANOTHER_CURRENCY]);
        $this->assertExcluded($block, $inKuwait, [CreditsApplied::ANOTHER_JURISDICTION]);

        // In the currency it was claimed in, and not converted into the estimate's.
        self::assertSame(['AED', '120.00'], [
            $block['excluded'][0]['amount']['currency'],
            $block['excluded'][0]['amount']['value'],
        ]);
    }

    /** Somebody about to go and settle it should know that settling it is not enough. */
    #[Test]
    public function a_credit_with_two_things_against_it_says_both(): void
    {
        $this->aQuarterEstimatedAt500();
        $this->credit('120', ['eligibility' => LegalTaxCredit::UNCERTAIN, 'currency_code' => 'AED']);

        $block = $this->position()['credits'];

        self::assertSame([], $block['excluded']);
        self::assertSame(
            [CreditsApplied::ELIGIBILITY_UNCERTAIN, CreditsApplied::ANOTHER_CURRENCY],
            array_column($block['review_required'][0]['reasons'], 'code'),
        );
    }

    /**
     * Two companies that keep their books in different currencies and an entity that states none:
     * there is no estimate to take anything from, and no currency for a credit to match.
     */
    #[Test]
    public function with_no_single_currency_nothing_is_applied(): void
    {
        $this->aQuarterEstimatedAt500();
        $credit = $this->credit('120');

        $this->link($this->entity, Company::query()->withoutGlobalScopes()->where('currency_code', 'AED')->firstOrFail());
        $this->entity->forceFill(['functional_currency' => null])->save();

        // Somebody who reaches both companies, because an entity is only served to a reader who does.
        $block = $this->position(reader: $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE],
            Company::query()->withoutGlobalScopes()->pluck('id')->map(intval(...))->all(),
        ))['credits'];

        foreach (['liability_before_credits', 'credits_applied', 'liability_after_credits', 'credit_unused'] as $figure) {
            self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $block[$figure]['reason'], $figure);
        }

        $this->assertExcluded($block, $credit, [CreditsApplied::LIABILITY_CURRENCY_UNKNOWN]);
    }

    // ------------------------------------------------------------------ no liability to reduce

    /** The estimate's own reason stands for the block, because it is the one that says what to do. */
    #[Test]
    public function with_no_estimate_the_credit_is_still_listed_and_the_figures_say_why_there_are_none(): void
    {
        $this->sell('10000.000', '480.000');
        $credit = $this->credit('120');

        $block = $this->position()['credits'];

        foreach (['liability_before_credits', 'credits_applied', 'liability_after_credits', 'credit_unused'] as $figure) {
            self::assertSame(Unavailable::NO_RATE_RULE_IN_FORCE, $block[$figure]['reason'], $figure);
            self::assertNull($block[$figure]['value'], $figure);
        }

        self::assertSame([$credit], array_column($block['counted'], 'credit_id'));
    }

    // ------------------------------------------------------------------ who may see it

    /**
     * The whole block. The lists carry amounts as the figures do, and an empty list would tell a
     * reader who may not see them that there are none.
     */
    #[Test]
    public function without_the_exposure_grant_the_figures_and_the_lists_are_both_withheld(): void
    {
        $this->aQuarterEstimatedAt500();
        $this->credit('121');
        $this->credit('122', ['eligibility' => LegalTaxCredit::UNCERTAIN]);
        $this->credit('123', ['eligibility' => LegalTaxCredit::INELIGIBLE]);

        $reader = $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE],
            [(int) $this->company->id],
        );

        $position = $this->position(reader: $reader);
        $block = $position['credits'];

        self::assertSame('480.000', $position['figures']['tax_collected']['value'], 'this reader does see the record');

        foreach (['liability_before_credits', 'credits_applied', 'liability_after_credits', 'credit_unused'] as $figure) {
            self::assertSame(Unavailable::NOT_PERMITTED, $block[$figure]['reason'], $figure);
            self::assertSame(['permission' => Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE], $block[$figure]['meta'], $figure);
        }

        self::assertNull($block['counted']);
        self::assertNull($block['review_required']);
        self::assertNull($block['excluded']);

        $body = json_encode($position, JSON_THROW_ON_ERROR);

        foreach (['121.000', '122.000', '123.000', 'fixture adviser'] as $private) {
            self::assertStringNotContainsString($private, $body);
        }
    }

    /** Usually the number on an authority's letter. That it exists is served; what it is is not. */
    #[Test]
    public function the_reference_on_the_evidence_is_never_served(): void
    {
        $this->aQuarterEstimatedAt500();
        $this->credit('120', ['evidence_kind' => 'assessment_letter', 'evidence_reference' => 'FIXTURE-REF-0001']);

        $block = $this->position()['credits'];

        self::assertSame('assessment_letter', $block['counted'][0]['evidence_kind']);
        self::assertTrue($block['counted'][0]['evidence_is_referenced']);
        self::assertStringNotContainsString('FIXTURE-REF-0001', json_encode($block, JSON_THROW_ON_ERROR));
    }

    // ------------------------------------------------------------------ which tax

    /**
     * The estimate is tax on sales. What a business pays an authority is that less the tax it paid
     * on its purchases, so "after credits" on this tax is a figure somebody could easily pay by
     * mistake.
     */
    #[Test]
    public function the_sales_tax_says_that_what_is_left_is_not_the_amount_payable(): void
    {
        $this->aQuarterEstimatedAt500();
        $this->credit('120');

        $block = $this->position()['credits'];

        self::assertStringContainsString('not the amount payable', $block['note']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $block['note_ar']);
        self::assertStringContainsString('not the amount payable', $block['liability_after_credits']['basis']);
        self::assertStringContainsString($block['note_ar'], $block['liability_after_credits']['basis_ar']);
    }

    #[Test]
    public function a_credit_against_another_tax_reduces_that_tax_and_not_this_one(): void
    {
        $this->aQuarterEstimatedAt500();
        $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::RATE,
            ['rate' => '10', 'unit' => 'percent', 'tax' => TaxType::WITHHOLDING],
            key: 'withholding.standard',
            packCode: 'FIX.withholding',
            topic: 'withholding_tax',
        );

        $foreign = $this->aCustomer((int) $this->company->odoo_connection_id, (int) $this->company->id, country: 'IN');
        $this->sell('2000.000', null, 'in_invoice', on: ['customer' => $foreign]);

        $credit = $this->credit('75', ['tax_type' => TaxType::WITHHOLDING]);

        self::assertSame(
            Unavailable::NO_CREDIT_ON_REGISTER,
            $this->position()['credits']['credits_applied']['reason'],
        );

        $withholding = $this->otherTaxes()[TaxType::WITHHOLDING];

        $this->assertThreeFigures('200.000', '75.000', '125.000', $withholding['credits']);
        self::assertSame('200.000', $withholding['estimated']['value']);
        self::assertSame([$credit], array_column($withholding['credits']['counted'], 'credit_id'));
        self::assertNull($withholding['credits']['note'], 'the sales tax\'s caution is the sales tax\'s');
    }

    /** A credit against a tax this platform cannot estimate has nothing to be taken from. */
    #[Test]
    public function a_credit_against_a_tax_with_no_base_is_listed_and_applied_to_nothing(): void
    {
        $credit = $this->credit('75', ['tax_type' => TaxType::CORPORATE_INCOME]);

        $taxes = $this->otherTaxes();
        $income = $taxes[TaxType::CORPORATE_INCOME]['credits'];

        foreach (['liability_before_credits', 'credits_applied', 'liability_after_credits', 'credit_unused'] as $figure) {
            self::assertSame(Unavailable::BASE_NOT_MIRRORED, $income[$figure]['reason'], $figure);
        }

        self::assertSame([$credit], array_column($income['counted'], 'credit_id'));

        // And the taxes nobody claimed against say that instead.
        self::assertSame(
            Unavailable::NO_CREDIT_ON_REGISTER,
            $taxes[TaxType::PAYROLL]['credits']['credits_applied']['reason'],
        );
    }

    #[Test]
    public function the_other_taxes_withhold_the_block_from_the_same_readers(): void
    {
        $this->credit('121', ['tax_type' => TaxType::CORPORATE_INCOME]);

        $taxes = $this->otherTaxes($this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE],
            [(int) $this->company->id],
        ));

        foreach ($taxes as $tax => $row) {
            self::assertSame(Unavailable::NOT_PERMITTED, $row['credits']['credits_applied']['reason'], $tax);
            self::assertNull($row['credits']['counted'], $tax);
        }

        self::assertStringNotContainsString('121.000', json_encode($taxes, JSON_THROW_ON_ERROR));
    }

    // ------------------------------------------------------------------ fixtures

    private function aQuarterEstimatedAt500(): void
    {
        $this->aRateOf('5');
        $this->sell('10000.000', '480.000');
    }

    private function aQuarterEstimatedAt(string $base): void
    {
        $this->aRateOf('5');
        $this->sell($base, '480.000');
    }

    private function aRateOf(string $rate): void
    {
        $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::RATE,
            ['rate' => $rate, 'unit' => 'percent', 'tax' => TaxType::VAT],
            key: 'vat.standard',
            packCode: 'FIX.vat',
        );
    }

    /** @param  array<string, ?int>  $on */
    private function sell(string $base, ?string $tax, string $moveType = 'out_invoice', int $sign = 1, array $on = []): void
    {
        $this->aSale(
            connectionId: (int) $this->company->odoo_connection_id,
            companyId: (int) $this->company->id,
            moveType: $moveType,
            base: $base,
            tax: $tax,
            sign: $sign,
            on: $on,
        );
    }

    /**
     * A credit on the register, by the road there is: proposed, asked for, decided and spent.
     *
     * @param  array<string, mixed>  $with
     */
    private function credit(string $amount, array $with = []): int
    {
        return $this->carried(self::CREDITS, $amount, [...self::IN_THE_QUARTER, ...$with]);
    }

    /**
     * @param  array{from: string, to: string}  $period
     * @return array<string, mixed>
     */
    private function position(array $period = self::QUARTER, ?User $reader = null): array
    {
        return $this->asked('tax-position', $period, $reader);
    }

    /** @return array<string, array<string, mixed>> */
    private function otherTaxes(?User $reader = null): array
    {
        return $this->asked('other-taxes', self::QUARTER, $reader)['taxes'];
    }

    /**
     * @param  array{from: string, to: string}  $period
     * @return array<string, mixed>
     */
    private function asked(string $what, array $period, ?User $reader): array
    {
        return $this->actingAs($reader ?? $this->staff('reader'))
            ->getJson('/api/v1/legal/entities/'.$this->entity->id.'/'.$what.'?'.http_build_query($period))
            ->assertOk()
            ->json('data');
    }

    /** @param  array<string, mixed>  $block */
    private function assertThreeFigures(string $before, string $applied, string $after, array $block): void
    {
        self::assertSame(
            ['before' => $before, 'applied' => $applied, 'after' => $after],
            [
                'before' => $block['liability_before_credits']['value'],
                'applied' => $block['credits_applied']['value'],
                'after' => $block['liability_after_credits']['value'],
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  list<string>  $reasons
     */
    private function assertExcluded(array $block, int $credit, array $reasons): void
    {
        $row = collect($block['excluded'])->firstWhere('credit_id', $credit);

        self::assertNotNull($row, "credit {$credit} was left out and not named");
        self::assertSame($reasons, array_column($row['reasons'], 'code'));

        foreach ($row['reasons'] as $reason) {
            self::assertNotSame('', $reason['reason']);
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $reason['reason_ar']);
        }
    }
}
