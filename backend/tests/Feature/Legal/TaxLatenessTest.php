<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Company;
use App\Models\CurrencyRate;
use App\Models\LegalEntityFact;
use App\Models\LegalFiling;
use App\Models\LegalRisk;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HoldsReceipts;
use Tests\Support\PreparesFilings;
use Tests\TestCase;

/**
 * What it could cost that a return or a tax was late.
 *
 * Today is 10 December 2026. November's value added tax comes to 39 and was due on the 1st, so it is
 * nine days late unless a test says otherwise. Every penalty here is made up for the test.
 */
final class TaxLatenessTest extends TestCase
{
    use HoldsReceipts;
    use PreparesFilings;
    use RefreshDatabase;

    /** Interest: a fifth of a percent for each day, of what was not paid. */
    private const DAILY = ['unit' => 'percent', 'rate' => '0.2', 'per' => 'day', 'basis' => 'unpaid_tax', 'tax' => TaxType::VAT, 'breach' => RuleOutcome::LATE_PAYMENT];

    /** Two percent for each month begun, and never more than ten. */
    private const MONTHLY = ['unit' => 'percent', 'rate' => '2', 'per' => 'month', 'part_period' => 'counts_in_full', 'cap' => '10', 'basis' => 'unpaid_tax', 'tax' => TaxType::VAT, 'breach' => RuleOutcome::LATE_PAYMENT];

    /** Fifty for each month, up to two hundred. It does not say what a part of a month costs. */
    private const FIXED = ['unit' => 'currency:KWD', 'amount' => '50', 'per' => 'month', 'cap' => '200', 'tax' => TaxType::VAT, 'breach' => RuleOutcome::LATE_FILING];

