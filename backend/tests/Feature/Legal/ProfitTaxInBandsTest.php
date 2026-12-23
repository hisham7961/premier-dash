<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Simulation\LegalScenarioType;
use App\Domain\Legal\Tax\CorporateTaxComputation as Tax;
use App\Domain\Legal\Tax\TaxComputation;
use App\Domain\Legal\Tax\TaxComputationLine;
use App\Domain\Legal\Tax\TaxRelief;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\User;
use App\Providers\Legal\BooksFilingFigures;
use App\Providers\Legal\RuleWorkings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksAScenario;
use Tests\Support\KeepsBooks;
use Tests\TestCase;

/**
 * A tax on profit whose law sets one rate up to a sum and another above it.
 *
 * The year sold 20,000 and cost 8,000, which leaves 12,000. The bands are invented: nothing on the
 * first 10,000 and 9.25 in every hundred above, so the year owes 185 and not the 1,110 the upper rate
 * would take from all of it.
 */
final class ProfitTaxInBandsTest extends TestCase
{
    use AsksAScenario, KeepsBooks, RefreshDatabase;

    private const FROM = '2026-01-01';

    private const TO = '2026-12-31';

    private User $owner;

    private Company $company;

    private Jurisdiction $home;

    private LegalEntity $entity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2027-01-10 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->owner = $this->userWith([], [], true);
        $this->home = $this->place('ZZ', 'Fixtureland');
        $this->entity = $this->entityIn('Invented Entity', $this->home, (int) $this->company->id, 'KWD');
        // Formed on the first day looked at, so no earlier loss can be set against its profit.
        $this->entity->update(['formation_date' => self::FROM]);

