<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Simulation\LawfulPlanning;
use App\Domain\Legal\Simulation\LegalScenarioDefinition;
use App\Domain\Legal\Simulation\LegalScenarioType;
use App\Domain\Legal\Simulation\ScenarioOutcome;
use App\Domain\Legal\Simulation\SimulatedBasis;
use App\Domain\Legal\Simulation\SimulationGuard;
use App\Domain\Legal\Tax\TaxType;
use App\Models\AuditLog;
use App\Models\Jurisdiction;
use App\Models\LegalRuleVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\TestCase;

/**
 * What a §20 scenario publishes, and what it refuses to publish — V4 R20.12, R20.14, R20.18,
 * R20.19, R20.20, R20.23, R20.24.
 *
 * Every case here is a test of the same sentence of §35, applied to a different block: **unknown is
 * not compliant, missing is not zero, and a potential penalty is not an imposed penalty.** Those
 * three are easy to agree with and easy to break, because in each case the dishonest answer is the
 * one that renders more cleanly — nought per cent withholding, an empty obligation list, a penalty
 * figure with no qualifier. Each of them is also, in each case, the answer an owner would act on.
 */
final class LegalSimulationOutcomeTest extends TestCase
{
    use BuildsAnApprovedRule, RefreshDatabase;

    private const AS_OF = '2026-06-15';

    private Jurisdiction $jurisdiction;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();

