<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Derived\OwnershipFigure;
use App\Domain\Legal\Monitoring\ImpactFigure;
use App\Domain\Legal\Rules\RuleChange;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Rules\SupposedLaw;
use App\Domain\Legal\Tax\DoubleTaxRelief;
use App\Domain\Legal\Tax\PlaceFigures;
use App\Domain\Legal\Tax\PlaceMeasure;
use App\Domain\Legal\Tax\ProfitDivision;
use App\Domain\Legal\Tax\RateBasis;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Company;
use App\Models\CrossBorderFact;
use App\Models\CurrencyRate;
use App\Models\Invoice;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalRuleVersion;
use App\Models\Partner;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\AsksAScenario;
use Tests\Support\KeepsBooks;
use Tests\TestCase;

/**
 * What a change of law costs, for every tax whose rate moves, from the code that works that tax out.
 *
 * Every place, rate and amount is invented. At home: sales of 1,000 with 50 of tax recorded, a supplier's
 * document of 300 with 15 recovered. In Otherland, where the entity is registered: sales of 200, which are
 * 2,400 of that country's money.
 */
final class CostOfAChangeTest extends TestCase
{
    use AsksAScenario, KeepsBooks, RefreshDatabase;

    private const FROM = '2026-01-01';

    private const TO = '2026-12-31';

    private User $owner;

    private Company $company;

    private Jurisdiction $home;

    private Jurisdiction $other;

    private LegalEntity $entity;

    private int $party = 70_000;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2027-01-10 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->owner = $this->userWith([], [], true);
        $this->home = $this->place('ZZ', 'Fixtureland');
        $this->other = $this->place('YY', 'Otherland');
        $this->other->forceFill(['currency_code' => 'AED'])->save();
        $this->entity = $this->entityIn('Invented Entity', $this->home, (int) $this->company->id, 'KWD');
        // Formed on the first day looked at, so no earlier loss can be set against its profit.
        $this->entity->update(['formation_date' => self::FROM]);

        foreach (['2026-02-10', '2026-03-30'] as $day) {
            CurrencyRate::query()->create([
                'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => ++$this->party, 'company_id' => null,
                'currency_code' => 'AED', 'base_currency_code' => 'KWD', 'rate' => '12.000000', 'inverse_rate' => '0.083333333333',
                'rate_date' => $day, 'source' => 'odoo', 'synced_at' => now(),
            ]);
        }

