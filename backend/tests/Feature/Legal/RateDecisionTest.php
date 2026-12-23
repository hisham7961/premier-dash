<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\LegalRuleRegistry;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Tax\RateDecision;
use App\Domain\Legal\Tax\SaleAttribute;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalRuleVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\BuildsASale;
use Tests\TestCase;

/**
 * Which approved rate a sale falls under — V4 §10, and M4b.
 *
 * A jurisdiction states standard, reduced and zero, and M4a could estimate nothing where more
 * than one was in force because choosing between them would have been a guess. This decides
 * between them the only way that is not one: by asking each rate rule its **own** approved
 * applicability question about what the mirror records.
 *
 * Every test here is a way of asking whether one of four things still holds.
 *
 * **A rule answers, this engine does not.** No precedence, no ordering, no "the highest is
 * safest". A pack whose rates overlap is a pack with a defect, and the engine reports the defect
 * rather than resolving it — because resolving it would be this platform deciding tax law by the
 * order rows came back in.
 *
 * **Unknown is not no.** §9 forbids the conversion, and a product nobody classified is the
 * commonest way to meet it. A rule that could not be answered leaves the goods unsettled with the
 * gap named, and never reports that the reduced rate does not apply.
 *
 * **The grouping is derived from the question.** Lines are split by exactly the attributes the
 * pack's rules read. An attribute nobody asks about changes no answer and must change no
 * grouping, or a catalogue of ten thousand articles becomes ten thousand questions.
 *
 * **A cost posting is not a sale.** §13's P1 again: Odoo posts the cost of goods sold onto the
 * invoice carrying the revenue line's product, so without the `display_type` narrowing the same
 * goods would be classified twice and taxed twice.
 */
final class RateDecisionTest extends TestCase
{
    use BuildsAnApprovedRule, BuildsASale, RefreshDatabase;

    private const FROM = '2026-01-01';

    private const TO = '2026-03-31';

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

