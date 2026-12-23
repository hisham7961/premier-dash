<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Simulation\LawfulPlanning;
use App\Domain\Legal\Tax\CorporateTaxComputation as Tax;
use App\Domain\Legal\Tax\RateBasis;
use App\Domain\Legal\Tax\RateTerms;
use App\Domain\Legal\Tax\TaxComputation;
use App\Domain\Legal\Tax\TaxComputationLine;
use App\Domain\Legal\Tax\TaxRelief;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Company;
use App\Models\Currency;
use App\Models\CurrencyRate;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityFact;
use App\Models\LegalRuleVersion;
use App\Models\LegalTaxAdjustment;
use App\Models\User;
use App\Providers\Legal\BooksFilingFigures;
use App\Providers\Legal\RuleWorkings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsBooks;
use Tests\Support\RunsATaxLedger;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\TestCase;

/**
 * The tax on a profit, worked out for every place that charges one.
 *
 * A country and a state in it are two authorities. What is tested is that each is owed its own tax
 * by its own rules, that neither borrows the other's, and that the two are never one figure.
 */
final class ProfitTaxByPlaceTest extends TestCase
{
    use KeepsBooks, RefreshDatabase, RunsATaxLedger, SupersedesAnApprovedRule;

    private const FROM = '2026-01-01';

    private const TO = '2026-11-30';

    private User $owner;

    private Jurisdiction $country;

    private Jurisdiction $state;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->owner = $this->userWith([], [], true);
        $this->contextFor($this->owner);

        $this->country = $this->jurisdiction = $this->place('ZZ', 'country', 'Fixtureland', 'بلاد التجربة');
        $this->state = $this->place('ZZ-N', 'state', 'Northshire', 'الشمال', (int) $this->country->id);
        $this->entity = $this->anEntityOwning($this->company);
        LegalEntity::query()->withoutGlobalScopes()->whereKey($this->entity->id)->update([
            'jurisdiction_id' => $this->state->id, 'country_code' => 'ZZ', 'formation_date' => self::FROM,
        ]);
        $this->entity = LegalEntity::query()->withoutGlobalScopes()->findOrFail($this->entity->id);