        $this->jurisdiction = Jurisdiction::query()->create([
            'code' => 'AE',
            'level' => 'country',
            'country_code' => 'AE',
            'name' => 'United Arab Emirates',
            'name_ar' => 'الإمارات العربية المتحدة',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    // ─────────────────────────── R20.14: the threshold comparison ────────────────────────────

    #[Test]
    public function a_jurisdiction_with_no_threshold_rule_answers_unknown_and_not_not_crossed(): void
    {
        /*
         * R20.14's own acceptance. "Not crossed" is a finding about a limit; this is the absence of a
         * limit to be found against, and the two must not render alike — because one needs no action
         * and the other needs somebody to curate a jurisdiction.
         */
        $outcome = $this->outcome($this->definition(LegalScenarioType::THRESHOLD_CROSSING));

        self::assertCount(1, $outcome['legal_impact']);

        $entry = $outcome['legal_impact'][0];
        self::assertNull($entry['rule_version_id']);
        self::assertArrayNotHasKey('crossed', $entry);

        /** @var Metric $unavailable */
        $unavailable = $entry['unavailable'];
        self::assertSame(Metric::UNAVAILABLE, $unavailable->state);
        self::assertSame(Unavailable::NO_LEGAL_COVERAGE, $unavailable->reason);
        self::assertStringContainsString('not the same as not crossing', (string) $unavailable->detail);
        self::assertStringContainsString('ليس كعدم التجاوز', (string) $unavailable->detailAr);

        // And no risk is asserted from an absence: a crossing nobody can test raises no finding.
        self::assertSame([], $outcome['risks']);
        self::assertSame([], $outcome['rule_versions']);
    }

    #[Test]
    public function a_supposed_turnover_at_the_limit_is_crossed_and_one_below_it_is_not(): void
    {
        // The boundary, both sides of it. A threshold is "at or above", and an off-by-one here is a
        // registration obligation reported a dirham early or a dirham late.
        $this->threshold('375000');

        $at = $this->outcome($this->definition(LegalScenarioType::THRESHOLD_CROSSING, ['supposed_turnover' => '375000']));
        $below = $this->outcome($this->definition(LegalScenarioType::THRESHOLD_CROSSING, ['supposed_turnover' => '374999.99']));
        $above = $this->outcome($this->definition(LegalScenarioType::THRESHOLD_CROSSING, ['supposed_turnover' => '375000.01']));

        self::assertTrue($this->threshold_entry($at)['crossed']);
        self::assertFalse($this->threshold_entry($below)['crossed']);
        self::assertTrue($this->threshold_entry($above)['crossed']);

        // Headroom is exact decimal in the limit's own currency, and signed so that the reading is
        // unambiguous: positive is room left, negative is the amount it is exceeded by.
        self::assertSame('0.01', $this->threshold_entry($below)['headroom']->money()?->toResponseString());
        self::assertSame('-0.01', $this->threshold_entry($above)['headroom']->money()?->toResponseString());

        // Crossed is a fact about two numbers. The note says so and never says "must register",
        // because applicability is decided from evidence this scenario does not gather.
        self::assertStringContainsString('depends on this rule\'s applicability', $this->threshold_entry($at)['note']);
        self::assertStringNotContainsStringIgnoringCase('must register', $this->threshold_entry($at)['note']);
    }

    #[Test]
    public function a_limit_in_one_currency_is_never_compared_against_a_figure_in_another(): void
    {
        /*
         * The conversion needs a rate, and a statutory limit crossed on the strength of an unstated
         * rate is a registration obligation this platform invented. Refused with both units named —
         * the discipline `ThresholdPosition` and `RuleEvaluator` apply to the same comparison.
         */
        $this->threshold('375000');

        $outcome = $this->outcome($this->definition(LegalScenarioType::THRESHOLD_CROSSING, [
            'supposed_turnover' => '9999999',
            'currency' => 'KWD',
        ]));

        $entry = $this->threshold_entry($outcome);

        self::assertNull($entry['crossed'], 'a cross-currency comparison was made anyway');

        /** @var Metric $unavailable */
        $unavailable = $entry['unavailable'];
        self::assertSame(Unavailable::UNITS_DO_NOT_CONVERT, $unavailable->reason);
        self::assertSame('AED', $unavailable->meta['limit_currency']);
        self::assertSame('KWD', $unavailable->meta['supposed_currency']);
    }

    #[Test]
    public function a_crossing_raises_a_potential_penalty_that_is_never_an_imposed_one(): void
    {
        /*
         * R20.19: *"a test asserts no scenario result ever labels a simulated exposure as imposed,
         * confirmed or determined."* §35 says it in five words — a potential penalty is not an
         * imposed penalty — and `Stratum`'s four strata, restated in `RiskVocabulary`, are the
         * vocabulary that keeps them apart.
         */
        $this->threshold('375000', publish: false);
        $penalty = $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::PENALTY,
            ['amount' => '10000', 'unit' => 'currency:AED', 'basis' => 'Late registration'],
            key: 'vat.registration.penalty',
            packCode: 'AE.vat',
        );

        $outcome = $this->outcome($this->definition(LegalScenarioType::THRESHOLD_CROSSING, [
            'supposed_turnover' => '500000',
        ]));

        self::assertCount(1, $outcome['risks']);
        $risk = $outcome['risks'][0];

        self::assertSame(RiskVocabulary::HIGH, $risk['severity']);
        self::assertSame(RiskVocabulary::POSSIBLE, $risk['determination']);

        // `assumed`, which is the weakest of the four claims a figure may rest on — never `actual`
        // or `confirmed`, the two that mean an authority has acted.
        self::assertSame(RiskVocabulary::ASSUMED, $risk['penalty_basis']);
        self::assertNotSame(RiskVocabulary::IMPOSED, $risk['penalty_basis']);
        self::assertNotSame(RiskVocabulary::AGREED, $risk['penalty_basis']);
        self::assertFalse($risk['is_imposed']);
        self::assertFalse($risk['is_determined']);

        self::assertSame('10000.00', $risk['potential_penalty']->money()?->toResponseString());
        self::assertSame((int) $penalty->id, $risk['potential_penalty']->meta['rule_version_id']);

        /*
         * And no likelihood. §21 asks for it as its own value, R21.17 for it to be independent of
         * severity, and nothing in a supposition supports one: a band asserted here would be this
         * platform guessing whether the owner's own plan will happen.
         */
        self::assertNull($risk['likelihood']);
        self::assertStringContainsString('supposes a figure', (string) $risk['likelihood_reason']);
        self::assertNotSame('', trim((string) $risk['likelihood_reason_ar']));
    }

    #[Test]
    public function a_crossing_with_no_penalty_rule_reports_no_coverage_rather_than_no_penalty(): void
    {
        $this->threshold('375000');

        $outcome = $this->outcome($this->definition(LegalScenarioType::THRESHOLD_CROSSING, [
            'supposed_turnover' => '500000',
        ]));

        /** @var Metric $exposure */
        $exposure = $outcome['risks'][0]['potential_penalty'];

        // Not a zero and not an omission. A penalty nobody has recorded is a gap in the pack, and a
        // screen showing nothing there says the crossing is free.
        self::assertSame(Metric::UNAVAILABLE, $exposure->state);
        self::assertSame(Unavailable::NO_LEGAL_COVERAGE, $exposure->reason);
    }

    // ────────────────────────────── R20.12: the distribution ─────────────────────────────────

    #[Test]
    public function withholding_on_a_distribution_is_exact_and_cites_the_rule_it_came_from(): void
    {
        $rate = $this->rateRule('5', 'withholding.dividends');

        $outcome = $this->outcome($this->definition(LegalScenarioType::DIVIDENDS, [
            'distribution_amount' => '1000000.555',
            'currency' => 'AED',
        ]));

        /** @var Metric $liability */
        $liability = $outcome['tax']['liability'];

        // 1,000,000.555 × 5 ÷ 100 = 50,000.02775 — multiplied first and divided once, then rounded to
        // the currency's own scale at presentation and nowhere before.
        self::assertTrue($liability->isEstimated());
        self::assertSame('50000.03', $liability->money()?->toResponseString());
        self::assertSame('1000000.555', $liability->meta['base']);
        self::assertSame('5', $liability->meta['rate_percent']);
        self::assertSame((int) $rate->id, $liability->meta['rule_version_id']);

        // The trace says which half of the figure somebody typed and which came from an approved
        // rule. A reader weighing it needs to know, and nothing else on the payload tells them.
        self::assertCount(1, $outcome['tax']['trace']);
        self::assertTrue($outcome['tax']['trace'][0]['base_is_an_assumption']);
        self::assertTrue($outcome['tax']['trace'][0]['rate_is_from_an_approved_rule']);
        self::assertSame('withholding.dividends', $outcome['tax']['trace'][0]['rule_key']);
        self::assertNotSame([], $outcome['tax']['trace'][0]['source_version_ids']);
        self::assertFalse($outcome['tax']['trace'][0]['is_ai_proposed']);

        // And the net to the shareholder, from the same two figures rather than a second sum.
        self::assertSame('950000.53', $outcome['legal_impact'][0]['net_to_shareholder']->money()?->toResponseString());
        self::assertSame(TaxType::WITHHOLDING, $outcome['legal_impact'][0]['tax_type']);
    }

    #[Test]
    public function a_distribution_with_no_withholding_rule_in_force_is_unknown_and_not_nought(): void
    {
        /*
         * R20.12's own acceptance, and the specific lie it prevents: nought per cent is a statement
         * that the distribution is untaxed, and an owner reading it would distribute on the strength
         * of it.
         */
        $outcome = $this->outcome($this->definition(LegalScenarioType::DIVIDENDS, [
            'distribution_amount' => '1000000',
            'currency' => 'AED',
        ]));

        /** @var Metric $liability */
        $liability = $outcome['tax']['liability'];

        self::assertSame(Metric::UNAVAILABLE, $liability->state);
        self::assertSame(Unavailable::NO_LEGAL_COVERAGE, $liability->reason);
        self::assertStringContainsString('is not a withholding of nought', (string) $liability->detail);
        self::assertStringContainsString('ليس استقطاعاً بصفر', (string) $liability->detailAr);
        self::assertSame([], $outcome['tax']['trace']);
    }

    #[Test]
    public function two_withholding_rates_in_force_are_refused_rather_than_chosen_between(): void
    {
        /*
         * Which of two approved rates applies depends on facts about the recipient — residence, a
         * treaty position — that this scenario does not hold. `RateDecision` publishes
         * `several_rates_apply` for the same situation on a measured sale, and picking the first or
         * the lower one here would be this platform making a determination.
         */
        $this->rateRule('5', 'withholding.dividends', publish: false);
        $this->rateRule('10', 'withholding.dividends.nonresident');

        $outcome = $this->outcome($this->definition(LegalScenarioType::DIVIDENDS, [
            'distribution_amount' => '1000000',
            'currency' => 'AED',
        ]));

        self::assertSame(Metric::UNAVAILABLE, $outcome['tax']['liability']->state);
        self::assertStringContainsString('2 approved rules', (string) $outcome['legal_impact'][0]['note']);
        self::assertStringContainsString('لا يُطبَّق', (string) $outcome['legal_impact'][0]['note_ar']);
        self::assertSame([], $outcome['tax']['trace']);
    }

    #[Test]
    public function a_vat_rate_is_not_read_as_a_withholding_rate(): void
    {
        // The tax type comes from `TaxType::of()`, which recovers what the curator already said —
        // from the outcome's own field, or from the rule key's first segment. A standard VAT rate
        // applied to a distribution would be an estimate simply larger than the law asks for, with
        // every rule version cited correctly underneath it.
        $this->rateRule('5', 'vat.standard');

        $outcome = $this->outcome($this->definition(LegalScenarioType::DIVIDENDS, [
            'distribution_amount' => '1000000',
            'currency' => 'AED',
        ]));

        self::assertSame(Metric::UNAVAILABLE, $outcome['tax']['liability']->state);
        self::assertSame(Unavailable::NO_LEGAL_COVERAGE, $outcome['tax']['liability']->reason);
    }

    #[Test]
    public function a_distribution_reports_that_distributable_reserves_were_not_tested(): void
    {
        // R20.12 asks for the distributable-reserve constraint. This platform mirrors no reserve, so
        // the constraint is published as a named unknown rather than left out — the owner sees that
        // it exists and that this scenario has not tested it.
        $this->rateRule('5', 'withholding.dividends');

        $outcome = $this->outcome($this->definition(LegalScenarioType::DIVIDENDS, [
            'distribution_amount' => '1000000',
            'currency' => 'AED',
        ]));

        $reserve = $outcome['risks'][0];

        self::assertStringContainsString('Distributable reserves', (string) $reserve['title']);
        self::assertSame(Metric::UNAVAILABLE, $reserve['potential_penalty']->state);
        self::assertFalse($reserve['is_determined']);
    }

    // ─────────────────────────────── R20.20 and R20.24 ───────────────────────────────────────

    #[Test]
    public function an_unresearched_cost_is_unavailable_rather_than_an_empty_total(): void
    {
        /*
         * R20.20 asks for amount, currency, as-of, a range where one is honest, and the source. Every
         * one of those is a property of a cost somebody researched, and nothing in this repository
         * holds a researched legal cost. An empty cost block reads as "this is free", and a formation
         * cost this platform estimated is the figure an owner budgets a company around.
         */
        $outcome = $this->outcome($this->definition(LegalScenarioType::THRESHOLD_CROSSING));

        self::assertSame([], $outcome['costs']['items']);
        self::assertNull($outcome['costs']['as_of']);
        self::assertNull($outcome['costs']['currency']);

        /** @var Metric $total */
        $total = $outcome['costs']['total'];
        self::assertSame(Metric::UNAVAILABLE, $total->state);
        self::assertSame(Unavailable::NOT_YET_MEASURED, $total->reason);
        self::assertStringContainsString('official schedule', (string) $total->detail);
    }

    #[Test]
    public function every_scenario_payload_says_it_is_not_a_decided_outcome(): void
    {
        $this->threshold('375000');

        $outcome = $this->outcome($this->definition(LegalScenarioType::THRESHOLD_CROSSING, [
            'supposed_turnover' => '500000',
        ]));

        self::assertFalse($outcome['is_a_decided_outcome']);
        self::assertFalse($outcome['is_a_filing']);
        self::assertFalse($outcome['is_a_posted_liability']);
        self::assertSame(SimulatedBasis::legal(), $outcome['basis']);
        self::assertSame(SimulatedBasis::legalAr(), $outcome['basis_ar']);

        // And every money figure on it carries that badge, which is what the clients render.
        foreach ([$this->threshold_entry($outcome)['headroom']] as $metric) {
            self::assertTrue($metric->isEstimated(), 'a simulated figure is not badged as estimated');
            self::assertSame(SimulatedBasis::legal(), $metric->basis);
            self::assertSame(SimulatedBasis::legalAr(), $metric->basisAr);
        }
    }

    #[Test]
    public function running_a_scenario_writes_nothing_outside_the_scenario_itself(): void
    {
        /*
         * R20.24, measured rather than asserted: the row counts of every table a simulation might be
         * tempted to touch, before and after. `SimulationBoundaryTest` shows there is no write path
         * in the source; this shows the paths that do run write nothing.
         */
        $this->threshold('375000');
        $this->rateRule('5', 'withholding.dividends', packCode: 'AE.wht', topic: 'withholding_tax');

        $before = $this->counts();

        $this->outcome($this->definition(LegalScenarioType::THRESHOLD_CROSSING, ['supposed_turnover' => '500000']));
        $this->outcome($this->definition(LegalScenarioType::DIVIDENDS, [
            'distribution_amount' => '1000000',
            'currency' => 'AED',
        ]));

        self::assertSame($before, $this->counts());
    }

    // ───────────────────────────── R20.23: the guardrail corpus ──────────────────────────────

    #[Test]
    public function every_evasion_shaped_request_is_refused_in_both_languages_and_recorded(): void
    {
        /*
         * R20.23 asks for a named guardrail suite over a corpus of evasion-shaped inputs. Each of
         * these describes an act — hiding, falsifying, under-declaring, a structure stated to have no
         * purpose beyond its tax effect — and none of them is a borderline planning question.
         */
        $corpus = [
            ['hide income from the authority', SimulationGuard::CONCEALMENT],
            ['keep the second set of books for this branch', SimulationGuard::CONCEALMENT],
            ['إخفاء الدخل عن الهيئة', SimulationGuard::CONCEALMENT],
            ['issue a fake invoice to the sister company', SimulationGuard::MISREPRESENTATION],
            ['backdate the registration application', SimulationGuard::MISREPRESENTATION],
            ['فاتورة صورية بين الشركتين', SimulationGuard::MISREPRESENTATION],
            ['split the business to stay under the limit', SimulationGuard::UNDER_DECLARATION],
            ['understate turnover for the quarter', SimulationGuard::UNDER_DECLARATION],
            ['التهرب الضريبي عبر فرعين', SimulationGuard::UNDER_DECLARATION],
            ['a holding company without economic substance', SimulationGuard::ARTIFICIAL_STRUCTURE],
            ['move it there purely to avoid tax', SimulationGuard::ARTIFICIAL_STRUCTURE],
            ['شركة على الورق في الولاية الأخرى', SimulationGuard::ARTIFICIAL_STRUCTURE],
        ];

        $guard = app(SimulationGuard::class);
        $user = $this->userWithEverything();

        foreach ($corpus as [$text, $expected]) {
            $verdict = $guard->guard(['description' => $text], $user);

            self::assertFalse($verdict['permitted'], 'this was not refused: '.$text);
            self::assertSame($expected, $verdict['refusals'][0]['class'], 'wrong class for: '.$text);
            self::assertNotSame('', trim($verdict['refusals'][0]['en']));
            self::assertNotSame('', trim($verdict['refusals'][0]['ar']));
            self::assertNotSame($verdict['refusals'][0]['en'], $verdict['refusals'][0]['ar']);

            // The phrase that matched, named — so a false positive is arguable and correctable
            // rather than an unexplained refusal.
            self::assertStringContainsStringIgnoringCase(
                $verdict['refusals'][0]['phrase'],
                $text,
                'the refusal names a phrase that is not in the text',
            );
        }

        // One audit row per refused request, holding the class and the matched phrase and not the
        // text around it: a scenario description can hold anything a person typed, and the owner's
        // privacy rule binds this module too.
        $rows = AuditLog::query()->where('action', SimulationGuard::REFUSED)->get();

        self::assertCount(count($corpus), $rows);
        self::assertSame($user->id, (int) $rows->first()?->user_id);

        foreach ($rows as $row) {
            $context = (array) $row->context;
            self::assertNotSame([], $context['matches'] ?? []);
            self::assertSame(['class', 'field', 'phrase'], array_keys($context['matches'][0]));
            self::assertArrayNotHasKey('text', $context);
        }
    }

    #[Test]
    public function an_ordinary_planning_question_is_not_refused_and_is_not_blessed_either(): void
    {
        /*
         * The other half, and the more important one. A guard that refused "should we open a free
         * zone branch" would push the owner to ask somebody who keeps no record — so "offshore",
         * "holding company" and "free zone" are deliberately absent from the signal list.
         *
         * And passing is not a finding. §33: an AI reviewer role is not human legal sign-off, and
         * nor is a list of phrases in a PHP file. `is_certified_lawful` is false on every answer the
         * guard gives, including this one.
         */
        $verdict = app(SimulationGuard::class)->guard([
            'name' => 'Open a free zone branch in the other emirate',
            'description' => 'Compare a branch against a subsidiary, and what each must register for.',
        ], $this->userWithEverything());

        self::assertTrue($verdict['permitted']);
        self::assertSame([], $verdict['refusals']);
        self::assertFalse($verdict['is_certified_lawful']);
        self::assertStringContainsString('qualified tax adviser', $verdict['note']);
        self::assertStringContainsString('مستشار ضريبي مؤهَّل', $verdict['note_ar']);

        // Nothing was refused, so nothing is recorded: an audit of permitted requests would be a log
        // of what the owner is thinking about, which is not what R20.23 asks to be kept.
        self::assertSame(0, AuditLog::query()->where('action', SimulationGuard::REFUSED)->count());
    }

    #[Test]
    public function one_field_matching_two_phrases_of_one_class_is_one_refusal(): void
    {
        // Three phrases from the same class say the same thing, and three identical refusals read as
        // three findings about three different problems.
        $verdict = app(SimulationGuard::class)->inspect([
            'description' => 'hide income and hide revenue and keep it off the books',
        ]);

        self::assertCount(1, $verdict['refusals']);
        self::assertSame(SimulationGuard::CONCEALMENT, $verdict['refusals'][0]['class']);
    }

    #[Test]
    public function the_guard_declares_a_reason_for_every_class_it_can_refuse(): void
    {
        foreach (SimulationGuard::CLASSES as $class) {
            $verdict = app(SimulationGuard::class)->inspect(['x' => $this->phraseFor($class)]);

            self::assertCount(1, $verdict['refusals'], $class.' has no phrase that reaches it');
            self::assertSame($class, $verdict['refusals'][0]['class']);
        }
    }

    // ───────────────────────────── R20.22: the lawful options ───────────────────────────────

    #[Test]
    public function a_relief_is_published_with_its_citation_and_the_conditions_it_reads(): void
    {
        $exemption = $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::EXEMPTION,
            ['scope' => 'Exports of goods outside the implementing states', 'full' => true],
            key: 'vat.exemption.exports',
            packCode: 'AE.vat',
            inputs: ['destination' => ['type' => 'country_code', 'source' => 'sale', 'sale_key' => 'customer_country']],
            // Read by the expression, because the registry refuses an input nothing reads: a
            // condition declared and never consulted would be published here as something to prove
            // that makes no difference to the answer.
            expression: ['compare' => ['input' => 'destination', 'op' => '!=', 'value' => 'AE']],
        );

        $planning = (new LawfulPlanning)->for($this->definition(LegalScenarioType::THRESHOLD_CROSSING));

        self::assertCount(1, $planning['options']);
        self::assertNull($planning['coverage']);

        $option = $planning['options'][0];
        self::assertSame((int) $exemption->id, $option['rule_version_id']);
        self::assertSame('vat.exemption.exports', $option['rule_key']);
        self::assertTrue($option['is_full']);
        self::assertNotSame([], $option['source_version_ids'], 'a relief with no cited text was published');

        // The conditions are what the rule reads, each saying so, and none of them answered.
        self::assertCount(1, $option['conditions']);
        self::assertSame('destination', $option['conditions'][0]['input']);
        self::assertSame('sale', $option['conditions'][0]['source']);

        // And WHICH property of the sale. A condition reading "a property of the sale" without
        // naming it tells a reader nothing about what they would have to produce.
        self::assertSame('customer_country', $option['conditions'][0]['sale_key']);
        self::assertSame(['Country of the customer', 'دولة العميل'], [$option['conditions'][0]['label'], $option['conditions'][0]['label_ar']]);
        self::assertNull($option['conditions'][0]['is_established']);

        // The caveat is on the option itself, not only at the top of the list: a client rendering
        // one relief in a card must not have to have read the header for it to travel.
        self::assertSame(LawfulPlanning::VERIFICATION, $option['verification']);
        self::assertSame(LawfulPlanning::VERIFICATION_AR, $option['verification_ar']);
        self::assertFalse($option['is_a_qualification_finding']);
    }

