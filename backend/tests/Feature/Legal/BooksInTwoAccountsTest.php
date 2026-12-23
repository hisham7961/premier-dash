<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Audit\AuditPeriod;
use App\Domain\Legal\Audit\HistoricalAudit;
use App\Domain\Legal\Derived\DealingFigure;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Derived\DerivedFigures;
use App\Domain\Legal\Derived\ThresholdPosition;
use App\Domain\Legal\Monitoring\ImpactFigure;
use App\Domain\Legal\Obligations\FactEvidence;
use App\Domain\Legal\Rules\RuleChange;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Simulation\LegalScenarioType;
use App\Domain\Legal\Tax\OtherTaxPosition;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxPosition;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Legal\WindowOfBooks;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalAuditPeriod;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\User;
use App\Providers\Legal\ProfitTaxStated;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\LinksALegalEntity;
use Tests\Support\MirroredBooks;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/**
 * A legal entity whose books lie in two Odoo accounts.
 *
 * Nobody has said how two accounts are to be brought together. So no figure adds them up, each says
 * why it is missing, a rule that turns on one is unknown, and either set of books goes on being
 * answered by itself. Both keep the same currency here, so that no exchange rate is what is in the way.
 */
final class BooksInTwoAccountsTest extends TestCase
{
    use BuildsAnApprovedRule;
    use LinksALegalEntity;
    use RefreshDatabase;
    use SignsInAfresh;

    private const FROM = '2026-10-01';

    private const TO = '2026-11-30';

    private Company $here;

    private Company $there;

    private LegalEntity $entity;