        $this->openBook($this->company);
        $this->booksRead($this->company, '2027-01-09 22:00:00');
        $this->document($this->company, '2026-03-05', '20000.000');
        $this->document($this->company, '2026-04-12', '5000.000', type: 'in_invoice');
        $this->journalEntry($this->company, '2026-04-30', [['5000', '3000', '0'], ['1200', '0', '3000']]);
    }

    #[Test]
    public function an_upper_band_is_charged_on_what_is_above_it_and_each_band_is_shown(): void
    {
        $rules = $this->bands(['0-10000:KWD' => '0', '10000-:KWD' => '9.25']);
        $worked = $this->worked();

        self::assertSame(['185.000', '185.000'], [$this->amount($worked, Tax::CHARGE), $this->amount($worked, Tax::DUE)]);
        self::assertNotContains('1110.000', array_map(static fn (TaxComputationLine $line): ?string => $line->amount?->money()?->toResponseString(), $worked->lines));

        $bands = array_values(array_filter($worked->lines, static fn (TaxComputationLine $line): bool => str_starts_with($line->key, 'band:')));
        self::assertSame(
            [['10000.000', '0', '0.000', (int) $rules['profit.part1']->id], ['2000.000', '9.25', '185.000', (int) $rules['profit.part2']->id]],
            array_map(static fn (TaxComputationLine $line): array => [$line->base->decimal(), $line->rate, $line->amount->decimal(), $line->ruleVersionId], $bands),
        );
        self::assertSame(['The profit above 10,000 KWD', 'ما زاد من الربح على 10,000 KWD'], [$bands[1]->label, $bands[1]->labelAr]);

        // The tax itself has no one rate, and names none.
        self::assertNull($worked->line(Tax::CHARGE)->rate);
        self::assertStringContainsString('9.25%', (string) $worked->line(Tax::CHARGE)->how);
    }

    #[Test]
    public function the_return_the_balance_the_tax_page_and_the_simulator_give_the_one_figure(): void
    {
        $this->bands(['0-10000:KWD' => '0', '10000-:KWD' => '9.25']);
        $between = 'from='.self::FROM.'&to='.self::TO;
        $this->worked();

        $due = app(BooksFilingFigures::class)->of(['corporate_tax.'.Tax::DUE], $this->company, self::FROM, self::TO, $this->home)['figures']['corporate_tax.'.Tax::DUE];
        self::assertSame('185.000', $due->decimal());

        $page = $this->actingAs($this->owner)->getJson('/api/v1/legal/entities/'.$this->entity->id.'/other-taxes?'.$between)->assertOk()->json('data.taxes.'.TaxType::CORPORATE_INCOME);
        self::assertSame('185.000', $page['estimated']['value']);

        // The list of rates says what each is charged on, because neither is the rate on the profit.
        self::assertSame(['the first 10,000 KWD of the profit', 'the profit above 10,000 KWD'], array_column(array_column($page['rules_in_force'], 'charged_on'), 'en'));

        $balance = collect($this->getJson('/api/v1/legal/entities/'.$this->entity->id.'/tax-settlements?company_id='.$this->company->id.'&'.$between)->assertOk()->json('data.balances'))
            ->where('tax', TaxType::CORPORATE_INCOME)->sole();
        self::assertSame('185.000', $balance['due']['value']);

        $simulated = $this->answered($this->owner, LegalScenarioType::SALES_GROWTH, ['jurisdiction_ids' => [$this->home->id]], [
            'range' => 'custom', 'start' => self::FROM, 'end' => self::TO, 'legal_entity_id' => $this->entity->id,
            'assumptions' => [['lever' => 'sales_volume', 'change_percent' => '10']],
        ])['financial']['statutory_tax'];
        self::assertSame('185.000', $simulated['baseline']['value']);
    }

    #[Test]
    public function a_part_no_approved_rule_speaks_for_leaves_the_tax_without_a_figure_and_is_named(): void
    {
        $rules = $this->bands(['10000-:KWD' => '9.25']);
        $worked = $this->worked();
        $charge = $worked->line(Tax::CHARGE)->amount;

        self::assertSame(Unavailable::NO_RATE_RULE_IN_FORCE, $charge->reason);
        self::assertStringContainsString('the first 10,000 KWD of the profit', (string) $charge->detail);
        self::assertNull($this->amount($worked, Tax::DUE));
        self::assertSame('12000.000', $this->amount($worked, Tax::TAXABLE_PROFIT));

        // The band that is approved is still shown with its rule, and without an amount.
        self::assertSame([(int) $rules['profit.part1']->id, null], [$worked->line('band:1')->ruleVersionId, $worked->line('band:1')->amount]);
    }

    #[Test]
    public function bands_of_a_year_are_not_set_against_eleven_months(): void
    {
        $this->bands(['0-10000:KWD' => '0', '10000-:KWD' => '9.25']);

        $charge = $this->worked(to: '2026-11-30')->line(Tax::CHARGE)->amount;

        self::assertSame(Unavailable::DATA_NOT_AVAILABLE, $charge->reason);
        self::assertStringContainsString('Choose a whole year', (string) $charge->detail);
    }

    /** A relief is an exception to the tax and not to one band of it. */
    #[Test]
    public function a_relief_that_covers_the_business_stands_in_place_of_every_band(): void
    {
        $this->bands(['0-10000:KWD' => '0', '10000-:KWD' => '9.25']);
        $scope = ['scope' => 'Businesses of an invented kind', 'tax' => TaxType::CORPORATE_INCOME];
        $lower = $this->pack($this->home, 'accounting_and_audit', ['profit.young' => [RuleOutcome::EXEMPTION, [
            ...$scope, 'full' => false, 'rate' => '1', 'unit' => 'percent', 'treatment' => TaxRelief::REDUCED,
        ]]])['profit.young'];

        // One in every hundred of the 12,000, and not of the 2,000 above the first band.
        $worked = $this->worked();
        self::assertSame(['120.000', '1', (int) $lower->id], [$this->amount($worked, Tax::DUE), $worked->line(Tax::CHARGE)->rate, $worked->line(Tax::CHARGE)->ruleVersionId]);
        self::assertNull($worked->line('band:1'));

        $whole = $this->supersedeApprovedRule($lower, [...$scope, 'full' => true, 'treatment' => TaxRelief::EXEMPT], '2.0', '2.0', effectiveFrom: self::FROM);
        $worked = $this->worked();
        self::assertSame(['0.000', null, (int) $whole->id], [$this->amount($worked, Tax::DUE), $worked->line(Tax::CHARGE)->rate, $worked->line(Tax::CHARGE)->ruleVersionId]);
        self::assertStringContainsString('leaves no tax', (string) $worked->line(Tax::CHARGE)->how);
    }

    #[Test]
    public function what_was_kept_gives_every_band_and_the_tax_again(): void
    {
        $this->bands(['0-10000:KWD' => '0', '10000-11000.5:KWD' => '3.333', '11000.5-:KWD' => '9.25']);
        $worked = $this->worked();

        // 1,000.5 at 3.333 is 33.346665 and 999.5 at 9.25 is 92.45375: 125.800415.
        self::assertSame('125.800', $this->amount($worked, Tax::CHARGE));

        $again = TaxComputation::again(json_decode(json_encode($worked->kept(), JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR));

        foreach (['band:1', 'band:2', 'band:3', Tax::CHARGE, Tax::DUE] as $key) {
            self::assertTrue($again[$key]['agrees'], $key.': '.json_encode($again[$key]));
        }
    }

    private function worked(string $to = self::TO): TaxComputation
    {
        $this->contextFor($this->owner);
        app(LegalEntityContext::class)->resolve($this->owner);

        return app(RuleWorkings::class)->of(Tax::KIND, $this->company, self::FROM, $to);
    }

    private function amount(TaxComputation $worked, string $key): ?string
    {
        return $worked->line($key)?->amount?->money()?->toResponseString();
    }

    /**
     * @param  array<string, string>  $bands  the ends of each, and its rate
     * @return array<string, LegalRuleVersion>
     */
    private function bands(array $bands): array
    {
        $rules = [];

        foreach ($bands as $ends => $rate) {
            $rules['profit.part'.(count($rules) + 1)] = [RuleOutcome::RATE, [
                'rate' => $rate, 'unit' => 'percent', 'tax' => TaxType::CORPORATE_INCOME, 'basis' => 'taxable_profit:'.$ends,
            ]];
        }

        return $this->pack($this->home, 'corporate_tax', $rules);
    }
}