    private ?LegalRuleVersion $asking = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAFilingDesk();
        $this->dueOn('2026-12-01');
    }

    #[Test]
    public function what_paying_late_could_cost_names_the_rule_the_days_and_the_cap(): void
    {
        $rule = $this->penalty(self::MONTHLY);
        [$charge] = $this->delay(RuleOutcome::LATE_PAYMENT)['charges'];

        // One month begun: two percent of 39.
        self::assertSame(['0.780', 'estimated', 'KWD', 'no'], [$charge['figure']['value'], $charge['figure']['state'], $charge['figure']['currency'], $charge['reached_the_cap']]);
        self::assertSame([(int) $rule->id, '2', '10', 'month'], [$charge['rule_version_id'], $charge['terms']['percentage'], $charge['terms']['cap'], $charge['terms']['per']]);
        self::assertNotEmpty($charge['figure']['basis']);
        self::assertNotEmpty($charge['figure']['basis_ar']);
        self::assertSame([['39.000', '2026-12-01', '2026-12-10', 9, false, '1']], array_map(static fn (array $one): array => [
            $one['on']['value'], $one['late_from'], $one['late_until'], $one['days_late'], $one['paid_since'], $one['periods']['most'],
        ], $charge['counted']));

        // Left until next autumn it would be eleven months begun, and the rule stops at ten percent.
        $later = $this->delay(RuleOutcome::LATE_PAYMENT, '2027-10-10');
        self::assertSame(['3.900', 'yes', 313, '2027-10-10'], [$later['charges'][0]['figure']['value'], $later['charges'][0]['reached_the_cap'], $later['days_late'], $later['until']]);
    }

    /** The return and the money are late apart, and each has the rules that are about it. */
    #[Test]
    public function a_rule_that_does_not_say_what_a_part_costs_answers_with_both_ends(): void
    {
        $this->penalty(self::FIXED, 'vat.late_return', publish: false);
        $this->penalty(self::DAILY, 'vat.interest');
        $filing = $this->delay(RuleOutcome::LATE_FILING);
        $payment = $this->delay(RuleOutcome::LATE_PAYMENT);

        self::assertSame(['range', '0.000', '50.000'], [$filing['charges'][0]['figure']['state'], $filing['charges'][0]['figure']['low'], $filing['charges'][0]['figure']['high']]);
        self::assertCount(1, $filing['charges']);
        self::assertSame(['estimated', '0.702'], [$payment['charges'][0]['figure']['state'], $payment['charges'][0]['figure']['value']]);
        self::assertSame([9, true, 9, true], [$filing['days_late'], $filing['goes_on'], $payment['days_late'], $payment['goes_on']]);

        // Nothing here adds one to the other.
        self::assertSame(['late', 'unplaced', 'contested'], array_slice(array_keys($this->lateness()), -3));
        self::assertStringNotContainsString('50.702', (string) json_encode($this->lateness()));
    }

    /** 14 four days late and 25 nine days late: 0.112 and 0.450. */
    #[Test]
    public function each_payment_is_late_for_its_own_days(): void
    {
        $this->penalty(self::DAILY);
        $this->paid('14.000', '2026-12-05');
        $delay = $this->delay(RuleOutcome::LATE_PAYMENT);
        [$charge] = $delay['charges'];

        self::assertSame('0.562', $charge['figure']['value']);
        self::assertSame([['14.000', 4, true, '0.112'], ['25.000', 9, false, '0.450']], array_map(static fn (array $one): array => [
            $one['on']['value'], $one['days_late'], $one['paid_since'], $one['charge']['value'],
        ], $charge['counted']));

        // The rest is paid today, and it stops there however far ahead the question looks.
        $this->paid('25.000', '2026-12-10');
        $delay = $this->delay(RuleOutcome::LATE_PAYMENT, '2027-03-01');
        self::assertSame(['0.562', false, '2026-12-10'], [$delay['charges'][0]['figure']['value'], $delay['goes_on'], $delay['until']]);
    }

    #[Test]
    public function what_was_paid_by_its_day_was_not_late_and_what_was_paid_over_was_late_for_nothing(): void
    {
        $this->penalty(self::DAILY);
        // Written down first and made second: the order of the days counts, not that of the typing.
        $this->paid('50.000', '2026-12-06');
        self::assertSame([['39.000', 5]], $this->counted());

        // 9 were left of the tax after the first of December, and nine of the 50 settled it.
        $this->paid('30.000', '2026-12-01');
        self::assertSame([['9.000', 5]], $this->counted());
    }

    /** 240 dirhams at twelve to a dinar are twenty, on the day they were paid and on no other. */
    #[Test]
    public function a_payment_in_another_currency_counts_at_the_rate_of_its_day_or_not_at_all(): void
    {
        $this->penalty(self::DAILY, 'vat.interest', publish: false);
        $this->penalty(self::FIXED, 'vat.late_return');
        $this->exchange('AED', '12.000000', '2026-12-05');
        $this->exchange('AED', '20.000000', '2026-12-08');
        $this->paid('240.00', '2026-12-05', 'AED');
        self::assertSame([['20.000', 4], ['19.000', 9]], $this->counted());

        // A currency with no rate at all: what is left of the tax is not known, and neither is a share of it.
        $this->paid('10.00', '2026-12-06', 'USD');
        $answer = $this->lateness()['late'][0]['delays'];
        [$interest] = $answer[1]['charges'];

        self::assertSame(['unavailable', Unavailable::MISSING_EXCHANGE_RATE], [$interest['figure']['state'], $interest['figure']['reason']]);
        self::assertSame([], $interest['counted']);
        self::assertSame('50.000', $answer[0]['charges'][0]['figure']['high']);
    }

    /** One entity owes a country and a state. A penalty of the country's is about the country's own tax. */
    #[Test]
    public function a_countrys_penalty_is_not_put_against_what_a_state_is_owed(): void
    {
        $this->penalty([...self::FIXED, 'tax' => TaxType::SALES], 'sales.late_return');
        $state = $this->placeCalled('ZZ-N', 'state', 'Northern State', 'ولاية الشمال', $this->jurisdiction);
        $asked = $this->approvedRule($state, RuleOutcome::FILING_REQUIREMENT, ['form' => 'FX-N', 'frequency' => 'month', 'tax' => TaxType::SALES],
            key: 'sales.return', packCode: 'FIX.north.filing', topic: 'governance_and_filings');
        DB::table('legal_obligations')->where('id', $this->dutyIn($state)->id)->update([
            'determined_rule_version_id' => $asked->id, 'due_rule_version_id' => $asked->id, 'due_on' => '2026-12-01', 'due_timezone' => 'Asia/Kuwait',
        ]);
        $late = collect($this->lateness()['late'])->keyBy(static fn (array $row): string => $row['place']['name']);

        self::assertSame([], $late['Northern State']['delays'][0]['charges']);

        $this->approvedRule($state, RuleOutcome::PENALTY, [...self::FIXED, 'tax' => TaxType::SALES, 'amount' => '8'], key: 'sales.north_late', packCode: 'FIX.north', topic: 'penalties');
        $late = collect($this->lateness()['late'])->keyBy(static fn (array $row): string => $row['place']['name']);
        self::assertSame(['8'], array_column(array_column($late['Northern State']['delays'][0]['charges'], 'terms'), 'amount'));
    }

    /** A return handed in on the tenth is nine days late next spring as well. */
    #[Test]
    public function a_return_handed_in_late_stops_being_late_on_its_day(): void
    {
        $this->penalty(['amount' => '10', 'unit' => 'currency:KWD', 'per' => 'day', 'tax' => TaxType::VAT, 'breach' => RuleOutcome::LATE_FILING]);
        self::assertSame('810.000', $this->delay(RuleOutcome::LATE_FILING, '2027-02-20')['charges'][0]['figure']['value']);

        $this->handedIn($this->approvedFiling())->assertCreated();
        $delay = $this->delay(RuleOutcome::LATE_FILING, '2027-02-20');

        self::assertSame(['90.000', '2026-12-10', 9, false], [$delay['charges'][0]['figure']['value'], $delay['until'], $delay['days_late'], $delay['goes_on']]);
    }

    #[Test]
    public function an_amendment_does_not_make_a_return_that_was_in_time_late(): void
    {
        $this->penalty(self::FIXED);
        $this->dueOn('2026-12-28');
        $first = $this->approvedFiling();
        $this->handedIn($first)->assertCreated();

        $second = (int) $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$first.'/amendments', ['reason' => 'An invoice was posted late.'])->assertCreated()->json('data.id');
        $this->made($second)->assertCreated();
        $document = DB::table('legal_filing_artifacts')->where('legal_filing_id', $second)->first();
        $this->travelTo(CarbonImmutable::parse('2027-01-20 09:00:00', 'Asia/Kuwait'));
        DB::table('legal_filing_submissions')->insert([
            'legal_filing_id' => $second, 'company_id' => $document->company_id, 'legal_entity_id' => $document->legal_entity_id, 'artifact_id' => $document->id,
            'channel' => 'manual', 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('legal_filings')->where('id', $second)->update(['status' => LegalFiling::SUBMITTED]);

        self::assertSame([RuleOutcome::LATE_PAYMENT], array_column($this->lateness()['late'][0]['delays'], 'for'));
    }

    #[Test]
    public function nothing_is_late_before_its_day_or_once_it_was_done_in_time(): void
    {
        $this->penalty(self::DAILY);
        $this->dueOn('2026-12-10');
        self::assertSame([], $this->lateness()['late']);

        // The day itself is still in time; the next one is not.
        self::assertSame(1, $this->delay(RuleOutcome::LATE_PAYMENT, '2026-12-11')['days_late']);

        $this->handedIn($this->approvedFiling())->assertCreated();
        $this->paid('39.000', '2026-12-10');
        self::assertSame([], $this->lateness('2027-06-01')['late']);
    }

    #[Test]
    public function the_law_is_the_law_of_the_day_it_was_due(): void
    {
        $first = $this->penalty(self::MONTHLY);
        $this->supersedeApprovedRule($first, [...self::MONTHLY, 'rate' => '5'], effectiveFrom: '2026-12-05');

        self::assertSame(['0.780', (int) $first->id], [$this->delay(RuleOutcome::LATE_PAYMENT)['charges'][0]['figure']['value'], $this->delay(RuleOutcome::LATE_PAYMENT)['charges'][0]['rule_version_id']]);

        $this->dueOn('2026-12-06');
        self::assertSame('1.950', $this->delay(RuleOutcome::LATE_PAYMENT)['charges'][0]['figure']['value']);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function rulesThatDoNotSay(): iterable
    {
        yield 'which delay' => [array_diff_key(self::FIXED, ['breach' => 0]), 'neither'];
        yield 'which tax' => [array_diff_key(self::FIXED, ['tax' => 0]), 'none'];
    }

    /** @param  array<string, mixed>  $outcome */
    #[Test]
    #[DataProvider('rulesThatDoNotSay')]
    public function a_rule_that_does_not_say_what_it_is_for_is_put_against_nothing(array $outcome, string $says): void
    {
        $this->penalty($outcome, 'late.fixed');
        $answer = $this->lateness();

        self::assertSame([[], []], array_column($answer['late'][0]['delays'], 'charges'));
        self::assertCount(1, $answer['unplaced']);
        self::assertSame('50', $answer['unplaced'][0]['terms']['amount']);
        self::assertStringContainsString($says, $answer['unplaced'][0]['why']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $answer['unplaced'][0]['why_ar']);
    }

    #[Test]
    public function a_draft_another_tax_and_another_place_price_nothing(): void
    {
        $this->penalty([...self::FIXED, 'tax' => TaxType::WITHHOLDING], 'withholding.late', publish: false);
        $this->approvedRule($this->jurisdiction, RuleOutcome::PENALTY, self::DAILY, key: 'vat.draft', packCode: 'FIX.drafts', topic: 'corporate_tax', activate: false, publish: false);
        $state = $this->placeCalled('ZZ-N', 'state', 'Northern State', 'ولاية الشمال', $this->jurisdiction);
        $this->approvedRule($state, RuleOutcome::PENALTY, self::DAILY, key: 'vat.north', packCode: 'FIX.north', topic: 'penalties');
        $answer = $this->lateness();

        self::assertSame([[], []], array_column($answer['late'][0]['delays'], 'charges'));
        self::assertSame([], $answer['unplaced']);

        // No rule is not a rule that says nought.
        self::assertSame(
            [['unavailable', Unavailable::NO_RATE_RULE_IN_FORCE], ['unavailable', Unavailable::NO_RATE_RULE_IN_FORCE]],
            array_map(static fn (array $delay): array => [$delay['why_none']['state'], $delay['why_none']['reason']], $answer['late'][0]['delays']),
        );
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function sharesOfWhatIsNotKnown(): iterable
    {
        yield 'a share of the turnover' => [[...self::DAILY, 'basis' => 'turnover']];
        yield 'a share of nothing it names' => [array_diff_key(self::DAILY, ['basis' => 0])];
        yield 'so much for each transaction' => [['unit' => 'currency:KWD', 'amount' => '5', 'per' => 'per_transaction', 'tax' => TaxType::VAT, 'breach' => RuleOutcome::LATE_PAYMENT]];
    }

    /** @param  array<string, mixed>  $outcome */
    #[Test]
    #[DataProvider('sharesOfWhatIsNotKnown')]
    public function a_rule_that_asks_for_what_is_not_here_has_no_figure_and_says_what(array $outcome): void
    {
        $this->penalty($outcome);
        [$charge] = $this->delay(RuleOutcome::LATE_PAYMENT)['charges'];

        self::assertSame(['unavailable', null], [$charge['figure']['state'], $charge['figure']['value']]);
        self::assertNotEmpty($charge['figure']['detail']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $charge['figure']['detail_ar']);
    }

    /** More came back in the month than was charged. A share of nothing is nothing; a fine is a fine. */
    #[Test]
    public function where_nothing_was_due_only_the_fixed_charge_is_left(): void
    {
        $this->document($this->company, '2026-11-28', '2000.000', '100.000', 'out_refund');
        $this->penalty([...self::DAILY, 'basis' => 'tax_due', 'breach' => RuleOutcome::LATE_FILING], 'vat.share', publish: false);
        $this->penalty(['amount' => '25', 'unit' => 'currency:KWD', 'tax' => TaxType::VAT, 'breach' => RuleOutcome::LATE_FILING], 'vat.once');
        $answer = $this->lateness();

        self::assertSame([RuleOutcome::LATE_FILING], array_column($answer['late'][0]['delays'], 'for'));
        self::assertSame(['vat.once' => '25.000', 'vat.share' => '0.000'], collect($answer['late'][0]['delays'][0]['charges'])->sortBy('rule_key')->mapWithKeys(
            static fn (array $charge): array => [$charge['rule_key'] => $charge['figure']['value']],
        )->all());
    }

    /** What nobody has recorded about the entity leaves the rule open, and it is not left out for it. */
    #[Test]
    public function a_rule_waiting_for_a_fact_says_so_and_one_that_does_not_apply_is_not_there(): void
    {
        $taxedAs = ['taxed_as' => ['type' => RuleInputs::STRING, 'source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::TAX_CLASSIFICATION]];
        $isACompany = ['compare' => ['input' => 'taxed_as', 'op' => '=', 'value' => 'domestic_corporation']];
        $large = ['large' => ['type' => RuleInputs::BOOLEAN, 'source' => RuleInputs::FROM_SUPPLIED, 'label' => 'A large taxpayer', 'label_ar' => 'مكلف كبير']];
        $this->approvedRule($this->jurisdiction, RuleOutcome::PENALTY, self::DAILY, key: 'vat.large', packCode: 'FIX.penalties', topic: 'penalties',
            expression: ['compare' => ['input' => 'large', 'op' => '=', 'value' => true]], inputs: $large, publish: false);
        $this->approvedRule($this->jurisdiction, RuleOutcome::PENALTY, [...self::DAILY, 'rate' => '1'], key: 'vat.companies', packCode: 'FIX.penalties', topic: 'penalties',
            expression: $isACompany, inputs: $taxedAs);
        LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'fact_key' => LegalFactKey::TAX_CLASSIFICATION, 'effective_from' => '2026-01-01', 'recorded_at' => now(),
            'value' => ['classification' => 'partnership', 'jurisdiction_code' => $this->jurisdiction->code, 'basis' => 'Made up for the test'], 'provenance' => LegalFactKey::OBSERVED,
        ]);

        $charges = $this->delay(RuleOutcome::LATE_PAYMENT)['charges'];

        self::assertSame([['vat.large', 'unknown', '0.702']], array_map(static fn (array $one): array => [$one['rule_key'], $one['applies'], $one['figure']['value']], $charges));
        self::assertNotSame([], $charges[0]['waiting_for']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $charges[0]['waiting_for'][0]['label_ar']);
    }

    /** A reviewer said that a law charges one of two. Both are shown, and each names the other. */
    #[Test]
    public function two_charges_of_which_only_one_is_made_name_each_other(): void
    {
        $this->penalty(self::MONTHLY, 'vat.monthly', publish: false)->rule()->update(['exclusivity_group' => 'late-payment']);
        $this->penalty(self::DAILY, 'vat.daily')->rule()->update(['exclusivity_group' => 'late-payment']);
        $charges = $this->delay(RuleOutcome::LATE_PAYMENT)['charges'];

        self::assertCount(2, $charges);
        self::assertSame([$charges[1]['title'], $charges[0]['title']], [$charges[0]['instead_of'][0]['title'], $charges[1]['instead_of'][0]['title']]);
    }

    /**
     * The rule the whole of this rests on: what a rule could charge and what an authority charged
     * are told in words of their own, in both languages, and are never one figure.
     */
    #[Test]
    public function an_estimate_and_a_penalty_an_authority_imposed_never_share_a_word(): void
    {
        $this->penalty(self::DAILY);
        $this->risk(['penalty_basis' => RiskVocabulary::IMPOSED, 'penalty_amount' => '120', 'penalty_currency' => 'KWD']);
        $this->risk(['penalty_basis' => RiskVocabulary::ESTIMATED_FROM_A_RULE, 'penalty_amount' => '77', 'penalty_currency' => 'KWD']);
        $this->risk(['penalty_basis' => RiskVocabulary::ASSUMED, 'penalty_amount' => '88', 'penalty_currency' => 'KWD']);
        $this->risk(['penalty_basis' => RiskVocabulary::IMPOSED, 'penalty_amount' => '55', 'penalty_currency' => 'KWD', 'legal_obligation_id' => $this->dutyIn($this->jurisdiction)->id]);
        $answer = $this->lateness();
        $imposed = $answer['late'][0]['charged_by_an_authority'];
        $figure = $this->delay(RuleOutcome::LATE_PAYMENT)['charges'][0]['figure'];

        // Only what an authority imposed over this return: not what was worked out or assumed, and
        // not what it imposed over another.
        self::assertSame([['120.000', 'ok', RiskVocabulary::IMPOSED]], array_map(static fn (array $one): array => [$one['figure']['value'], $one['figure']['state'], $one['penalty_basis']], $imposed));
        self::assertSame(['0.702', 'estimated', RiskVocabulary::ESTIMATED_FROM_A_RULE], [$figure['value'], $figure['state'], $answer['penalty_basis']]);
        self::assertNotContains($answer['penalty_basis'], RiskVocabulary::IMPOSED_BASES);

        foreach (['label' => 'mposed', 'label_ar' => 'مفروضة'] as $in => $word) {
            self::assertStringContainsString($word, $imposed[0][$in]);
            self::assertStringNotContainsString($word, $answer[$in]);
            self::assertNotSame($imposed[0][$in], $answer[$in]);
        }

        // No sentence about the estimate says that it was imposed, and no figure holds both.
        self::assertStringNotContainsString('mposed', $figure['basis']);
        self::assertStringNotContainsString('120.702', (string) json_encode($answer));
    }

    /** One rule, one delay, two pages: the tax centre and the risk register say the same amount. */
    #[Test]
    public function the_risk_register_prices_the_same_delay_the_same(): void
    {
        $rule = $this->penalty(self::MONTHLY);
        $risk = $this->risk([]);
        $made = $this->callAs($this->owner, 'POST', '/api/v1/legal/entities/'.$this->entity->id.'/risks/'.$risk->id.'/penalty-estimates', [
            'legal_rule_version_id' => $rule->id, 'late_from' => '2026-12-01', 'late_until' => '2026-12-10', 'base_amount' => '39', 'base_currency' => 'KWD',
        ])->assertCreated()->json('data.figures');
        [$charge] = $this->delay(RuleOutcome::LATE_PAYMENT)['charges'];

        self::assertSame([$made['figure']['value'], $made['days_late'], $made['reached_the_cap']], [$charge['figure']['value'], $charge['counted'][0]['days_late'], $charge['reached_the_cap']]);
        self::assertSame('0.780', $made['figure']['value']);
    }

    #[Test]
    public function a_share_of_the_tax_costs_what_the_tax_costs_and_a_fixed_charge_does_not(): void
    {
        $this->penalty(self::DAILY, 'vat.interest', publish: false);
        $this->penalty(self::FIXED, 'vat.late_return');
        $reader = $this->userWith([Permissions::DASHBOARD_VIEW, Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE], [(int) $this->company->id]);
        $answer = $this->asks($reader)->assertOk();
        $delays = collect($answer->json('data.late.0.delays'))->keyBy('for');

        self::assertSame(['unavailable', Unavailable::NOT_PERMITTED], [$delays[RuleOutcome::LATE_PAYMENT]['charges'][0]['figure']['state'], $delays[RuleOutcome::LATE_PAYMENT]['charges'][0]['figure']['reason']]);
        self::assertSame('50.000', $delays[RuleOutcome::LATE_FILING]['charges'][0]['figure']['high']);

        foreach (['39.000', '0.702'] as $kept) {
            self::assertStringNotContainsString($kept, (string) $answer->getContent());
        }

        $this->asks($this->userWith([Permissions::DASHBOARD_VIEW, Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE], [(int) $this->company->id]))->assertForbidden();
        $this->asks($this->userWithEverything([(int) Company::query()->withoutGlobalScopes()->whereKeyNot($this->company->id)->value('id')]))->assertNotFound();
    }

    #[Test]
    public function the_day_asked_about_is_today_or_one_to_come_within_a_year(): void
    {
        $this->asks($this->owner, '2026-12-09')->assertUnprocessable()->assertJsonValidationErrors('until');
        $this->asks($this->owner, '2027-12-12')->assertUnprocessable()->assertJsonValidationErrors('until');
        self::assertFalse($this->lateness()['is_a_day_to_come']);
        self::assertTrue($this->lateness('2026-12-11')['is_a_day_to_come']);
    }

    /** Asking what it could cost changes nothing and puts nothing on any register. */
    #[Test]
    public function asking_records_nothing(): void
    {
        $this->penalty(self::DAILY);
        $before = $this->rowsNow();
        $this->lateness('2027-03-01');

        self::assertSame($before, $this->rowsNow());
    }

    #[Test]
    public function a_penalty_may_say_which_tax_and_which_delay_it_is_for_and_only_in_words_that_are_known(): void
    {
        self::assertSame([], RuleOutcome::problemsWith(RuleOutcome::PENALTY, self::DAILY));
        self::assertSame(['malformed:breach'], RuleOutcome::problemsWith(RuleOutcome::PENALTY, [...self::DAILY, 'breach' => 'being_rude']));
        self::assertSame(['malformed:tax'], RuleOutcome::problemsWith(RuleOutcome::PENALTY, [...self::DAILY, 'tax' => 'window_tax']));
        // The ones approved before either could be said are still what they were.
        self::assertSame([], RuleOutcome::problemsWith(RuleOutcome::PENALTY, ['amount' => '100', 'unit' => 'currency:KWD']));
    }

    // ------------------------------------------------------------------ helpers

    private function dueOn(string $day): void
    {
        $this->asking ??= $this->approvedRule($this->jurisdiction, RuleOutcome::FILING_REQUIREMENT, [
            'form' => 'FX-1', 'frequency' => 'month', 'tax' => TaxType::VAT,
        ], key: 'vat.return', packCode: 'FIX.filing', topic: 'governance_and_filings');

        DB::table('legal_obligations')->where('id', $this->duty->id)->update([
            'determined_rule_version_id' => $this->asking->id, 'due_rule_version_id' => $this->asking->id, 'due_on' => $day, 'due_timezone' => 'Asia/Kuwait',
        ]);
    }

    /** @param  array<string, mixed>  $outcome */
    private function penalty(array $outcome, string $key = 'vat.late', bool $publish = true): LegalRuleVersion
    {
        return $this->approvedRule($this->jurisdiction, RuleOutcome::PENALTY, $outcome, key: $key, packCode: 'FIX.penalties', topic: 'penalties', publish: $publish);
    }

    private function paid(string $amount, string $on, string $currency = 'KWD'): void
    {
        static $sequence = 0;

        $this->callAs($this->owner, 'POST', '/api/v1/legal/entities/'.$this->entity->id.'/tax-payments', [
            'company_id' => $this->company->id, 'jurisdiction_id' => $this->jurisdiction->id, 'tax' => TaxType::VAT,
            'period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'amount' => $amount, 'currency' => $currency, 'paid_on' => $on, 'reference' => 'FIX-'.++$sequence, 'document_id' => $this->receiptOf($this->entity),
        ])->assertCreated();
    }

    private function exchange(string $currency, string $units, string $on): void
    {
        static $sequence = 990;

        CurrencyRate::query()->create([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => ++$sequence, 'currency_code' => $currency, 'company_id' => null,
            'base_currency_code' => 'KWD', 'rate_date' => $on, 'rate' => $units, 'inverse_rate' => bcdiv('1', $units, 12), 'source' => 'odoo', 'synced_at' => now(),
        ]);
    }

    /** @param  array<string, mixed>  $with */
    private function risk(array $with): LegalRisk
    {
        return LegalRisk::query()->withoutLegalEntityScope()->create($with + [
            'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $this->jurisdiction->id, 'legal_obligation_id' => $this->duty->id,
            'title' => 'The return was filed late', 'title_ar' => 'قُدِّم الإقرار متأخراً', 'description' => 'For this test.', 'description_ar' => 'لهذا الاختبار.',
            'severity' => 'high', 'likelihood' => 'likely', 'provenance' => 'observed', 'determination' => 'possible', 'remediation_state' => 'open',
            'detected_on' => '2026-12-02', 'recorded_at' => now(),
        ]);
    }

    private function asks(User $reader, ?string $until = null): TestResponse
    {
        return $this->callAs($reader, 'GET', '/api/v1/legal/entities/'.$this->entity->id.'/tax-lateness?'.http_build_query(array_filter([
            'company_id' => $this->company->id, 'from' => '2026-11-01', 'to' => '2026-11-30', 'until' => $until,
        ])));
    }

    /** @return array<string, mixed> */
    private function lateness(?string $until = null): array
    {
        return $this->asks($this->owner, $until)->assertOk()->json('data');
    }

    /** @return array<string, mixed> */
    private function delay(string $for, ?string $until = null): array
    {
        return collect($this->lateness($until)['late'])->sole()['delays'][$for === RuleOutcome::LATE_FILING ? 0 : count($this->lateness($until)['late'][0]['delays']) - 1];
    }

    /** @return list<array{0: string, 1: int}> */
    private function counted(): array
    {
        return array_map(static fn (array $one): array => [$one['on']['value'], $one['days_late']], $this->delay(RuleOutcome::LATE_PAYMENT)['charges'][0]['counted']);
    }

    /** @return array<string, int> */
    private function rowsNow(): array
    {
        return collect(['legal_risks', 'legal_penalty_estimates', 'legal_obligations', 'legal_filings', 'legal_tax_payments', 'legal_tax_provisions', 'calculation_artifacts'])
            ->mapWithKeys(static fn (string $table): array => [$table => DB::table($table)->count()])->all();
    }
}