        $this->openBook($this->company);
        $this->booksRead($this->company, '2027-01-09 22:00:00');
        $this->tradedWith('ZZ', '2026-02-10', '1000.000', '50.000');
        $this->contextFor($this->owner);
        app(LegalEntityContext::class)->resolve($this->owner);
    }

    #[Test]
    public function a_rate_on_sales_and_the_share_recovered_on_purchases_are_each_worked_out(): void
    {
        $this->tradedWith('ZZ', '2026-02-15', '300.000', '15.000', 'in_invoice');
        $rules = $this->taxed($this->home, 'value_added_tax', [
            'vat.standard' => ['rate' => '5', 'tax' => TaxType::VAT],
            'vat.recovered' => ['rate' => '100', 'tax' => TaxType::VAT, 'basis' => RateBasis::INPUT_TAX],
        ]);

        // Four more in a hundred of 1,000. What suppliers charged is recovered as before.
        $sold = $this->cost([RuleChange::ofRate($rules['vat.standard'], '9')]);
        self::assertSame(['40.000', '50.000', '90.000'], [$this->said($sold['total']), $this->said($sold['taxes'][0]['now']), $this->said($sold['taxes'][0]['then'])]);
        self::assertSame(['1000.000', '40.000', '5', '9'], [$this->said($sold['rules'][0]['base']), $this->said($sold['rules'][0]['difference']), $sold['rules'][0]['rate_now'], $sold['rules'][0]['rate_proposed']]);
        self::assertTrue($sold['taxes'][0]['on_sales']);

        // Half of 15 no longer comes back, which is 7.500 more to pay.
        $recovered = $this->cost([RuleChange::ofRate($rules['vat.recovered'], '50')]);
        self::assertSame(['7.500', '-15.000', '-7.500'], [$this->said($recovered['total']), $this->said($recovered['taxes'][0]['now']), $this->said($recovered['taxes'][0]['then'])]);
        self::assertFalse($recovered['taxes'][0]['on_sales']);

        $both = $this->cost([RuleChange::ofRate($rules['vat.standard'], '9'), RuleChange::ofRate($rules['vat.recovered'], '50')]);
        self::assertSame('47.500', $this->said($both['total']));
        self::assertSame(['40.000', '7.500'], array_map(fn (array $row): ?string => $this->said($row['difference']), $both['rules']));
    }

    #[Test]
    public function tax_kept_back_from_suppliers_moves_with_its_rate(): void
    {
        $rules = $this->taxed($this->home, 'withholding_tax', ['withholding.services' => ['rate' => '10', 'tax' => TaxType::WITHHOLDING]]);
        // Odoo keeps the signed amount of a supplier's document below nought.
        $bill = $this->tradedWith('YY', '2026-02-14', '40.000', '0.000', 'in_invoice');
        DB::table('invoices')->where('id', $bill->id)->update(['amount_untaxed_signed' => '-40.000']);

        $cost = $this->cost([RuleChange::ofRate($rules['withholding.services'], '15')]);

        self::assertSame(['2.000', '4.000', '6.000'], [$this->said($cost['total']), $this->said($cost['taxes'][0]['now']), $this->said($cost['taxes'][0]['then'])]);
        self::assertStringContainsString('supplier documents', (string) $cost['total']->basis);
    }

    #[Test]
    public function a_sales_tax_of_one_part_of_a_country_moves_on_the_sales_into_it_alone(): void
    {
        $rules = [];

        foreach (['N' => ['North State', '6'], 'S' => ['South State', '4']] as $code => [$name, $rate]) {
            $state = $this->place('ZZ'.$code, $name);
            $state->forceFill(['level' => 'state', 'country_code' => 'ZZ', 'parent_id' => $this->home->id])->save();
            $rules += $this->taxed($state, 'sales_tax', ['sales_tax.'.strtolower($code) => ['rate' => $rate, 'tax' => TaxType::SALES]]);
        }

        DB::table('partners')->update(['state_name' => 'North State']);
        $south = $this->tradedWith('ZZ', '2026-02-11', '500.000', '0.000');
        DB::table('partners')->where('id', $south->partner_id)->update(['state_name' => 'South State']);

        $cost = $this->cost([RuleChange::ofRate($rules['sales_tax.n'], '8')]);

        self::assertSame(['20.000', '60.000', '80.000'], [$this->said($cost['total']), $this->said($cost['taxes'][0]['now']), $this->said($cost['taxes'][0]['then'])]);
        self::assertSame('North State', $cost['taxes'][0]['place']['name']);
        self::assertSame('1000.000', $this->said($cost['rules'][0]['base']));
    }

    #[Test]
    public function a_tax_on_profit_moves_band_by_band_and_an_adjustment_by_itself(): void
    {
        $rules = $this->taxed($this->home, 'corporate_tax', [
            'profit.lower' => ['rate' => '10', 'tax' => TaxType::CORPORATE_INCOME, 'basis' => 'taxable_profit:0-500:KWD'],
            'profit.upper' => ['rate' => '20', 'tax' => TaxType::CORPORATE_INCOME, 'basis' => 'taxable_profit:500-:KWD'],
            'profit.meals' => ['rate' => '50', 'tax' => TaxType::CORPORATE_INCOME, 'basis' => RateBasis::ADDED_BACK],
        ]);
        $this->journalEntry($this->company, '2026-04-30', [['5000', '300', '0'], ['1200', '0', '300']]);

        // An adjustment a rule asks for and nobody recorded leaves the profit open, and with it the cost.
        $open = $this->cost([RuleChange::ofRate($rules['profit.upper'], '25')]);
        self::assertSame(Unavailable::NOBODY_RECORDED_IT, $open['total']->reason);
        self::assertStringContainsString('nobody has recorded what it applies to', (string) $open['total']->detail);

        DB::table('legal_tax_adjustments')->insert([
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->company->id, 'jurisdiction_id' => $this->home->id, 'tax_type' => TaxType::CORPORATE_INCOME,
            'period_from' => self::FROM, 'period_to' => self::TO, 'direction' => 'added_back', 'name' => 'Meals', 'rule_key' => 'profit.meals', 'amount' => '100',
            'currency_code' => 'KWD', 'basis' => 'Written for this test.', 'recorded_by' => $this->owner->id, 'recorded_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        // A profit of 700 and half of 100 put back: 250 above the band, taxed at 25 and not at 20.
        $upper = $this->cost([RuleChange::ofRate($rules['profit.upper'], '25')]);
        self::assertSame(['12.500', '100.000', '112.500'], [$this->said($upper['total']), $this->said($upper['taxes'][0]['now']), $this->said($upper['taxes'][0]['then'])]);
        self::assertSame('20%, the profit above 500 KWD', $upper['rules'][0]['said_now']['en']);
        self::assertSame('25%، ما زاد من الربح على 500 KWD', $upper['rules'][0]['said_proposed']['ar']);
        self::assertSame(['from' => self::FROM, 'to' => self::TO], $upper['period']);

        // All of the 100 put back: 50 more of profit, in the upper band.
        $meals = $this->cost([RuleChange::ofRate($rules['profit.meals'], '100')]);
        self::assertSame(['10.000', '100.000', '10.000'], [$this->said($meals['total']), $this->said($meals['rules'][0]['base']), $this->said($meals['rules'][0]['difference'])]);
        self::assertCount(1, $meals['rules'], 'What the band then charges is the same change told twice.');

        // Together 300 at 25. Each by itself, and the two do not come to the whole.
        $both = $this->cost([RuleChange::ofRate($rules['profit.upper'], '25'), RuleChange::ofRate($rules['profit.meals'], '100')]);
        self::assertSame(['25.000', '12.500', '10.000'], [$this->said($both['total']), $this->said($both['rules'][0]['difference']), $this->said($both['rules'][1]['difference'])]);
        self::assertSame([true, true], array_column($both['rules'], 'by_itself'));

        // A band that moves with its neighbour, and one that moves alone and leaves a part charged twice.
        $moved = fn (array $names): array => $this->cost(array_map(
            static fn (string $name): RuleChange => RuleChange::worded($rules[$name], ['outcome' => ['basis' => $name === 'profit.lower' ? 'taxable_profit:0-600:KWD' : 'taxable_profit:600-:KWD']]), $names,
        ));
        self::assertSame('-10.000', $this->said($moved(['profit.lower', 'profit.upper'])['total']));
        self::assertSame(Unavailable::RATE_NOT_SETTLED, $moved(['profit.lower'])['total']->reason);
    }

    /** A country that says how a profit is divided between its states moves their taxes, and none of its own. */
    #[Test]
    public function a_change_of_how_a_profit_is_divided_moves_the_tax_of_each_place(): void
    {
        $this->journalEntry($this->company, '2026-04-30', [['5000', '300', '0'], ['1200', '0', '300']]);
        $division = $this->whole($this->pack($this->home, 'corporate_tax', ['profit.parts' => [RuleOutcome::PROFIT_DIVISION, [
            'tax' => TaxType::CORPORATE_INCOME, 'divided_by' => ProfitDivision::SHARES, 'sales_parts' => 1,
            'divided_when' => ProfitDivision::BEFORE_ADJUSTMENTS, 'for_its_parts' => true,
        ]]])['profit.parts']);
        $rates = [];

        foreach (['N' => ['North State', '10', '250', '40'], 'S' => ['South State', '20', '750', '60']] as $code => [$name, $rate, $sales, $wages]) {
            $state = $this->place('ZZ-'.$code, $name);
            $state->forceFill(['level' => 'state', 'parent_id' => $this->home->id, 'country_code' => 'ZZ'])->save();
            LegalEntityEstablishment::query()->withoutGlobalScopes()->create([
                'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $state->id, 'name' => 'Synthetic office '.$code,
                'kind' => 'branch', 'country_code' => 'ZZ', 'opened_on' => self::FROM,
            ]);
            $rates[$code] = $this->taxed($state, 'corporate_tax', ['profit.'.strtolower($code) => ['rate' => $rate, 'tax' => TaxType::CORPORATE_INCOME]])['profit.'.strtolower($code)];

            foreach ([PlaceMeasure::SALES => [$sales, '1000'], PlaceMeasure::WAGES => [$wages, '100']] as $measure => [$here, $everywhere]) {
                [$row, $problems] = app(PlaceFigures::class)->record($this->entity, [
                    'company_id' => (int) $this->company->id, 'period_from' => self::FROM, 'period_to' => self::TO, 'jurisdiction_id' => (int) $state->id,
                    'measure' => $measure, 'here' => $here, 'everywhere' => $everywhere, 'basis' => 'Written for this test.',
                ], $this->owner);
                self::assertNotNull($row, implode(', ', $problems));
            }
        }

        // A profit of 700. By sales 175 at 10 and 525 at 20; by wages 280 and 420.
        $byWages = RuleChange::worded($division, ['outcome' => ['sales_parts' => null, 'wages_parts' => 1]]);
        $cost = $this->cost([$byWages]);
        self::assertSame(['North State', 'South State'], array_map(static fn (array $tax): string => $tax['place']['name'], $cost['taxes']));
        self::assertSame(['17.500', '28.000', '10.500'], array_map(fn (string $of): ?string => $this->said($cost['taxes'][0][$of]), ['now', 'then', 'difference']));
        self::assertSame(['105.000', '84.000', '-21.000'], array_map(fn (string $of): ?string => $this->said($cost['taxes'][1][$of]), ['now', 'then', 'difference']));
        self::assertSame('-10.500', $this->said($cost['total']));

        // The one rule has a line for each place, on the profit that place then taxes.
        self::assertSame([['North State', '280.000'], ['South State', '420.000']], array_map(
            fn (array $row): array => [$row['place']['name'], $this->said($row['base'])], $cost['rules'],
        ));
        self::assertStringContainsString('divided by sales', (string) $cost['rules'][0]['said_now']['en']);
        self::assertStringContainsString('divided by wages', (string) $cost['rules'][0]['said_proposed']['en']);

        // With the rate of one state beside it, 420 at 30: each change is told by itself there.
        $both = $this->cost([$byWages, RuleChange::ofRate($rates['S'], '30')]);
        self::assertSame(['31.500', '21.000'], [$this->said($both['total']), $this->said($both['taxes'][1]['difference'])]);
        self::assertSame([['profit.parts', '10.500', false], ['profit.parts', '-21.000', true], ['profit.s', '52.500', true]], array_map(
            fn (array $row): array => [$row['rule_key'], $this->said($row['difference']), $row['by_itself']], $both['rules'],
        ));

        // Without the rule nothing says how the profit is divided, and a tax nobody can work out is no saving.
        $gone = $this->cost([new RuleChange($division->rule, $division, null, [], ends: true)]);
        self::assertSame([Unavailable::RULES_DO_NOT_SETTLE_IT, null], [$gone['total']->reason, $gone['total']->money()]);
        self::assertStringContainsString('North State', (string) $gone['total']->detail);
    }

    /** What was earned abroad and stays out of the profit moves the tax. What comes off a finished tax does not. */
    #[Test]
    public function a_changed_exemption_is_worked_out_twice_and_a_credit_is_only_named(): void
    {
        $this->journalEntry($this->company, '2026-04-30', [['5000', '300', '0'], ['1200', '0', '300']]);
        $this->taxed($this->home, 'corporate_tax', ['profit.standard' => ['rate' => '10', 'tax' => TaxType::CORPORATE_INCOME]]);
        $exemption = $this->whole($this->pack($this->home, 'accounting_and_audit', ['profit.relief' => [RuleOutcome::DOUBLE_TAX_RELIEF, [
            'tax' => TaxType::CORPORATE_INCOME, 'relief_method' => DoubleTaxRelief::EXEMPTION, 'left_out_percent' => '100',
        ]]])['profit.relief']);
        LegalEntityEstablishment::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $this->other->id, 'name' => 'Synthetic office abroad',
            'kind' => 'branch', 'country_code' => $this->other->country_code, 'opened_on' => self::FROM,
        ]);
        [$row, $problems] = app(PlaceFigures::class)->record($this->entity, [
            'company_id' => (int) $this->company->id, 'period_from' => self::FROM, 'period_to' => self::TO, 'jurisdiction_id' => (int) $this->other->id,
            'measure' => PlaceMeasure::PROFIT, 'here' => '200', 'everywhere' => null, 'basis' => 'Written for this test.',
        ], $this->owner);
        self::assertNotNull($row, implode(', ', $problems));

        // Of 700, 200 were earned abroad: 500 at ten, and with half of it left out 600 at ten.
        $half = $this->cost([RuleChange::worded($exemption, ['outcome' => ['left_out_percent' => '50']])]);
        self::assertSame(['50.000', '60.000', '10.000'], array_map(fn (string $of): ?string => $this->said($half['taxes'][0][$of]), ['now', 'then', 'difference']));
        self::assertSame(['profit.relief', '10.000'], [$half['rules'][0]['rule_key'], $this->said($half['rules'][0]['difference'])]);
        self::assertSame('20.000', $this->said($this->cost([new RuleChange($exemption->rule, $exemption, null, [], ends: true)])['total']));

        // The tax here stays what it is, whatever of the tax paid there comes off it afterwards.
        $credit = $this->supersedeApprovedRule($exemption, [
            'tax' => TaxType::CORPORATE_INCOME, 'relief_method' => DoubleTaxRelief::CREDIT, 'credit_limit' => DoubleTaxRelief::WITHOUT_LIMIT,
        ], '2.0', '2.0', effectiveFrom: self::FROM);
        $credit = $this->whole($credit);

        foreach ([
            'credit_for_tax_abroad' => ['credit_limit' => DoubleTaxRelief::LIMITED, 'income_counted' => DoubleTaxRelief::AFTER_COSTS, 'limited_for' => DoubleTaxRelief::EACH_COUNTRY],
            'credit_or_exemption' => ['relief_method' => DoubleTaxRelief::EXEMPTION, 'credit_limit' => null, 'left_out_percent' => '100'],
        ] as $why => $outcome) {
            $named = $this->cost([RuleChange::worded($credit, ['outcome' => $outcome])]);
            self::assertSame([null, [$why]], [$named['total']->money(), array_column(array_column($named['without_an_amount'], 'why'), 'code')]);
            self::assertNotSame($named['without_an_amount'][0]['why']['en'], $named['without_an_amount'][0]['why']['ar']);
        }
    }

    #[Test]
    public function a_changed_limit_or_penalty_has_no_amount_and_is_never_a_cost_of_nought(): void
    {
        $rules = array_map($this->whole(...), $this->pack($this->home, 'value_added_tax', [
            'vat.standard' => [RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent', 'tax' => TaxType::VAT]],
            'vat.limit' => [RuleOutcome::REGISTRATION_THRESHOLD, ['amount' => '100000', 'unit' => 'currency:KWD', 'measured_over' => 'calendar_year']],
            'vat.late' => [RuleOutcome::PENALTY, ['rate' => '2', 'unit' => 'percent', 'per' => 'month']],
        ]));
        $limit = RuleChange::worded($rules['vat.limit'], ['outcome' => ['amount' => '50000']], ['recommendation_id' => 7]);
        $late = RuleChange::worded($rules['vat.late'], ['outcome' => ['rate' => '3']]);

        $neither = $this->cost([$limit, $late]);
        self::assertSame([Unavailable::NOTHING_TO_COMPARE, null, []], [$neither['total']->reason, $neither['total']->money(), $neither['taxes']]);
        self::assertStringContainsString('not a cost of nought', (string) $neither['total']->detail);
        self::assertSame(['limit', 'penalty'], array_column(array_column($neither['without_an_amount'], 'why'), 'code'));
        self::assertSame(['vat.limit', 7], [$neither['without_an_amount'][0]['rule_key'], $neither['without_an_amount'][0]['recommendation_id']]);

        // Beside a rate there is a figure, and the change it leaves out stands under it.
        $beside = $this->cost([RuleChange::ofRate($rules['vat.standard'], '6'), $limit]);
        self::assertSame(['10.000', ['limit']], [$this->said($beside['total']), array_column(array_column($beside['without_an_amount'], 'why'), 'code')]);

        foreach ([...$neither['without_an_amount'], ...$beside['without_an_amount']] as $row) {
            self::assertNotSame($row['why']['en'], $row['why']['ar']);
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $row['why']['ar']);
        }
    }

    #[Test]
    public function a_rate_that_ends_leaves_no_figure_and_a_relief_that_ends_leaves_one(): void
    {
        $rules = array_map($this->whole(...), $this->pack($this->home, 'value_added_tax', [
            'vat.standard' => [RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent', 'tax' => TaxType::VAT]],
            'vat.relief' => [RuleOutcome::EXEMPTION, ['scope' => 'Every sale of the invented place', 'full' => true, 'treatment' => 'exempt', 'tax' => TaxType::VAT]],
        ]));
        $ending = static fn (string $key): RuleChange => new RuleChange($rules[$key]->rule, $rules[$key], null, [], ends: true);

        $relief = $this->cost([$ending('vat.relief')]);
        self::assertSame(['50.000', '0.000', '50.000'], [$this->said($relief['total']), $this->said($relief['taxes'][0]['now']), $this->said($relief['taxes'][0]['then'])]);
        self::assertSame(['ends', 'Exempt', null, '50.000'], [$relief['rules'][0]['move']['code'], $relief['rules'][0]['said_now']['en'], $relief['rules'][0]['said_proposed'], $this->said($relief['rules'][0]['difference'])]);

        // Under a relief for every sale the rate reaches none of them, and the figure says so.
        $under = $this->cost([RuleChange::ofRate($rules['vat.standard'], '9')]);
        self::assertSame('0.000', $this->said($under['total']));
        self::assertStringContainsString('Nothing on record in this period falls under what changes', (string) $under['total']->basis);

        $rate = $this->cost([$ending('vat.standard')]);
        self::assertSame(['the_rate_ends', null], [$rate['without_an_amount'][0]['why']['code'], $rate['total']->money()]);
    }

    #[Test]
    public function a_tax_no_rule_stated_before_shows_the_new_figure_and_compares_it_with_nothing(): void
    {
        $draft = $this->approvedRule($this->home, RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent', 'tax' => TaxType::VAT], key: 'vat.standard', packCode: 'ZZ.vat', activate: false);

        $cost = $this->cost([new RuleChange($this->whole($draft)->rule, null, $this->whole($draft))]);

        self::assertSame([Unavailable::NOTHING_TO_COMPARE, '50.000'], [$cost['total']->reason, $this->said($cost['taxes'][0]['then'])]);
        self::assertStringContainsString('No approved rule stated this tax before', (string) $cost['total']->detail);
        self::assertSame([null, '5'], [$cost['rules'][0]['rate_now'], $cost['rules'][0]['rate_proposed']]);
    }

    #[Test]
    public function a_rate_of_the_country_of_a_second_registration_is_worked_out_there_and_added_to_nothing(): void
    {
        $at = $this->taxed($this->home, 'value_added_tax', ['vat.standard' => ['rate' => '5', 'tax' => TaxType::VAT]]);
        $there = $this->taxed($this->other, 'value_added_tax', ['vat.other' => ['rate' => '15', 'tax' => TaxType::VAT, 'tax_currency' => 'AED']]);
        $change = RuleChange::ofRate($there['vat.other'], '20');

        $unregistered = $this->cost([$change]);
        self::assertSame(Unavailable::NO_REGISTRATION_ON_RECORD, $unregistered['total']->reason);
        self::assertStringContainsString('Otherland', (string) $unregistered['total']->detail);

        $sold = $this->tradedWith('YY', '2026-02-12', '200.000', '0.000');
        CrossBorderFact::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $this->entity->id, 'invoice_id' => $sold->id, 'record_kind' => 'supply', 'supply_kind' => 'goods', 'place_of_supply_country' => 'YY',
            'provenance' => 'asserted', 'effective_from' => self::FROM, 'recorded_by' => $this->owner->id, 'recorded_at' => now(),
        ]);
        DB::table('legal_entity_registrations')->insert([
            'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $this->other->id, 'tax_domain' => TaxType::VAT, 'kind' => 'tax', 'number' => 'FIX-YY',
            'effective_from' => self::FROM, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $cost = $this->cost([$change]);
        self::assertSame(['120.00', 'AED', 'Otherland'], [$this->said($cost['total']), $cost['currency'], $cost['taxes'][0]['place']['name']]);

        $both = $this->cost([RuleChange::ofRate($at['vat.standard'], '6'), $change]);
        self::assertSame([Unavailable::UNITS_DO_NOT_CONVERT, null], [$both['total']->reason, $both['total']->money()]);
        self::assertSame(['KWD', 'AED'], array_column($both['taxes'], 'currency'));
        self::assertSame('120.00', $this->said($both['taxes'][1]['difference']));
    }

    #[Test]
    public function the_law_supposed_for_a_figure_is_gone_when_the_figure_is_given(): void
    {
        $rules = $this->taxed($this->home, 'value_added_tax', ['vat.standard' => ['rate' => '5', 'tax' => TaxType::VAT]]);
        $rate = fn (): string => app(RulesInForce::class)->governingOn((int) $this->home->id, '2026-06-01', [RuleOutcome::RATE])['governing'][0][1]->outcome['rate'];
        $nine = RuleChange::ofRate($rules['vat.standard'], '9')->supposed();
        $instead = [(int) $rules['vat.standard']->legal_rule_id => $nine];

        self::assertSame('9', SupposedLaw::during('2026-06-01', $instead, $rate));
        self::assertSame('5', $rate());

        try {
            SupposedLaw::during('2026-06-01', $instead, static fn () => throw new RuntimeException('Broken on the way.'));
            self::fail('What goes wrong inside is not swallowed.');
        } catch (RuntimeException) {
            self::assertSame('5', $rate());
        }

        $this->cost([RuleChange::ofRate($rules['vat.standard'], '9')]);
        self::assertSame('5', $rate());
        self::assertSame('5', LegalRuleVersion::query()->findOrFail($rules['vat.standard']->id)->outcome['rate']);
    }

    #[Test]
    public function a_version_of_a_pack_says_what_each_tax_would_come_to_and_what_has_no_amount(): void
    {
        $rules = $this->taxed($this->home, 'value_added_tax', ['vat.standard' => ['rate' => '5', 'tax' => TaxType::VAT]]);
        $draft = $this->supersedeApprovedRule($rules['vat.standard'], ['rate' => '7', 'unit' => 'percent', 'tax' => TaxType::VAT], publish: false);
        $url = "/api/v1/legal/packs/{$draft->packVersion->country_pack_id}/versions/{$draft->country_pack_version_id}/impact?companies=all&entities={$this->entity->id}";

        $figure = $this->actingAs($this->owner)->getJson($url)->assertOk()->json('data.moved.0.figure');

        self::assertSame(['20.000', 'estimated'], [$figure['total']['value'], $figure['total']['state']]);
        self::assertSame([(int) $rules['vat.standard']->id, (int) $draft->id], [$figure['rules'][0]['rule_version_id'], $figure['rules'][0]['proposed_version_id']]);

        // Somebody who may see one half of the tax figures is told so, and is given none of them.
        $half = $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE], [(int) $this->company->id]);
        $kept = $this->actingAs($half)->getJson(str_replace('companies=all&', '', $url))->assertOk();
        self::assertSame([Unavailable::NOT_PERMITTED, []], [$kept->json('data.moved.0.figure.total.reason'), $kept->json('data.moved.0.figure.rules')]);
        self::assertStringNotContainsString('20.000', (string) $kept->getContent());
    }

    /** A draft says whatever its writer has it say, so a tax that moves with an answer would tell the answer. */
    #[Test]
    public function a_wording_that_asks_what_its_reader_may_not_see_tells_no_amount(): void
    {
        $rules = $this->taxed($this->home, 'value_added_tax', ['vat.standard' => ['rate' => '5', 'tax' => TaxType::VAT]]);
        $asking = RuleChange::worded($rules['vat.standard'], [
            'outcome' => ['rate' => '9'],
            'expression' => ['compare' => ['input' => 'held', 'op' => '>=', 'value' => '10']],
            'inputs' => ['held' => ['type' => RuleInputs::DECIMAL, 'source' => RuleInputs::FROM_DERIVED, 'derived_key' => OwnershipFigure::HELD_ABROAD, 'unit' => OwnershipFigure::UNIT]],
        ]);
        $reader = $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE,
        ], [(int) $this->company->id]);

        $cost = $this->cost([$asking], $reader);
        self::assertSame([Unavailable::NOTHING_TO_COMPARE, null], [$cost['total']->reason, $cost['total']->money()]);
        self::assertSame(['withheld'], array_column(array_column($cost['without_an_amount'], 'why'), 'code'));

        // The same reader is told what the rate alone would come to.
        self::assertSame('40.000', $this->said($this->cost([RuleChange::ofRate($rules['vat.standard'], '9')], $reader)['total']));
    }

    /** The tax on a profit, and what it is charged on, tell the profit. */
    #[Test]
    public function the_tax_on_a_profit_is_told_to_nobody_who_may_not_see_the_profit(): void
    {
        $rules = $this->taxed($this->home, 'corporate_tax', [
            'profit.lower' => ['rate' => '10', 'tax' => TaxType::CORPORATE_INCOME, 'basis' => 'taxable_profit:0-500:KWD'],
            'profit.upper' => ['rate' => '20', 'tax' => TaxType::CORPORATE_INCOME, 'basis' => 'taxable_profit:500-:KWD'],
        ]) + $this->taxed($this->home, 'value_added_tax', ['vat.standard' => ['rate' => '5', 'tax' => TaxType::VAT]]);
        $this->journalEntry($this->company, '2026-04-30', [['5000', '300', '0'], ['1200', '0', '300']]);
        $onProfit = RuleChange::ofRate($rules['profit.upper'], '25');
        $onTax = [Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE];
        $aProfit = [Permissions::FINANCE_VIEW_PROFIT, Permissions::FINANCE_VIEW_EXPENSES, Permissions::FINANCE_VIEW_PAYROLL_EXPENSES];

        // A profit of 700: 200 of it above the band, taxed at 25 and not at 20.
        $told = $this->cost([$onProfit], $this->userWith([...$onTax, ...$aProfit], [(int) $this->company->id]));
        self::assertSame(['10.000', '90.000', '200.000'], [$this->said($told['total']), $this->said($told['taxes'][0]['now']), $this->said($told['rules'][0]['base'])]);

        foreach ($aProfit as $lacking) {
            $reader = $this->userWith([...$onTax, ...array_diff($aProfit, [$lacking])], [(int) $this->company->id]);
            $kept = $this->cost([$onProfit], $reader);

            self::assertSame([null, [], []], [$kept['total']->money(), $kept['taxes'], $kept['rules']], $lacking);
            self::assertSame(
                ['code' => Unavailable::NOT_PERMITTED, ...array_combine(['en', 'ar'], MissingPermission::said($lacking, $reader))],
                $kept['without_an_amount'][0]['why'],
            );

            // A tax that says nothing of the profit is told as before, and the one kept back is named beside it.
            $beside = $this->cost([$onProfit, RuleChange::ofRate($rules['vat.standard'], '9')], $reader);
            self::assertSame(['40.000', [TaxType::VAT], ['profit.upper']], [$this->said($beside['total']), array_column($beside['taxes'], 'tax'), array_column($beside['without_an_amount'], 'rule_key')]);
        }

        $draft = $this->supersedeApprovedRule($rules['profit.upper'], [
            'rate' => '25', 'unit' => 'percent', 'tax' => TaxType::CORPORATE_INCOME, 'basis' => 'taxable_profit:500-:KWD',
        ], publish: false);
        $figure = $this->actingAs($this->userWith($onTax, [(int) $this->company->id]))
            ->getJson("/api/v1/legal/packs/{$draft->packVersion->country_pack_id}/versions/{$draft->country_pack_version_id}/impact?entities={$this->entity->id}")
            ->assertOk()->json('data.moved.0.figure');
        // The pack that is drafted has the upper band alone, so the lower one is said to end beside it.
        self::assertSame([[], [], Unavailable::NOT_PERMITTED], [
            $figure['taxes'], $figure['rules'], collect($figure['without_an_amount'])->firstWhere('rule_key', 'profit.upper')['why']['code'],
        ]);
    }

    /**
     * @param  list<RuleChange>  $changes
     * @return array<string, mixed>
     */
    private function cost(array $changes, ?User $reader = null): array
    {
        // The rules were put in force by somebody else, whose scope is still the one in hand.
        $this->contextFor($reader ?? $this->owner);
        app(LegalEntityContext::class)->resolve($reader ?? $this->owner);

        return app(ImpactFigure::class)->ofChanges($changes, $this->entity->fresh(), self::FROM, self::TO, $reader ?? $this->owner, ['None.', 'لا شيء.']);
    }

    private function said(Metric $metric): ?string
    {
        return $metric->money()?->toResponseString();
    }

    /**
     * @param  array<string, array<string, string>>  $rates  by the key of the rule
     * @return array<string, LegalRuleVersion> each with what is around it
     */
    private function taxed(Jurisdiction $place, string $topic, array $rates): array
    {
        return array_map($this->whole(...), $this->pack($place, $topic, array_map(static fn (array $terms): array => [RuleOutcome::RATE, ['unit' => 'percent', ...$terms]], $rates)));
    }

    private function whole(LegalRuleVersion $version): LegalRuleVersion
    {
        return LegalRuleVersion::query()->with(['rule.pack.jurisdiction', 'packVersion'])->findOrFail($version->id);
    }

    private function tradedWith(string $country, string $on, string $amount, string $tax, string $type = 'out_invoice'): Invoice
    {
        $document = $this->document($this->company, $on, $amount, $tax, $type);
        $party = Partner::query()->withoutGlobalScopes()->create([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => ++$this->party, 'commercial_partner_odoo_id' => $this->party, 'company_id' => $this->company->id,
            'name' => 'Party '.$this->party, 'display_name' => 'Party '.$this->party, 'is_company' => true, 'country_code' => $country, 'is_customer' => true, 'is_supplier' => true, 'active' => true,
        ]);
        DB::table('invoices')->where('id', $document->id)->update([
            'partner_id' => $party->id, 'partner_odoo_id' => $party->odoo_id, 'commercial_partner_odoo_id' => $party->odoo_id, 'partner_name' => $party->name,
        ]);

        return $document->refresh();
    }
}