        $this->jurisdiction = Jurisdiction::query()->create([
            'code' => 'AE',
            'level' => 'country',
            'country_code' => 'AE',
            'name' => 'United Arab Emirates',
            'name_ar' => 'الإمارات العربية المتحدة',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    // ── A rule answers, this engine does not ──────────────────────────────────────────

    #[Test]
    public function the_category_a_product_is_in_decides_which_of_two_rates_it_falls_under(): void
    {
        $food = $this->aProduct($this->connectionId, category: 'All / Food');
        $other = $this->aProduct($this->connectionId, category: 'All / Hardware');

        $this->sale('1000.000', ['product' => $food]);
        $this->sale('400.000', ['product' => $other]);

        $reduced = $this->categoryRule('5', 'All / Food', 'vat.reduced', publish: false);
        $standard = $this->categoryRule('15', 'All / Hardware', 'vat.standard');

        $byRule = $this->decidedByRule();

        self::assertSame(
            ['vat.reduced' => ['rate' => '5', 'base' => '1000.000', 'version' => (int) $reduced->id],
                'vat.standard' => ['rate' => '15', 'base' => '400.000', 'version' => (int) $standard->id]],
            $byRule,
        );
    }

    #[Test]
    public function the_customers_country_decides_a_zero_rate_on_an_export(): void
    {
        $abroad = $this->aCustomer($this->connectionId, $this->companyId, country: 'GB');
        $athome = $this->aCustomer($this->connectionId, $this->companyId, country: 'AE');

        $this->sale('900.000', ['customer' => $abroad]);
        $this->sale('100.000', ['customer' => $athome]);

        $this->rateRuleOn('0', SaleAttribute::CUSTOMER_COUNTRY, RuleInputs::COUNTRY_CODE,
            ['in' => ['input' => 'where', 'values' => ['GB', 'US']]], 'vat.zero.export', publish: false);
        $this->rateRuleOn('5', SaleAttribute::CUSTOMER_COUNTRY, RuleInputs::COUNTRY_CODE,
            ['in' => ['input' => 'where', 'values' => ['AE']]], 'vat.standard');

        self::assertSame(
            ['vat.standard' => ['rate' => '5', 'base' => '100.000', 'version' => null],
                'vat.zero.export' => ['rate' => '0', 'base' => '900.000', 'version' => null]],
            $this->decidedByRule(withVersion: false),
        );
    }

    #[Test]
    public function several_rates_that_disagree_settle_nothing_and_name_the_overlap(): void
    {
        $this->sale('1000.000');

        $this->rateRule('5', 'vat.standard', publish: false);
        $this->rateRule('0', 'vat.zero');

        $group = $this->shapes()[0];

        self::assertSame(RateDecision::SEVERAL_RATES_APPLY, $group['state']);
        self::assertNull($group['rate']);
        self::assertStringContainsString($this->ruleNamed('vat.standard').' (5%)', (string) $group['reason']);
        self::assertStringContainsString($this->ruleNamed('vat.zero').' (0%)', (string) $group['reason']);
        self::assertNotSame('', trim((string) $group['reason_ar']));

        // And the base is still reported. A sale nobody could place is still a sale, and leaving
        // it out of the total would shrink the denominator the estimate is judged against.
        self::assertSame('1000.000', $group['base']->decimal());
    }

    #[Test]
    public function several_rates_that_agree_do_settle_and_say_which_rules_agreed(): void
    {
        $this->sale('1000.000');

        $this->rateRule('0', 'vat.zero.export', publish: false);
        $this->rateRule('0', 'vat.zero.medical');

        $group = $this->shapes()[0];

        // Ambiguous only if they disagree. Whichever applies, the figure is nought, and refusing
        // it would withhold a figure nothing is uncertain about.
        self::assertSame(RateDecision::DECIDED, $group['state']);
        self::assertSame('0', $group['rate']);
        self::assertSame(['vat.zero.medical'], $group['agreed_with']);
    }

    #[Test]
    public function no_rule_covering_the_goods_is_not_the_same_answer_as_a_rule_that_could_not_be_asked(): void
    {
        $hardware = $this->aProduct($this->connectionId, category: 'All / Hardware');
        $this->sale('1000.000', ['product' => $hardware]);

        $this->categoryRule('5', 'All / Food', 'vat.reduced');

        $group = $this->shapes()[0];

        self::assertSame(RateDecision::NO_RULE_APPLIES, $group['state']);
        self::assertSame([], $group['gaps']);
        self::assertStringContainsString('each said it does not apply', (string) $group['reason']);
    }

    // ── Unknown is not no ─────────────────────────────────────────────────────────────

    #[Test]
    public function a_product_nobody_classified_leaves_the_rate_unsettled_rather_than_excluded(): void
    {
        $unclassified = $this->aProduct($this->connectionId, category: null);
        $this->sale('1000.000', ['product' => $unclassified]);

        $this->categoryRule('5', 'All / Food', 'vat.reduced');

        $group = $this->shapes()[0];

        // Not `no_rule_applies`. The rule was asked and could not answer, which §9 says must not
        // become "does not apply" — the reduced rate may well cover these goods and nobody knows.
        self::assertSame(RateDecision::NOT_SETTLED, $group['state']);
        self::assertSame(
            ['nothing_is_recorded_on_the_sale_for_it'],
            array_values($group['gaps']['vat.reduced']['attributes']),
        );
        self::assertSame(['where'], $group['gaps']['vat.reduced']['inputs_unanswered']);
    }

    #[Test]
    public function a_line_with_no_product_at_all_leaves_the_rate_unsettled(): void
    {
        $this->sale('1000.000', ['product' => null]);

        $this->categoryRule('5', 'All / Food', 'vat.reduced');

        self::assertSame(RateDecision::NOT_SETTLED, $this->shapes()[0]['state']);
    }

    #[Test]
    public function an_odoo_product_type_this_platform_does_not_name_is_a_gap_and_not_a_guess(): void
    {
        $strange = $this->aProduct($this->connectionId, category: 'All / Food', kind: 'subscription_v27');
        $this->sale('1000.000', ['product' => $strange]);

        $this->rateRuleOn('5', SaleAttribute::PRODUCT_KIND, RuleInputs::STRING,
            ['compare' => ['input' => 'where', 'op' => '=', 'value' => SaleAttribute::KIND_GOODS]], 'vat.goods');

        $group = $this->shapes()[0];

        self::assertSame(RateDecision::NOT_SETTLED, $group['state']);
        self::assertSame(
            ['odoo_states_a_product_type_this_platform_does_not_name'],
            array_values($group['gaps']['vat.goods']['attributes']),
        );
    }

    #[Test]
    public function one_unanswerable_rule_does_not_stop_another_from_settling_the_rate(): void
    {
        $unclassified = $this->aProduct($this->connectionId, category: null);
        $this->sale('1000.000', ['product' => $unclassified]);

        // One rule asks about the category and cannot be answered; the other asks nothing and
        // says yes. One rate said yes, so the rate is settled — the gap travels beside it rather
        // than suppressing it, because `any` and `all` both settle with evidence missing.
        $this->categoryRule('5', 'All / Food', 'vat.reduced', publish: false);
        $this->rateRule('5', 'vat.standard');

        $group = $this->shapes()[0];

        self::assertSame(RateDecision::DECIDED, $group['state']);
        self::assertSame('5', $group['rate']);
        self::assertArrayHasKey('vat.reduced', $group['gaps']);
    }

    /**
     * The standard rate says yes to everything, and the reduced one could not be asked because
     * nobody classified the product. Settling on the standard rate would charge goods that may be
     * the ones the reduced rate was written for.
     */
    #[Test]
    public function a_different_rate_that_could_not_be_answered_leaves_the_sale_unsettled(): void
    {
        $this->sale('1000.000', ['product' => $this->aProduct($this->connectionId, category: null)]);

        $this->categoryRule('0', 'All / Food', 'vat.reduced', publish: false);
        $this->rateRule('5', 'vat.standard');

        $group = $this->shapes()[0];

        self::assertSame(RateDecision::NOT_SETTLED, $group['state']);
        self::assertNull($group['rate']);
        self::assertNull($group['rule_version_id']);
        self::assertStringContainsString($this->ruleNamed('vat.standard').' (5%)', (string) $group['reason']);
        self::assertStringContainsString($this->ruleNamed('vat.reduced').' (0%)', (string) $group['reason']);
        self::assertStringContainsString($this->ruleNamed('vat.reduced', 'ar').' (0%)', (string) $group['reason_ar']);
        self::assertSame(['where'], $group['gaps']['vat.reduced']['inputs_unanswered']);
    }

    /** `5` and `5.0` are how two curators wrote one number. */
    #[Test]
    public function one_rate_written_two_ways_is_one_rate(): void
    {
        $this->sale('1000.000');

        $this->rateRule('5', 'vat.standard', publish: false);
        $this->rateRule('5.0', 'vat.services');

        $group = $this->shapes()[0];

        self::assertSame(RateDecision::DECIDED, $group['state']);
        self::assertSame('5', $group['rate']);
        self::assertSame(['vat.services'], $group['agreed_with']);
    }

    /**
     * Two approved versions of a rule claiming the date are one rule that has not answered. What
     * either of them would charge is what decides whether that matters.
     */
    #[Test]
    public function a_rule_two_versions_of_which_claim_the_date_counts_as_unanswered(): void
    {
        $this->sale('1000.000');
        $this->rateRule('5', 'vat.standard');

        $same = $this->decision(contested: ['vat.reduced' => self::versionsAt('5', '5.0')])['groups'][0];
        self::assertSame(RateDecision::DECIDED, $same['state']);

        $other = $this->decision(contested: ['vat.reduced' => self::versionsAt('5', '0')])['groups'][0];
        self::assertSame(RateDecision::NOT_SETTLED, $other['state']);
        self::assertStringContainsString("“\u{2068}Reduced rate\u{2069}” (5%, 0%)", (string) $other['reason']);
        self::assertSame(
            ['two_versions_of_the_rule_claim_the_date'],
            $other['gaps']['vat.reduced']['evidence_refused'],
        );
    }

    /** Every answer names the published pack a person can look the rate up in. */
    #[Test]
    public function a_settled_sale_names_the_pack_version_its_rate_was_published_in(): void
    {
        $this->sale('1000.000');
        $this->rateRule('5', 'vat.standard');

        self::assertSame('2026.01', $this->shapes()[0]['pack_version']);
    }

    // ── The grouping is derived from the question ─────────────────────────────────────

    #[Test]
    public function lines_are_split_only_by_the_attributes_the_rules_actually_read(): void
    {
        // Three products in three categories, from two countries, with two references. A rule
        // that asks about nothing must see one shape of sale, not twelve.
        foreach (['All / A', 'All / B', 'All / C'] as $index => $category) {
            $product = $this->aProduct($this->connectionId, category: $category, reference: 'REF-'.$index);
            $customer = $this->aCustomer($this->connectionId, $this->companyId, country: $index === 0 ? 'AE' : 'GB');
            $this->sale('100.000', ['product' => $product, 'customer' => $customer]);
        }

        $this->rateRule('5', 'vat.standard');

        $decision = $this->decision();

        self::assertSame([], $decision['attributes_read']);
        self::assertSame(1, $decision['signatures']);
        self::assertSame('300.000', $decision['groups'][0]['base']->decimal());
        self::assertSame(3, $decision['groups'][0]['lines']);
    }

    #[Test]
    public function a_rule_cannot_declare_a_sale_attribute_its_expression_never_reads(): void
    {
        // The grouping below is derived from `RuleExpression::inputsRead`, and this is why those
        // two lists cannot diverge for a stored rule: the registry refuses a declaration nothing
        // references. Worth a test of its own, because the alternative design — grouping by every
        // declared attribute — would have been safe only by accident.
        $version = $this->rateRule('5', 'vat.standard');

        $problems = app(LegalRuleRegistry::class)->versionProblemsWith(
            $version->rule,
            CountryPackVersion::query()->findOrFail($version->country_pack_version_id),
            [
                'version_label' => '2026.02',
                'expression' => ['always' => true],
                'inputs' => ['category' => [
                    'type' => RuleInputs::STRING,
                    'source' => RuleInputs::FROM_SALE,
                    'sale_key' => SaleAttribute::PRODUCT_CATEGORY,
                ]],
                'outcome' => ['rate' => '5', 'unit' => 'percent'],
                'effective_from' => '2026-01-01',
            ],
        );

        self::assertContains('declared_but_never_read:category', $problems);
    }

    #[Test]
    public function more_shapes_of_sale_than_the_platform_will_classify_is_refused_and_not_run(): void
    {
        foreach (['All / A', 'All / B', 'All / C'] as $category) {
            $this->sale('100.000', ['product' => $this->aProduct($this->connectionId, category: $category)]);
        }

        $this->categoryRule('5', 'All / Food', 'vat.reduced');

        $decision = $this->decision(maxSignatures: 2);

        self::assertSame([], $decision['groups']);
        self::assertSame(3, $decision['signatures']);
        self::assertSame('300.000', $decision['sales']?->decimal(), 'what was sold is known either way');
        self::assertStringContainsString('more than the 2 this platform will classify', (string) $decision['problem']);
        self::assertNotSame('', trim((string) $decision['problem_ar']));
    }

    // ── A cost posting is not a sale, and neither is a draft ──────────────────────────

    #[Test]
    public function a_cost_of_sale_posting_carrying_the_same_product_is_not_classified_as_a_sale(): void
    {
        $product = $this->aProduct($this->connectionId, category: 'All / Food');

        $this->sale('1000.000', ['product' => $product]);
        // What Odoo posts beside it where stock is valued at invoicing: the same product, the same
        // quantity, as two equal and opposite halves of the cost of the sale.
        $this->sale('600.000', ['product' => $product, 'display_type' => 'cogs']);
        $this->sale('-600.000', ['product' => $product, 'display_type' => 'cogs']);

        $this->categoryRule('5', 'All / Food', 'vat.reduced');

        $groups = $this->shapes();

        self::assertCount(1, $groups);
        self::assertSame('1000.000', $groups[0]['base']->decimal());
        self::assertSame(1, $groups[0]['lines']);
    }

    #[Test]
    public function a_draft_or_removed_line_is_not_a_sale_and_a_credit_note_reduces_the_base(): void
    {
        $product = $this->aProduct($this->connectionId, category: 'All / Food');

        $this->sale('1000.000', ['product' => $product]);
        $this->sale('200.000', ['product' => $product], moveType: 'out_refund', sign: -1);
        $this->sale('5000.000', ['product' => $product], state: 'draft');
        $this->sale('7000.000', ['product' => $product], removed: true);

        $this->categoryRule('5', 'All / Food', 'vat.reduced');

        self::assertSame('800.000', $this->shapes()[0]['base']->decimal());
    }

    #[Test]
    public function a_sale_that_bore_no_tax_at_all_is_still_classified(): void
    {
        $product = $this->aProduct($this->connectionId, category: 'All / Food');

        // No `invoice_taxes` row, which is what Odoo writes for a line that bore no tax. It is the
        // shape this engine exists to catch: a sale an approved rate covers and nothing was
        // charged on. Reading the base from `invoice_taxes` would make it invisible, which is why
        // the base here is the line's own subtotal and not the base Odoo's tax rows were computed
        // on.
        $this->sale('1000.000', ['product' => $product], tax: null);

        $this->categoryRule('5', 'All / Food', 'vat.reduced');

        $group = $this->shapes()[0];

        self::assertSame(RateDecision::DECIDED, $group['state']);
        self::assertSame('5', $group['rate']);
        self::assertSame('1000.000', $group['base']->decimal());
    }

    #[Test]
    public function a_tax_number_recorded_against_the_customer_is_read_as_recorded_and_not_as_valid(): void
    {
        $registered = $this->aCustomer($this->connectionId, $this->companyId, taxNumber: '100000000000003');
        $plain = $this->aCustomer($this->connectionId, $this->companyId, taxNumber: null);

        $this->sale('700.000', ['customer' => $registered]);
        $this->sale('300.000', ['customer' => $plain]);

        $this->rateRuleOn('0', SaleAttribute::CUSTOMER_HAS_A_TAX_NUMBER, RuleInputs::BOOLEAN,
            ['compare' => ['input' => 'where', 'op' => '=', 'value' => true]], 'vat.reverse.charge', publish: false);
        $this->rateRuleOn('5', SaleAttribute::CUSTOMER_HAS_A_TAX_NUMBER, RuleInputs::BOOLEAN,
            ['compare' => ['input' => 'where', 'op' => '=', 'value' => false]], 'vat.standard');

        self::assertSame(
            ['vat.reverse.charge' => ['rate' => '0', 'base' => '700.000', 'version' => null],
                'vat.standard' => ['rate' => '5', 'base' => '300.000', 'version' => null]],
            $this->decidedByRule(withVersion: false),
        );
    }

    /** Odoo files the people of a business as people, and an invoice is often made out to one of them. */
    #[Test]
    public function an_invoice_to_a_person_of_a_business_bears_the_rate_of_a_business(): void
    {
        $person = fn (?string $taxNumber = null): int => $this->aCustomer($this->connectionId, $this->companyId, 'KW', isCompany: false, taxNumber: $taxNumber);
        $business = $this->aCustomer($this->connectionId, $this->companyId, 'KW');

        $this->sale('700.000', ['customer' => $person()]);
        DB::table('invoices')->update(['commercial_partner_odoo_id' => $business]);
        $this->sale('200.000', ['customer' => $person()]);
        // Somebody with a tax number may well be in business, and the books do not say.
        $this->sale('100.000', ['customer' => $person('SYN-1')]);

        foreach (['vat.to.businesses' => ['0', true], 'vat.to.people' => ['5', false]] as $key => [$rate, $isABusiness]) {
            $this->rateRuleOn($rate, SaleAttribute::CUSTOMER_IS_A_BUSINESS, RuleInputs::BOOLEAN,
                ['compare' => ['input' => 'where', 'op' => '=', 'value' => $isABusiness]], $key, publish: ! $isABusiness);
        }

        self::assertSame(
            ['vat.to.businesses' => ['rate' => '0', 'base' => '700.000', 'version' => null],
                'vat.to.people' => ['rate' => '5', 'base' => '200.000', 'version' => null]],
            $this->decidedByRule(withVersion: false),
        );
        self::assertSame(['100.000'], array_values(array_map(
            static fn (array $group): string => (string) $group['base']->decimal(),
            array_filter($this->shapes(), static fn (array $group): bool => $group['state'] === RateDecision::NOT_SETTLED),
        )));
    }

    /**
     * A period nobody has a rate for is not a period nothing was sold in, so the sales come back
     * with what they came to and the reason beside them.
     */
    #[Test]
    public function with_no_rate_rule_in_force_the_sales_come_back_and_none_of_them_is_settled(): void
    {
        $this->sale('1000.000');

        $decision = $this->decision();
        $group = $decision['groups'][0];

        self::assertCount(1, $decision['groups']);
        self::assertSame(RateDecision::NO_RULE_APPLIES, $group['state']);
        self::assertNull($group['rate']);
        self::assertSame('1000.000', $group['base']->decimal());
        self::assertSame('1000.000', $decision['sales']?->decimal());
        self::assertStringContainsString('No approved rule states a percentage rate', (string) $group['reason']);
        self::assertStringContainsString('No approved rule states a percentage rate', (string) $decision['problem']);
        self::assertNotSame('', trim((string) $decision['problem_ar']));
    }

    // ── Fixtures ──────────────────────────────────────────────────────────────────────

    /**
     * @param  array{product?: ?int, customer?: ?int, fiscal_position?: ?int, display_type?: ?string}  $on
     */
    private function sale(
        string $base,
        array $on = [],
        ?string $tax = '0.000',
        string $moveType = 'out_invoice',
        string $state = 'posted',
        int $sign = 1,
        bool $removed = false,
    ): void {
        $this->aSale(
            connectionId: $this->connectionId,
            companyId: $this->companyId,
            moveType: $moveType,
            base: $base,
            tax: $tax,
            state: $state,
            sign: $sign,
            removed: $removed,
            on: $on,
        );
    }

    /** @return list<array{title: string, title_ar: string|null, rate: string|null}> what each version of one rule would charge */
    private static function versionsAt(string ...$rates): array
    {
        return array_map(static fn (string $rate): array => ['title' => 'Reduced rate', 'title_ar' => 'النسبة المخفّضة', 'rate' => $rate], array_values($rates));
    }

    /**
     * @param  array<string, list<array{title: string, title_ar: string|null, rate: string|null}>>  $contested
     * @return array{groups: list<array<string, mixed>>, attributes_read: list<string>, signatures: int, sales: ?Metric, problem: ?string, problem_ar: ?string}
     */
    private function decision(?int $maxSignatures = null, array $contested = []): array
    {
        $engine = $maxSignatures === null ? new RateDecision : new RateDecision(null, $maxSignatures);

        return $engine->over(
            [$this->companyId],
            self::FROM,
            self::TO,
            (new RulesInForce)->governingOn((int) $this->jurisdiction->id, self::TO, [RuleOutcome::RATE])['governing'],
            'KWD',
            $contested,
        );
    }

    /** @return list<array<string, mixed>> */
    private function shapes(): array
    {
        return $this->decision()['groups'];
    }

    /**
     * Every settled group as rule key => what it settled on, so a test states the whole outcome
     * rather than indexing into an order the query decides.
     *
     * @return array<string, array{rate: ?string, base: string, version: ?int}>
     */
    private function decidedByRule(bool $withVersion = true): array
    {
        $byRule = [];

        foreach ($this->shapes() as $group) {
            if ($group['state'] !== RateDecision::DECIDED) {
                continue;
            }

            /** @var Metric $base */
            $base = $group['base'];

            $byRule[(string) $group['rule_key']] = [
                'rate' => $group['rate'],
                'base' => (string) $base->decimal(),
                'version' => $withVersion ? $group['rule_version_id'] : null,
            ];
        }

        ksort($byRule);

        return $byRule;
    }

    /** A rate that applies to one product category and says nothing about any other. */
    private function categoryRule(string $rate, string $category, string $key, bool $publish = true): LegalRuleVersion
    {
        return $this->rateRuleOn(
            $rate,
            SaleAttribute::PRODUCT_CATEGORY,
            RuleInputs::STRING,
            ['compare' => ['input' => 'where', 'op' => '=', 'value' => $category]],
            $key,
            $publish,
        );
    }

    /**
     * An approved rate whose applicability reads one sale attribute, named `where` in the rule.
     *
     * @param  array<string, mixed>  $expression
     */
    private function rateRuleOn(
        string $rate,
        string $attribute,
        string $type,
        array $expression,
        string $key,
        bool $publish = true,
    ): LegalRuleVersion {
        return $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::RATE,
            ['rate' => $rate, 'unit' => 'percent'],
            key: $key,
            packCode: 'AE.vat',
            expression: $expression,
            inputs: ['where' => ['type' => $type, 'source' => RuleInputs::FROM_SALE, 'sale_key' => $attribute]],
            publish: $publish,
        );
    }

    /** A rate that applies to everything, which is what a simple jurisdiction states. */
    private function rateRule(string $rate, string $key, bool $publish = true): LegalRuleVersion
    {
        return $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::RATE,
            ['rate' => $rate, 'unit' => 'percent'],
            key: $key,
            packCode: 'AE.vat',
            publish: $publish,
        );
    }
}