    private LegalRuleVersion $rate;

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-20 09:00:00');
        $this->seedPermissions();
        [, $this->here, , , $this->there] = $this->seedTwoConnections();
        $place = Jurisdiction::query()->create([
            'code' => 'ZZ', 'level' => 'country', 'country_code' => 'ZZ', 'name' => 'Fixtureland', 'name_ar' => 'بلاد التجربة',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
        $this->entity = $this->legalEntity($this->here, [
            'jurisdiction_id' => $place->id, 'country_code' => 'ZZ', 'functional_currency' => 'KWD', 'formation_date' => '2020-01-01',
        ]);
        $this->linkCompany($this->entity, $this->there);

        foreach ([$this->here, $this->there] as $company) {
            $company->forceFill(['currency_code' => 'KWD', 'country_code' => 'ZZ'])->saveQuietly();
            $books = (new MirroredBooks($company))->readEverything();
            $abroad = $books->partner('Harbour Supplies', ['country_code' => 'YY']);
            $books->document('out_invoice', 'INV/2026/1', '2026-11-10', ['untaxed' => '1000.000', 'tax' => '50.000', 'partner' => $abroad]);
            $books->document('in_invoice', 'BILL/2026/1', '2026-11-12', ['untaxed' => '400.000', 'tax' => '20.000', 'partner' => $abroad]);
        }

        $this->rate = $this->approvedRule($place, RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent'], key: 'vat.standard', packCode: 'ZZ.vat', publish: false);
        $this->approvedRule($place, RuleOutcome::REGISTRATION_THRESHOLD, [
            'amount' => '5000', 'unit' => 'currency:KWD', 'measured_over' => 'rolling_12_months', 'measures' => DerivedFigure::TURNOVER,
        ], key: 'vat.registration', packCode: 'ZZ.vat');

        $this->reader = $this->userWithEverything([(int) $this->here->id, (int) $this->there->id]);
        $this->contextFor($this->reader);
        app(LegalEntityContext::class)->resolveAll($this->reader);
    }

    #[Test]
    public function no_figure_adds_two_accounts_and_each_says_why(): void
    {
        foreach ($this->figures() as $name => $figure) {
            self::assertSame(Unavailable::BOOKS_IN_SEVERAL_ACCOUNTS, $figure->reason, $name);
            self::assertNull($figure->jsonSerialize()['value'], $name);
            self::assertStringContainsString('2 Odoo accounts', (string) $figure->detail, $name);
            self::assertStringContainsString('حسابين على أودو', (string) $figure->detailAr, $name);
        }

        self::assertSame(Unavailable::BOOKS_IN_SEVERAL_ACCOUNTS, $this->months()['unavailable_reason']);
    }

    /** The same questions with one account behind the entity: the accounts were all that held them back. */
    #[Test]
    public function with_one_account_the_same_figures_are_stated(): void
    {
        $this->unlinkCompany($this->entity, $this->there);

        $figures = $this->figures();
        $stated = [
            'turnover' => '1000.000', 'purchases' => '400.000', 'sales abroad' => '1000.000', 'tax_collected' => '50.000', 'tax_net' => '30.000',
            'recorded net' => '30.000', 'paid abroad' => '400.000', 'a new rate' => '10.000',
        ];

        foreach ($stated as $name => $amount) {
            self::assertSame($amount, $figures[$name]->money()?->toResponseString(), $name);
        }

        foreach ($figures as $name => $figure) {
            self::assertNotSame(Unavailable::BOOKS_IN_SEVERAL_ACCOUNTS, $figure->reason, $name);
        }

        // While the other company is still proposed for it nobody can say how its months ran.
        self::assertSame(WindowOfBooks::NOT_CONFIRMED, $this->months()['because']);
        DB::table('legal_entity_companies')->where('legal_entity_id', $this->entity->id)->where('company_id', $this->there->id)->delete();
        self::assertNull($this->months()['unavailable_reason']);
    }

    #[Test]
    public function a_rule_that_turns_on_such_a_figure_is_unknown_and_not_answered_over_nought(): void
    {
        foreach ([DerivedFigure::TURNOVER, DealingFigure::SALES_ABROAD] as $figure) {
            $inputs = ['amount' => [
                'type' => RuleInputs::DECIMAL, 'source' => RuleInputs::FROM_DERIVED, 'derived_key' => $figure,
                'unit' => 'currency:KWD', 'period' => 'calendar_year',
            ]];
            [$evidence, $gaps] = FactEvidence::gather($this->entity, $inputs, CarbonImmutable::parse(self::TO));

            // Under the limit if either account were taken for all of it, and over it if both were added.
            $verdict = RuleEvaluator::evaluate(['compare' => ['input' => 'amount', 'op' => '<', 'value' => '1500']], $inputs, $evidence);

            self::assertSame(
                ['unknown', ['amount'], 'the_books_of_this_entity_are_in_several_odoo_accounts'],
                [$verdict->answer, $verdict->missing, $gaps['amount'] ?? null],
                $figure,
            );
        }

        $limit = (new ThresholdPosition)->for($this->entity, CarbonImmutable::parse(self::TO))['thresholds'][0];
        self::assertSame([ThresholdPosition::UNKNOWN, null, null], [$limit['position'], $limit['crossed'], $limit['headroom']]);
        self::assertStringContainsString('2 Odoo accounts', (string) $limit['reason']);
    }

    #[Test]
    public function each_set_of_books_goes_on_being_answered_by_itself(): void
    {
        foreach ([$this->here, $this->there] as $company) {
            $alone = (new TaxPosition)->for($this->entity, self::FROM, self::TO, new TaxDisclosure(true, true), $company)['figures'];
            self::assertSame(['50.000', '20.000', '30.000'], array_map(
                static fn (string $figure): ?string => $alone[$figure]->money()?->toResponseString(), ['tax_collected', 'tax_paid', 'tax_net'],
            ));

            $sales = $this->ask('GET', "entities/{$this->entity->id}/dealings?from=".self::FROM.'&to='.self::TO."&company={$company->id}")->assertOk();
            self::assertSame(['YY', '1000.000'], [$sales->json('data.countries.0.country.code'), $sales->json('data.countries.0.sales.amount.value')]);
        }

        $both = $this->ask('GET', "entities/{$this->entity->id}/dealings?from=".self::FROM.'&to='.self::TO)->assertOk();
        self::assertStringContainsString(Unavailable::BOOKS_IN_SEVERAL_ACCOUNTS, $both->getContent());
        self::assertStringNotContainsString('2000.000', $both->getContent());
    }

    /** A sweep of ended periods has nothing to compare, and says so instead of finding nothing wrong. */
    #[Test]
    public function an_audit_over_two_accounts_leaves_the_period_unjudged(): void
    {
        $audit = new HistoricalAudit;
        [$run] = $audit->open($this->entity, AuditPeriod::MONTH, '2026-11-01', self::TO, null);
        $audit->advance($run);

        $period = LegalAuditPeriod::query()->where('legal_audit_run_id', $run->id)->sole();
        self::assertSame([LegalAuditPeriod::NOT_CHECKED, Unavailable::BOOKS_IN_SEVERAL_ACCOUNTS, 0], [$period->state, $period->unavailable_reason, (int) $period->findings_count]);
        self::assertStringContainsString('2 Odoo accounts', (string) $period->reason);
    }

    #[Test]
    public function a_scenario_about_the_entity_starts_from_no_books(): void
    {
        $id = (int) $this->ask('POST', 'simulations', [
            'name' => 'A fifth more', 'scenario_type' => LegalScenarioType::SALES_GROWTH, 'legal_entity_id' => $this->entity->id,
            'legal_definition' => ['as_of' => self::TO, 'jurisdiction_ids' => [(int) $this->entity->jurisdiction_id]],
            'assumptions' => [['lever' => 'sales_volume', 'change_percent' => '20']],
        ])->assertCreated()->json('data.id');

        $answer = $this->ask('GET', "simulations/{$id}/outcome")->assertOk();

        self::assertSame([Unavailable::BOOKS_IN_SEVERAL_ACCOUNTS, null], [$answer->json('data.financial.revenue.reason'), $answer->json('data.financial.revenue.value')]);
        self::assertStringNotContainsString('2400.000', $answer->getContent());
    }

    // ------------------------------------------------------------------ helpers

    /** @return array<string, Metric> one figure of each reader that would add the entity's books up */
    private function figures(): array
    {
        $all = new TaxDisclosure(recorded: true, modelled: true);
        $to = CarbonImmutable::parse(self::TO);
        $derived = new DerivedFigures;
        $tax = (new TaxPosition)->for($this->entity, self::FROM, self::TO, $all)['figures'];
        $recorded = (new TaxPosition)->recorded($this->entity, self::FROM, self::TO, $all);
        $others = (new OtherTaxPosition)->for($this->entity, self::FROM, self::TO, $all)['taxes'];

        return [
            ...array_combine(DerivedFigure::all(), array_map(
                fn (string $figure): Metric => $derived->for($this->entity, $figure, 'rolling_12_months', $to)['metric'], DerivedFigure::all(),
            )),
            'sales abroad' => $derived->for($this->entity, DealingFigure::SALES_ABROAD, 'rolling_12_months', $to)['metric'],
            ...$tax,
            'recorded net' => $recorded['net'],
            'paid abroad' => $others[TaxType::WITHHOLDING]['base'],
            'supplied online' => $others[TaxType::DIGITAL_SERVICES]['base'],
            'a new rate' => app(ImpactFigure::class)->ofChanges([RuleChange::ofRate($this->rate, '6')], $this->entity, self::FROM, self::TO, $this->reader, ['', ''])['total'],
            'tax on profit' => app(ProfitTaxStated::class)->charged($this->entity, self::FROM, self::TO, $this->reader)[0],
        ];
    }

    /** @return array<string, mixed> */
    private function months(): array
    {
        return (new DerivedFigures)->seriesFor($this->entity, DerivedFigure::TURNOVER, CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse(self::TO));
    }

    /** @param  array<string, mixed>  $body */
    private function ask(string $method, string $path, array $body = []): TestResponse
    {
        return $this->callAs($this->reader, $method, $this->acrossCompanies('/api/v1/legal/'.$path), $body);
    }
}
