<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\CorporateTaxComputation as Tax;
use App\Domain\Legal\Tax\DoubleTaxRelief;
use App\Domain\Legal\Tax\ProfitDivision;
use App\Domain\Legal\Tax\TaxComputation;
use App\Domain\Legal\Tax\TaxComputationLine;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Jurisdiction;
use App\Models\LegalRuleVersion;
use App\Models\LegalTaxCredit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventsATreaty;
use Tests\Support\TaxesOneProfit;
use Tests\TestCase;

/**
 * A profit another country has taxed as well, relieved as an approved rule of the home country says.
 *
 * Every country, rule, treaty and figure is invented. The books hold a profit of 12,000 for the whole
 * business, taxed at ten at home. What the office abroad earned of it is what a person recorded, and the
 * tax paid there is on the register of credits.
 */
final class ProfitTaxedInTwoCountriesTest extends TestCase
{
    use InventsATreaty, RefreshDatabase, TaxesOneProfit;

    private Jurisdiction $here;

    private Jurisdiction $there;

    protected function setUp(): void
    {
        parent::setUp();

        $this->startWithAProfit();
        $this->here = $this->country;
        $this->there = $this->place('YY', 'country', 'Otherland', country: 'YY');
        $this->officeIn($this->there);
        $this->rules($this->here, ['standard' => $this->taxed('10')]);
    }

    #[Test]
    public function without_a_rule_the_profit_is_taxed_in_full_and_a_confirmed_credit_counts_as_it_was_approved(): void
    {
        // An office abroad nobody recorded anything for changes nothing and is not spoken of.
        $worked = $this->worked();
        self::assertNull($worked->line('relief:YY'));
        self::assertSame('1200.000', $this->amount($worked, Tax::DUE));

        $this->record($this->there, 'profit', '3000', null)->assertCreated();
        $credit = $this->propose(self::CREDITS, '500', $this->paidIn($this->there));
        $worked = $this->worked();

        self::assertSame([TaxComputationLine::MEMO, '3000.000'], [$worked->line('relief:YY')->level, $this->amount($worked, 'relief:YY')]);
        self::assertStringContainsString('No approved rule of this place says what becomes of a profit another country has taxed', (string) $worked->line('relief:YY')->how);
        self::assertStringContainsString('ولا توجد قاعدة معتمدة في هذا المكان', (string) $worked->line('relief:YY')->howAr);
        self::assertSame('1200.000', $this->amount($worked, Tax::DUE), 'A credit nobody has confirmed takes nothing off.');

        $this->carry(self::CREDITS, $credit);
        $worked = $this->worked();

        self::assertSame('700.000', $this->amount($worked, Tax::DUE));
        self::assertStringContainsString('No approved rule of this place says whether tax paid in another country has a limit here', (string) $worked->line('credit:'.$credit)->how);
        self::assertAddsUpAgain($worked);
    }

    #[Test]
    public function a_limited_credit_counts_up_to_the_tax_here_on_what_was_earned_there(): void
    {
        $third = $this->place('XX', 'country', 'Thirdland', country: 'XX');
        $rule = $this->relieved(DoubleTaxRelief::CREDIT, $this->upTo(DoubleTaxRelief::AFTER_COSTS));
        $this->record($this->there, 'profit', '3000', null)->assertCreated();
        $this->carried(self::CREDITS, '500', $this->paidIn($this->there));
        $worked = $this->worked();

        // 1,200 of tax times 3,000 over 12,000.
        self::assertSame(['300.000', '900.000'], [$this->amount($worked, 'credit_limit:YY'), $this->amount($worked, Tax::DUE)]);
        self::assertStringContainsString('1,200.000 KWD', (string) $worked->line('credit_limit:YY')->how);
        self::assertSame((int) $rule->id, $worked->line('credit_limit:YY')->ruleVersionId);
        self::assertAddsUpAgain($worked);

        // Tax a customer elsewhere held back. How much of the profit came from there is on no record.
        $received = $this->carried(self::CREDITS, '90', $this->paidIn($third, LegalTaxCredit::ON_INCOME_RECEIVED, '600'));
        $worked = $this->worked();
        self::assertSame('900.000', $this->amount($worked, Tax::DUE));
        self::assertStringContainsString('nobody has recorded that for this period in: Thirdland', (string) $worked->line('credit:'.$received)->how);

        // Nought is recorded, and nought of the tax here is on it.
        $this->record($third, 'profit', '0', null)->assertCreated();
        $worked = $this->worked();
        self::assertSame(['0.000', '900.000'], [$this->amount($worked, 'credit_limit:XX'), $this->amount($worked, Tax::DUE)]);

        // One limit for all of them together: 300 of 590.
        $rule = $this->relievedInstead($rule, DoubleTaxRelief::CREDIT, $this->upTo(DoubleTaxRelief::AFTER_COSTS, DoubleTaxRelief::ALL_COUNTRIES), '2.0');
        $worked = $this->worked();
        self::assertNull($worked->line('credit_limit:YY'));
        self::assertSame(['300.000', '900.000'], [$this->amount($worked, 'credit_limit'), $this->amount($worked, Tax::DUE)]);

        // By the income before its costs: 600 of 12,000 for one, and for the other nobody said what it was.
        $this->relievedInstead($rule, DoubleTaxRelief::CREDIT, $this->upTo(DoubleTaxRelief::BEFORE_COSTS), '3.0');
        $worked = $this->worked();
        self::assertSame(['60.000', '1140.000'], [$this->amount($worked, 'credit_limit:XX'), $this->amount($worked, Tax::DUE)]);
        self::assertNull($worked->line('credit_limit:YY'));
        self::assertAddsUpAgain($worked);
    }