        // Earned 20,000 and spent 8,000.
        $this->openBook($this->company);
        $this->booksRead($this->company, '2026-12-09 22:00:00');
        $this->document($this->company, '2026-03-05', '20000.000');
        $this->document($this->company, '2026-04-12', '5000.000', type: 'in_invoice');
        $this->journalEntry($this->company, '2026-04-30', [['5000', '3000', '0'], ['1200', '0', '3000']]);
    }

    #[Test]
    public function a_country_and_a_state_in_it_each_charge_their_own_tax_on_the_same_profit(): void
    {
        $federal = $this->profitTax($this->country, '10', publish: false);
        $this->adjustmentRule($this->country, 'fines', '100', RateBasis::ADDED_BACK);
        $local = $this->profitTax($this->state, '4', publish: false);
        $this->adjustmentRule($this->state, 'dividends', '80', RateBasis::LEFT_OUT);
        $this->adjust('added_back', 'Traffic fines', 'profit.fines', '500');
        $this->adjust('left_out', 'Dividend received', 'profit.dividends', '1000');

        $worked = $this->worked();

        // The country: 12,000 and the 500 put back, at ten. The state: 12,000 less four fifths of
        // 1,000, at four. Neither makes the other's adjustment.
        self::assertSame(['12500.000', '1250.000'], [$this->amount($worked, Tax::TAXABLE_PROFIT), $this->amount($worked, Tax::DUE)]);
        self::assertSame(['11200.000', '448.000'], [$this->amount($worked, 'ZZ-N:'.Tax::TAXABLE_PROFIT), $this->amount($worked, 'ZZ-N:'.Tax::DUE)]);
        self::assertSame((int) $federal->id, $worked->line(Tax::CHARGE)->ruleVersionId);
        self::assertSame((int) $local->id, $worked->line('ZZ-N:'.Tax::CHARGE)->ruleVersionId);
        self::assertSame(['Fixtureland', 'Northshire'], [$worked->line(Tax::DUE)->place, $worked->line('ZZ-N:'.Tax::DUE)->place]);
        self::assertSame('الشمال', $worked->line('ZZ-N:'.Tax::DUE)->placeAr);

        // Two taxes owed to two authorities. Their sum is owed to nobody and is nowhere.
        self::assertNotContains('1698.000', array_map(
            static fn (TaxComputationLine $line): ?string => $line->amount?->money()?->toResponseString(), $worked->lines,
        ));
    }

    /** What is handed to one authority, and what is owed to it, is that authority's own tax. */
    #[Test]
    public function a_return_to_a_state_states_the_states_tax_and_one_to_the_country_the_countrys(): void
    {
        $this->profitTax($this->country, '10');
        $this->profitTax($this->state, '4');
        $elsewhere = $this->place('ZZ-S', 'state', 'Southshire', 'الجنوب', (int) $this->country->id);
        app(LegalEntityContext::class)->resolve($this->owner);

        $due = fn (?Jurisdiction $place): Metric => app(BooksFilingFigures::class)
            ->of(['corporate_tax.'.Tax::DUE], $this->company, self::FROM, self::TO, $place)['figures']['corporate_tax.'.Tax::DUE];

        self::assertSame(['1200.000', '480.000', '1200.000'], [$due($this->country)->decimal(), $due($this->state)->decimal(), $due(null)->decimal()]);
        self::assertNull($due($elsewhere)->money());
        self::assertStringContainsString('Southshire', (string) $due($elsewhere)->detail);

        $rows = collect($this->actingAs($this->owner)
            ->getJson('/api/v1/legal/entities/'.$this->entity->id.'/tax-settlements?company_id='.$this->company->id.'&from='.self::FROM.'&to='.self::TO)
            ->assertOk()->json('data.balances'))->where('tax', TaxType::CORPORATE_INCOME)->keyBy(static fn (array $row): string => $row['place']['name']);

        self::assertSame(['1200.000', '480.000'], [$rows['Fixtureland']['due']['value'], $rows['Northshire']['due']['value']]);
    }

    #[Test]
    public function the_report_prints_both_with_the_place_beside_each(): void
    {
        $this->profitTax($this->country, '10');
        $this->profitTax($this->state, '4');

        $rows = collect($this->actingAs($this->owner)->getJson('/api/v1/reports/corporate_tax?range=custom&start='.self::FROM.'&end='.self::TO.'&per_page=100&companies='.$this->company->id)
            ->assertOk()->json('data.rows'))->where('line', 'Tax on profit after credits');

        self::assertSame(['Fixtureland' => '1200.000', 'Northshire' => '480.000'], $rows->pluck('amount', 'place')->all());
    }

    #[Test]
    public function a_country_that_taxes_no_profit_leaves_the_states_tax_standing(): void
    {
        $this->profitTax($this->state, '4');

        self::assertSame('480.000', $this->amount($this->worked(), Tax::DUE));
    }

    #[Test]
    public function an_entity_in_two_states_is_charged_on_the_whole_profit_by_neither(): void
    {
        $south = $this->place('ZZ-S', 'state', 'Southshire', 'الجنوب', (int) $this->country->id);
        $this->profitTax($this->country, '10');
        $this->profitTax($this->state, '4');
        $this->profitTax($south, '6');
        $this->officeIn($south);

        $worked = $this->worked();

        self::assertSame('1200.000', $this->amount($worked, Tax::DUE), 'The country taxes all of it whatever is divided below.');

        foreach (['ZZ-N' => 'Southshire', 'ZZ-S' => 'Northshire'] as $code => $other) {
            $profit = $worked->line($code.':'.Tax::ACCOUNTING_PROFIT)->amount;

            self::assertSame(Unavailable::RULES_DO_NOT_SETTLE_IT, $profit->reason, $code);
            self::assertStringContainsString($other, (string) $profit->detail);
            self::assertNull($this->amount($worked, $code.':'.Tax::DUE), $code);
        }
    }

    #[Test]
    public function what_a_branch_abroad_earned_is_not_known_from_one_set_of_books(): void
    {
        $abroad = $this->place('YY', 'country', 'Elsewhere', 'بلد آخر', country: 'YY');
        $this->profitTax($this->country, '10');
        $this->profitTax($abroad, '20');
        $this->officeIn($abroad);

        $worked = $this->worked();
        $there = $worked->line('YY:'.Tax::ACCOUNTING_PROFIT)->amount;

        self::assertSame('1200.000', $this->amount($worked, Tax::DUE));
        self::assertSame(Unavailable::NOBODY_RECORDED_IT, $there->reason);
        self::assertStringContainsString('Elsewhere', (string) $there->detail);
        self::assertStringContainsString('بلد آخر', (string) $there->detailAr);
        self::assertNull($this->amount($worked, 'YY:'.Tax::DUE));
    }

    #[Test]
    public function a_credit_takes_from_the_tax_of_the_place_it_was_claimed_in_and_from_no_other(): void
    {
        $this->profitTax($this->country, '10');
        $this->profitTax($this->state, '4');
        $this->carried(self::CREDITS, '100', [
            'jurisdiction_id' => (int) $this->state->id, 'tax_type' => TaxType::CORPORATE_INCOME,
            'period_from' => self::FROM, 'period_to' => self::TO, 'currency_code' => 'KWD', 'eligibility' => 'eligible',
        ]);

        $worked = $this->worked();

        self::assertSame(['1200.000', '0.000'], [$this->amount($worked, Tax::DUE), $this->amount($worked, Tax::CREDITS)]);
        self::assertSame(['380.000', '100.000'], [$this->amount($worked, 'ZZ-N:'.Tax::DUE), $this->amount($worked, 'ZZ-N:'.Tax::CREDITS)]);
        self::assertCount(1, array_filter($worked->lines, static fn (TaxComputationLine $line): bool => str_contains($line->key, 'credit:')));
    }

    #[Test]
    public function a_relief_that_covers_the_business_leaves_no_tax_and_is_named(): void
    {
        $this->profitTax($this->state, '4', publish: false);
        $relief = $this->approvedRule($this->state, RuleOutcome::EXEMPTION, [
            'scope' => 'Small businesses', 'full' => true, 'treatment' => TaxRelief::EXEMPT, 'tax' => TaxType::CORPORATE_INCOME,
        ], key: 'profit.small', packCode: 'FIX.ZZ-N', topic: 'corporate_tax',
            expression: ['compare' => ['input' => 'staff', 'op' => '<', 'value' => 5]],
            inputs: ['staff' => ['type' => RuleInputs::INTEGER, 'source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::EMPLOYEE_COUNT]]);

        // It might owe nothing, and nobody can say so yet. That is not a tax of 480.
        $open = $this->worked()->line(Tax::CHARGE)->amount;
        self::assertSame(Unavailable::RULES_DO_NOT_SETTLE_IT, $open->reason);
        self::assertStringContainsString($this->ruleNamed('profit.small'), (string) $open->detail);

        $this->headcount(3);
        $charge = $this->worked()->line(Tax::CHARGE);

        self::assertSame(['0.000', null, (int) $relief->id], [$charge->amount->decimal(), $charge->rate, $charge->ruleVersionId]);
        self::assertStringContainsString('leaves no tax', (string) $charge->how);
        self::assertSame('0.000', $this->amount($this->worked(), Tax::DUE));

        // Covered no longer, and the tax is back.
        $this->headcount(9);
        self::assertSame('480.000', $this->amount($this->worked(), Tax::DUE));
    }

    /**
     * By the law of its last day alone the first of these would owe nothing, and the second all of it.
     *
     * @param  list<array{0: string, 1: string|null}>  $reliefs  from when and until when each is in force
     */
    #[Test]
    #[DataProvider('reliefsThatChange')]
    public function a_relief_that_began_ended_or_changed_inside_the_period_leaves_the_tax_open(array $reliefs, string $changedOn): void
    {
        $this->profitTax($this->state, '4', publish: false);

        foreach ($reliefs as $nth => [$from, $to]) {
            $this->reliefFor(['profit.small', 'profit.next'][$nth], $from, $nth === 0 ? [] : ['full' => false, 'treatment' => TaxRelief::REDUCED, 'rate' => '1', 'unit' => 'percent'], until: $to, isLast: $nth === array_key_last($reliefs));
        }

        $this->assertOpenSince($changedOn);
    }

    /** @return iterable<string, array{0: list<array{0: string, 1: string|null}>, 1: string}> */
    public static function reliefsThatChange(): iterable
    {
        yield 'it began two weeks before the end' => [[['2026-11-15', null]], '15 November 2026'];
        yield 'it ended a month before the end' => [[['2026-01-01', '2026-10-31']], '1 November 2026'];
        yield 'another took its place' => [[['2026-01-01', '2026-06-30'], ['2026-07-01', null]], '1 July 2026'];
    }

    #[Test]
    public function a_relief_for_others_that_changed_inside_the_period_leaves_the_tax_as_it_was(): void
    {
        $this->profitTax($this->state, '4', publish: false);
        $this->reliefFor('profit.small', '2026-11-15', staffBelow: 5);

        // It may reach the business from that day on, and what would settle that is what is asked for.
        self::assertStringContainsString($this->ruleNamed('profit.small'), (string) $this->worked()->line(Tax::CHARGE)->amount->detail);

        $this->headcount(9);
        self::assertSame('480.000', $this->amount($this->worked(), Tax::DUE));
        $this->headcount(3);
        $this->assertOpenSince('15 November 2026');
    }

    #[Test]
    public function a_share_of_a_cost_that_changed_inside_the_period_is_taken_of_none_of_it(): void
    {
        $this->profitTax($this->state, '4', publish: false);
        $this->adjustmentRule($this->state, 'gifts', '100', RateBasis::ADDED_BACK, publish: false, until: '2026-10-31');
        $this->adjustmentRule($this->state, 'fines', '100', RateBasis::ADDED_BACK, from: '2026-11-15');

        // Nobody recorded a gift or a fine, and nobody is asked for one that no share could be taken of.
        $worked = $this->worked();
        self::assertStringContainsString('1 November 2026', (string) $worked->line('rule:profit.gifts')?->amount?->detail);
        self::assertStringContainsString('15 نوفمبر 2026', (string) $worked->line('rule:profit.fines')?->amount?->detailAr);

        $this->adjust(LegalTaxAdjustment::ADDED_BACK, 'Fines', 'profit.fines', '500.000');
        $fines = array_find($this->worked()->lines, static fn (TaxComputationLine $line): bool => $line->label === 'Fines')?->amount;
        self::assertSame(Unavailable::RULES_DO_NOT_SETTLE_IT, $fines?->reason);
        self::assertStringContainsString('15 November 2026', (string) $fines->detail);
        self::assertNull($this->amount($this->worked(), Tax::DUE));
    }

    /** @param  array<string, mixed>  $more */
    private function reliefFor(string $key, string $from, array $more = [], ?int $staffBelow = null, ?string $until = null, bool $isLast = true): LegalRuleVersion
    {
        return $this->approvedRule($this->state, RuleOutcome::EXEMPTION, [
            'scope' => 'Small businesses', 'full' => true, 'treatment' => TaxRelief::EXEMPT, 'tax' => TaxType::CORPORATE_INCOME, ...$more,
        ], key: $key, packCode: 'FIX.ZZ-N', topic: 'corporate_tax', effectiveFrom: $from, publish: $isLast, effectiveTo: $until,
            expression: $staffBelow === null ? ['always' => true] : ['compare' => ['input' => 'staff', 'op' => '<', 'value' => $staffBelow]],
            inputs: $staffBelow === null ? [] : ['staff' => ['type' => RuleInputs::INTEGER, 'source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::EMPLOYEE_COUNT]]);
    }

    private function assertOpenSince(string $day): void
    {
        $charge = $this->worked()->line(Tax::CHARGE)->amount;

        self::assertSame(Unavailable::RULES_DO_NOT_SETTLE_IT, $charge->reason);
        self::assertStringContainsString('relief from this tax changed on '.$day, (string) $charge->detail);
        self::assertNull($this->amount($this->worked(), Tax::DUE));
    }

    /**
     * Four in every hundred of 12,000 is 480, and a credit of 100 comes off it. So the relief would
     * save the business 380 and not 480: the credit would have nothing left to come off.
     */
    #[Test]
    public function what_a_relief_from_the_tax_on_profit_is_worth_is_read_off_the_tax_itself(): void
    {
        $this->profitTax($this->state, '4', publish: false);
        $relief = $this->approvedRule($this->state, RuleOutcome::EXEMPTION, [
            'scope' => 'Small businesses', 'full' => true, 'treatment' => TaxRelief::EXEMPT, 'tax' => TaxType::CORPORATE_INCOME,
        ], key: 'profit.small', packCode: 'FIX.ZZ-N', topic: 'corporate_tax',
            expression: ['any' => [
                ['compare' => ['input' => 'staff', 'op' => '<', 'value' => 5]],
                ['compare' => ['input' => 'staff', 'op' => '=', 'value' => 77]],
            ]],
            inputs: ['staff' => ['type' => RuleInputs::INTEGER, 'source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::EMPLOYEE_COUNT]]);
        $this->carried(self::CREDITS, '100', [
            'jurisdiction_id' => (int) $this->state->id, 'tax_type' => TaxType::CORPORATE_INCOME,
            'period_from' => self::FROM, 'period_to' => self::TO, 'currency_code' => 'KWD', 'eligibility' => 'eligible',
        ]);

        $open = $this->alternative($this->owner);
        self::assertSame([LawfulPlanning::NOT_ESTABLISHED, null, '380.000', 'estimated', LawfulPlanning::NOT_RECORDED], [
            $open['standing'], $open['takes_off'], $open['would_take_off']['value'], $open['would_take_off']['state'], $open['conditions'][0]['record'],
        ]);
        self::assertSame(['Northshire', (int) $relief->id, null], [$open['place']['name'], $open['rule']['rule_version_id'], $open['covers']]);

        // Either branch is enough, so the one that does not hold is not what the reader is told about.
        $this->headcount(3);
        $shown = $this->alternative($this->owner);
        self::assertSame([LawfulPlanning::RECORD_MEETS_IT, '380.000', null, LawfulPlanning::MEETS], [
            $shown['standing'], $shown['takes_off']['value'], $shown['would_take_off'], $shown['conditions'][0]['record'],
        ]);

        $this->headcount(9);
        $not = $this->alternative($this->owner);
        self::assertSame([LawfulPlanning::RECORD_DOES_NOT_MEET_IT, null, null, LawfulPlanning::DOES_NOT_MEET], [
            $not['standing'], $not['takes_off'], $not['would_take_off'], $not['conditions'][0]['record'],
        ]);

        // The profit can be read back out of the figure, so it costs what the profit costs.
        $this->headcount(3);
        $clerk = $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE], [(int) $this->company->id]);
        self::assertSame(Unavailable::NOT_PERMITTED, $this->alternative($clerk)['takes_off']['reason']);
    }

    #[Test]
    public function a_tax_of_another_currency_is_worked_out_in_it_at_the_end_of_the_period(): void
    {
        $this->rate('12.000000', '2026-11-25');
        $this->profitTax($this->state, '4', ['tax_currency' => 'AED', 'conversion_basis' => RateTerms::AT_PERIOD_END]);

        $charge = $this->worked()->line(Tax::CHARGE);

        // 12,000 KWD at 12 is 144,000 AED, and four in every hundred of it 5,760.
        self::assertSame(['144000.00', '5760.00'], [$charge->base->decimal(), $charge->amount->decimal()]);
        self::assertSame('AED', $charge->amount->money()->currency);
        self::assertSame('2026-11-25', $charge->working->steps['amounts'][0]['rates'][0]['published_on']);
        self::assertSame(['5760.00', 'AED'], [$this->amount($this->worked(), Tax::DUE), $this->worked()->line(Tax::DUE)->amount->money()->currency]);
    }

    #[Test]
    public function a_law_that_converts_each_entry_on_its_day_is_not_answered_by_one_rate_for_the_year(): void
    {
        $this->rate('12.000000', '2026-11-25');
        $this->profitTax($this->state, '4', ['tax_currency' => 'AED', 'conversion_basis' => RateTerms::ON_THE_DAY]);

        $charge = $this->worked()->line(Tax::CHARGE)->amount;

        self::assertSame(Unavailable::RULES_DO_NOT_SETTLE_IT, $charge->reason);
        self::assertStringContainsString('AED', (string) $charge->detail);
    }

    #[Test]
    public function a_rate_on_turnover_is_not_charged_on_the_profit(): void
    {
        $this->profitTax($this->state, '1', ['taxable_base' => RateTerms::TURNOVER]);

        $charge = $this->worked()->line(Tax::CHARGE)->amount;

        self::assertSame(Unavailable::BASE_NOT_MIRRORED, $charge->reason);
        self::assertStringContainsString('turnover', (string) $charge->detail);
        self::assertStringContainsString('الإيرادات', (string) $charge->detailAr);
    }

    #[Test]
    public function every_figure_comes_out_the_same_when_what_was_kept_is_done_again(): void
    {
        $this->profitTax($this->country, '10', publish: false);
        $this->adjustmentRule($this->country, 'fines', '100', RateBasis::ADDED_BACK, publish: false);
        $this->adjustmentRule($this->country, 'dividends', '80', RateBasis::LEFT_OUT);
        $this->profitTax($this->state, '7.25');
        $this->adjust('added_back', 'Traffic fines', 'profit.fines', '500.555');
        $this->adjust('left_out', 'Dividend received', 'profit.dividends', '1000.001');

        $worked = $this->worked();
        $kept = json_decode(json_encode($worked->kept(), JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);

        // The rules and the books are gone. What was kept is enough.
        LegalRuleVersion::query()->toBase()->delete();
        $again = TaxComputation::again($kept);

        self::assertSame(
            [Tax::BEFORE_LOSSES, Tax::TAXABLE_PROFIT, Tax::CHARGE, Tax::DUE],
            array_values(array_intersect(array_keys($again), [Tax::BEFORE_LOSSES, Tax::TAXABLE_PROFIT, Tax::CHARGE, Tax::DUE])),
        );
        self::assertCount(2, array_filter(array_keys($again), static fn (string $key): bool => str_starts_with($key, 'adjustment:')));
        self::assertArrayHasKey('ZZ-N:'.Tax::DUE, $again);

        foreach ($again as $key => $line) {
            self::assertTrue($line['agrees'], $key.': '.json_encode($line));
            self::assertSame($worked->line($key)->amount->money()->toResponseString(), $line['again'], $key);
        }

        // A figure somebody altered afterwards no longer agrees, and neither does a total above it.
        $kept['lines'] = array_map(static function (array $line): array {
            $line['amount']['value'] = $line['key'] === Tax::CHARGE ? '1.000' : ($line['amount']['value'] ?? null);

            return $line;
        }, $kept['lines']);
        self::assertFalse(TaxComputation::again($kept)[Tax::CHARGE]['agrees']);
    }

    /** The tax page and the report of the same name are two readers of one working. */
    #[Test]
    public function the_tax_page_gives_the_tax_on_profit_the_report_gives_for_each_place(): void
    {
        $this->profitTax($this->country, '10', publish: false);
        $this->adjustmentRule($this->country, 'fines', '100', RateBasis::ADDED_BACK);
        $this->adjust('added_back', 'Traffic fines', 'profit.fines', '500');
        self::assertSame(['12500.000', '1250.000', ['Fixtureland']], $this->onTheTaxPage());

        $this->profitTax($this->state, '4');
        self::assertSame(['12500.000', '1250.000', ['Fixtureland', 'Northshire']], $this->onTheTaxPage());

        $places = $this->taxPage($this->owner)['places'];
        self::assertSame(['1250.000', '480.000'], [$places[0]['after_credits']['value'], $places[1]['after_credits']['value']]);
        self::assertFigureNowhere('1730', $this->taxPage($this->owner));

        $this->carried(self::CREDITS, '200', [
            'jurisdiction_id' => (int) $this->country->id, 'tax_type' => TaxType::CORPORATE_INCOME,
            'period_from' => self::FROM, 'period_to' => self::TO, 'currency_code' => 'KWD', 'eligibility' => 'eligible',
        ]);
        $row = $this->taxPage($this->owner);
        self::assertSame(['1250.000', '1050.000', '1050.000'], [
            $row['estimated']['value'], $row['credits']['liability_after_credits']['value'], $row['places'][0]['after_credits']['value'],
        ]);
    }

    /** The profit can be read back out of the tax on it, so it costs what the report costs. */
    #[Test]
    public function the_tax_on_profit_is_shown_on_the_tax_page_only_to_whoever_may_open_the_report(): void
    {
        $this->profitTax($this->country, '10');
        $grants = [Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE];
        $row = $this->taxPage($this->userWith($grants, [(int) $this->company->id]));

        self::assertSame([Unavailable::NOT_PERMITTED, Unavailable::NOT_PERMITTED], [$row['base']['reason'], $row['estimated']['reason']]);
        self::assertFigureNowhere('1200', $row);
        self::assertArrayNotHasKey('places', $row);
    }

    /** Two sets of books have two profits. Neither is this entity's, and their sum is not either. */
    #[Test]
    public function an_entity_with_two_sets_of_books_is_sent_to_the_report_of_each(): void
    {
        $this->profitTax($this->country, '10');
        $second = Company::query()->whereKeyNot($this->company->id)->firstOrFail();
        $this->link($this->entity, $second);

        $row = $this->taxPage($this->owner);

        self::assertSame([null, Unavailable::RULES_DO_NOT_SETTLE_IT], [$row['estimated']['value'] ?? null, $row['estimated']['reason']]);
        self::assertStringContainsString('several sets of books', $row['estimated']['detail']);
    }

    /** @return array{0: ?string, 1: ?string, 2: list<string>} */
    private function onTheTaxPage(): array
    {
        $row = $this->taxPage($this->owner);
        $worked = $this->worked();

        self::assertSame([$this->amount($worked, Tax::TAXABLE_PROFIT), $this->amount($worked, Tax::CHARGE)], [$row['base']['value'], $row['estimated']['value']]);

        return [$row['base']['value'], $row['estimated']['value'], array_column(array_column($row['places'], 'jurisdiction'), 'name')];
    }

    /** @return array<string, mixed> */
    private function taxPage(User $reader): array
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($reader, 'sanctum')
            ->getJson('/api/v1/legal/entities/'.$this->entity->id.'/other-taxes?from='.self::FROM.'&to='.self::TO)
            ->assertOk()->json('data.taxes.'.TaxType::CORPORATE_INCOME);
    }

    /** @return array<string, mixed> the one relief from the tax on profit there is */
    private function alternative(User $reader): array
    {
        $this->app['auth']->forgetGuards();

        return collect($this->actingAs($reader, 'sanctum')
            ->getJson('/api/v1/legal/entities/'.$this->entity->id.'/tax-alternatives?company_id='.$this->company->id.'&from='.self::FROM.'&to='.self::TO)
            ->assertOk()->json('data.alternatives'))->where('kind', 'profit')->sole();
    }

    private function worked(): TaxComputation
    {
        $this->contextFor($this->owner);
        app(LegalEntityContext::class)->resolve($this->owner);

        return app(RuleWorkings::class)->of(Tax::KIND, $this->company, self::FROM, self::TO);
    }

    private function amount(TaxComputation $worked, string $key): ?string
    {
        return $worked->line($key)?->amount?->money()?->toResponseString();
    }

    private function place(string $code, string $level, string $name, string $nameAr, ?int $under = null, string $country = 'ZZ'): Jurisdiction
    {
        return Jurisdiction::query()->create([
            'code' => $code, 'level' => $level, 'country_code' => $country, 'parent_id' => $under,
            'name' => $name, 'name_ar' => $nameAr, 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    /** @param  array<string, mixed>  $terms */
    private function profitTax(Jurisdiction $place, string $rate, array $terms = [], bool $publish = true): LegalRuleVersion
    {
        return $this->approvedRule($place, RuleOutcome::RATE, [
            'rate' => $rate, 'unit' => 'percent', 'tax' => TaxType::CORPORATE_INCOME, ...$terms,
        ], key: 'profit.standard', packCode: 'FIX.'.$place->code, topic: 'corporate_tax', publish: $publish);
    }

    private function adjustmentRule(Jurisdiction $place, string $about, string $share, string $basis, bool $publish = true, string $from = self::FROM, ?string $until = null): void
    {
        $this->approvedRule($place, RuleOutcome::RATE, [
            'rate' => $share, 'unit' => 'percent', 'tax' => TaxType::CORPORATE_INCOME, 'basis' => $basis,
        ], key: 'profit.'.$about, packCode: 'FIX.'.$place->code, topic: 'corporate_tax', publish: $publish, effectiveFrom: $from, effectiveTo: $until);
    }

    private function adjust(string $direction, string $name, string $rule, string $amount): void
    {
        $this->actingAs($this->owner)->postJson('/api/v1/legal/entities/'.$this->entity->id.'/tax-adjustments', [
            'company_id' => $this->company->id, 'period_from' => self::FROM, 'period_to' => self::TO,
            'direction' => $direction, 'name' => $name, 'rule_key' => $rule, 'amount' => $amount,
            'basis' => 'From the fixture ledger, written for this test.',
        ])->assertCreated();
    }

    private function officeIn(Jurisdiction $place): void
    {
        LegalEntityEstablishment::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $place->id, 'name' => 'Synthetic office',
            'kind' => 'branch', 'country_code' => $place->country_code, 'opened_on' => self::FROM,
        ]);
    }

    private function headcount(int $count): void
    {
        LegalEntityFact::query()->withoutLegalEntityScope()->updateOrCreate(
            ['legal_entity_id' => $this->entity->id, 'fact_key' => LegalFactKey::EMPLOYEE_COUNT],
            ['value' => ['count' => $count], 'provenance' => LegalFactKey::ASSERTED, 'effective_from' => self::FROM, 'recorded_at' => now()],
        );
    }

    private function rate(string $rate, string $on): void
    {
        Currency::query()->firstOrCreate(['code' => 'AED'], ['name' => 'AED', 'symbol' => 'AED', 'decimal_places' => 2, 'is_active' => true]);
        CurrencyRate::query()->create([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => 991, 'currency_code' => 'AED',
            'base_currency_code' => 'KWD', 'rate_date' => $on, 'rate' => $rate, 'inverse_rate' => '0.083333', 'source' => 'odoo', 'synced_at' => now(),
        ]);
    }
}