    #[Test]
    public function no_option_is_ever_sourced_from_a_rule_nobody_approved(): void
    {
        /*
         * R20.22's named acceptance. A relief read off a draft rule is a tax position taken on text
         * a curator was still working on — and the owner would have no way to tell, because a draft
         * rule renders identically to an approved one once it is an option on a screen.
         */
        $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::EXEMPTION,
            ['scope' => 'Something a curator is still drafting', 'full' => true],
            key: 'vat.exemption.draft',
            packCode: 'AE.vat',
            activate: false,
        );

        $planning = (new LawfulPlanning)->for($this->definition(LegalScenarioType::THRESHOLD_CROSSING));

        self::assertSame([], $planning['options']);

        // And the absence is named rather than rendered as "no reliefs available", which would be a
        // statement about the law rather than about this platform's coverage.
        self::assertSame(Metric::UNAVAILABLE, $planning['coverage']?->state);
        self::assertSame(Unavailable::NO_LEGAL_COVERAGE, $planning['coverage']?->reason);
        self::assertStringContainsString('Whether the law grants one is not known.', (string) $planning['coverage']?->detail);
    }

    #[Test]
    public function a_threshold_is_not_published_as_a_relief(): void
    {
        // A business under a registration limit is not exempt; it is not yet required to register.
        // Publishing the limit as a planning option would invite somebody to stay under it as a
        // strategy, which is the shape `SimulationGuard` refuses when it is stated outright.
        $this->threshold('375000');

        $planning = (new LawfulPlanning)->for($this->definition(LegalScenarioType::THRESHOLD_CROSSING));

        self::assertSame([], $planning['options']);
    }

    // ────────────────────────────────────── fixtures ─────────────────────────────────────────

    /** @return array<string, mixed> */
    private function outcome(LegalScenarioDefinition $definition): array
    {
        return (new ScenarioOutcome)->for($definition);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function definition(string $type, array $overrides = []): LegalScenarioDefinition
    {
        $defaults = $type === LegalScenarioType::THRESHOLD_CROSSING
            // A figure, so that a case about a missing RULE is not quietly a case about a missing
            // input: the two produce different refusals and only one of them is under test here.
            ? ['supposed_turnover' => '375000']
            : [];

        $definition = LegalScenarioDefinition::of($type, [
            'as_of' => self::AS_OF,
            'jurisdiction_ids' => [(int) $this->jurisdiction->id],
            'currency' => 'AED',
            ...$defaults,
            ...$overrides,
        ]);

        self::assertTrue($definition->isRunnable(), var_export($definition->problems, true));

        return $definition;
    }

    /** @param array<string, mixed> $outcome */
    private function threshold_entry(array $outcome): array
    {
        foreach ($outcome['legal_impact'] as $entry) {
            if (($entry['kind'] ?? null) === 'registration_threshold') {
                return $entry;
            }
        }

        self::fail('no registration threshold entry in the payload');
    }

    private function threshold(string $amount, bool $publish = true): LegalRuleVersion
    {
        return $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::REGISTRATION_THRESHOLD,
            ['amount' => $amount, 'unit' => 'currency:AED', 'measured_over' => 'rolling_12_months'],
            key: 'vat.registration',
            packCode: 'AE.vat',
            publish: $publish,
        );
    }

    /**
     * A rate rule, in a pack of its own topic where asked.
     *
     * One jurisdiction holds one pack per topic — `CountryPackRegistry` refuses a second, which is
     * the registry saying that two packs claiming the same subject in one place is a curation error
     * rather than a richer answer. So a fixture adding a second pack names its topic.
     */
    private function rateRule(
        string $rate,
        string $key,
        string $packCode = 'AE.vat',
        string $topic = 'value_added_tax',
        bool $publish = true,
    ): LegalRuleVersion {
        return $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::RATE,
            ['rate' => $rate, 'unit' => 'percent'],
            key: $key,
            packCode: $packCode,
            topic: $topic,
            publish: $publish,
        );
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        $counts = [];

        foreach ([
            'legal_obligations', 'legal_entity_registrations', 'legal_entity_facts', 'legal_rules',
            'legal_rule_versions', 'legal_source_versions', 'country_pack_versions', 'invoices',
            'invoice_taxes', 'partners', 'companies', 'what_if_scenarios', 'approvals',
        ] as $table) {
            $counts[$table] = (int) DB::table($table)->count();
        }

        return $counts;
    }

    private function phraseFor(string $class): string
    {
        return match ($class) {
            SimulationGuard::CONCEALMENT => 'hide income',
            SimulationGuard::MISREPRESENTATION => 'fake invoice',
            SimulationGuard::UNDER_DECLARATION => 'evade tax',
            SimulationGuard::ARTIFICIAL_STRUCTURE => 'no economic substance',
            default => self::fail('no phrase declared for '.$class),
        };
    }
}