    #[Test]
    public function an_exempted_profit_is_left_out_of_the_profit_taxed_here(): void
    {
        $rule = $this->relieved(DoubleTaxRelief::EXEMPTION, ['left_out_percent' => '95']);

        // The rule leaves something out, and how much nobody has said.
        $worked = $this->worked();
        self::assertSame(Unavailable::NOBODY_RECORDED_IT, $worked->line('relief:YY')->amount?->reason);
        self::assertNull($worked->figure(Tax::DUE)->money());

        $recorded = (int) $this->record($this->there, 'profit', '3000', null)->assertCreated()->json('data.id');
        $worked = $this->worked();
        self::assertSame(['-2850.000', '9150.000', '915.000'], $this->amounts($worked, 'relief:YY', Tax::TAXABLE_PROFIT, Tax::DUE));
        self::assertSame(['95', (int) $rule->id], [$worked->line('relief:YY')->rate, $worked->line('relief:YY')->ruleVersionId]);
        self::assertAddsUpAgain($worked);

        // A loss there, and a rule that speaks of profits only.
        $recorded = (int) $this->record($this->there, 'profit', '-400', null, ['instead_of' => $recorded, 'reason' => 'The first was of another year.'])->assertCreated()->json('data.id');
        $worked = $this->worked();
        self::assertSame(Unavailable::RULES_DO_NOT_SETTLE_IT, $worked->line('relief:YY')->amount?->reason);
        self::assertStringContainsString('does not say whether a loss is left out as well', (string) $worked->line('relief:YY')->amount->detail);
        self::assertNull($worked->figure(Tax::DUE)->money());

        // It is left out too: the profit taxed here is 400 more, and the tax paid there takes nothing off.
        $rule = $this->relievedInstead($rule, DoubleTaxRelief::EXEMPTION, ['left_out_percent' => '100', 'losses_too' => true], '2.0');
        $credit = $this->carried(self::CREDITS, '70', $this->paidIn($this->there));
        $worked = $this->worked();
        self::assertSame(['400.000', '12400.000', '1240.000'], $this->amounts($worked, 'relief:YY', Tax::TAXABLE_PROFIT, Tax::DUE));
        self::assertStringContainsString('leaves out the profit earned in Otherland', (string) $worked->line('credit:'.$credit)->how);

        // Or it stays in, by the wording that says so.
        $this->relievedInstead($rule, DoubleTaxRelief::EXEMPTION, ['left_out_percent' => '100', 'losses_too' => false], '3.0');
        $worked = $this->worked();
        self::assertSame([TaxComputationLine::MEMO, '12000.000', '1200.000'], [$worked->line('relief:YY')->level, ...$this->amounts($worked, Tax::TAXABLE_PROFIT, Tax::DUE)]);
    }

    #[Test]
    public function a_treaty_that_names_the_other_way_leaves_it_open_until_a_rule_says_it_stands_over_treaties(): void
    {
        $third = $this->place('XX', 'country', 'Thirdland', country: 'XX');
        $rule = $this->relieved(DoubleTaxRelief::CREDIT, ['credit_limit' => DoubleTaxRelief::WITHOUT_LIMIT]);
        $this->record($this->there, 'profit', '3000', null)->assertCreated();
        $this->carried(self::CREDITS, '500', $this->paidIn($this->there));
        $this->carried(self::CREDITS, '90', $this->paidIn($third, LegalTaxCredit::ON_INCOME_RECEIVED));
        self::assertSame('610.000', $this->amount($this->worked(), Tax::DUE));

        $this->inventedTreaty(more: ['relief_method' => DoubleTaxRelief::EXEMPTION, 'relief_article' => 'Article 9']);
        $open = $this->worked();
        self::assertSame(Unavailable::RULES_DO_NOT_SETTLE_IT, $open->line('relief:YY')->amount?->reason);
        self::assertStringContainsString("“\u{2068}Synthetic treaty\u{2069}” (Article 9)", (string) $open->line('relief:YY')->amount->detail);
        self::assertNull($open->figure(Tax::DUE)->money());

        $this->relievedInstead($rule, DoubleTaxRelief::CREDIT, ['credit_limit' => DoubleTaxRelief::WITHOUT_LIMIT, 'over_a_treaty' => true], '2.0');
        self::assertSame('610.000', $this->amount($this->worked(), Tax::DUE));

        // The page of the taxes says of the same credits what the working does.
        $credits = $this->actingAs($this->owner)->getJson('/api/v1/legal/entities/'.$this->entity->id.'/other-taxes?'.http_build_query(['from' => self::FROM, 'to' => self::TO]))
            ->assertOk()->json('data.taxes.'.TaxType::CORPORATE_INCOME.'.credits');
        self::assertSame(['610.000', 2, []], [$credits['liability_after_credits']['value'], count($credits['counted']), $credits['limits']]);
    }

    /** A treaty is known to leave the profit out, and how is written nowhere: the full tax would be a figure against it. */
    #[Test]
    public function a_treaty_that_leaves_the_profit_out_is_not_overlooked_where_no_rule_says_how(): void
    {
        $this->inventedTreaty(more: ['relief_method' => DoubleTaxRelief::EXEMPTION, 'relief_article' => 'Article 9']);
        $worked = $this->worked();

        self::assertSame(Unavailable::RULES_DO_NOT_SETTLE_IT, $worked->line('relief:YY')->amount?->reason);
        self::assertStringContainsString('no approved rule of this place says how that is worked out', (string) $worked->line('relief:YY')->amount->detail);
        self::assertNull($worked->figure(Tax::DUE)->money());
    }

    /** Only what was earned here is in the profit taxed here, so nothing from abroad is left out of it or credited against it. */
    #[Test]
    public function a_place_that_taxes_its_own_result_has_nothing_to_relieve(): void
    {
        $this->rules($this->here, ['own' => [RuleOutcome::PROFIT_DIVISION, ['divided_by' => ProfitDivision::OWN_RESULT]]], 'accounting_and_audit');
        $this->record($this->here, 'profit', '5000', null)->assertCreated();
        $this->record($this->there, 'profit', '3000', null)->assertCreated();
        $credit = $this->carried(self::CREDITS, '70', $this->paidIn($this->there));
        $worked = $this->worked();

        self::assertNull($worked->line('relief:YY'));
        self::assertSame('500.000', $this->amount($worked, Tax::DUE));
        self::assertStringContainsString('Only what was earned here is taxed here', (string) $worked->line('credit:'.$credit)->how);
    }

    #[Test]
    public function the_page_where_figures_are_recorded_says_what_a_relief_still_needs(): void
    {
        $this->relieved(DoubleTaxRelief::EXEMPTION, ['left_out_percent' => '100']);
        $places = fn (): array => array_column($this->actingAs($this->owner)->getJson('/api/v1/legal/entities/'.$this->entity->id.'/tax-adjustments?'.http_build_query([
            'company_id' => $this->company->id, 'from' => self::FROM, 'to' => self::TO,
        ]))->assertOk()->json('data.places'), null, 'name');

        ['Fixtureland' => $home, 'Otherland' => $abroad] = $places();
        self::assertStringContainsString('What was earned in another country is left out of the profit taxed here.', $home['also'][0]['en']);
        self::assertStringContainsString('of Fixtureland needs the profit earned here', $abroad['also'][0]['en']);
        self::assertSame([true, [['profit', true, null]]], [$abroad['is_open'], array_map(static fn (array $one): array => [$one['measure'], $one['asked'], $one['here']], $abroad['figures'])]);

        $this->record($this->there, 'profit', '0', null)->assertCreated();
        self::assertFalse($places()['Otherland']['is_open']);
    }

    // ───────────────────────────────────── the invented rules ─────────────────────────────────────

    /**
     * In the pack of another subject: what replaces it says nothing about the rate.
     *
     * @param  array<string, mixed>  $terms
     */
    private function relieved(string $method, array $terms): LegalRuleVersion
    {
        return $this->rules($this->here, ['relief' => [RuleOutcome::DOUBLE_TAX_RELIEF, ['relief_method' => $method, ...$terms]]], 'accounting_and_audit')['relief'];
    }

    /** @param  array<string, mixed>  $terms */
    private function relievedInstead(LegalRuleVersion $of, string $method, array $terms, string $label): LegalRuleVersion
    {
        return $this->supersedeApprovedRule(
            $of, ['tax' => TaxType::CORPORATE_INCOME, 'relief_method' => $method, ...$terms], $label, $label, effectiveFrom: self::FROM,
        );
    }

    /** @return array<string, string> */
    private function upTo(string $income, string $reach = DoubleTaxRelief::EACH_COUNTRY): array
    {
        return ['credit_limit' => DoubleTaxRelief::LIMITED, 'income_counted' => $income, 'limited_for' => $reach];
    }

    /**
     * Tax paid in another country, as the register asks for it.
     *
     * @return array<string, mixed>
     */
    private function paidIn(Jurisdiction $country, string $on = LegalTaxCredit::ON_BRANCH_PROFIT, ?string $income = null): array
    {
        return [
            'tax_type' => TaxType::CORPORATE_INCOME, 'period_from' => self::FROM, 'period_to' => self::TO,
            'taxed_in_id' => (int) $country->id, 'taxed_on' => $on, ...($income === null ? [] : ['income_amount' => $income]),
        ];
    }

    /** @return list<string|null> */
    private function amounts(TaxComputation $worked, string ...$keys): array
    {
        return array_map(fn (string $key): ?string => $this->amount($worked, $key), array_values($keys));
    }
}
