<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Simulation\LawfulPlanning;
use App\Domain\Legal\Tax\TaxRelief;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Company;
use App\Models\Currency;
use App\Models\Jurisdiction;
use App\Models\LegalEntityFact;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsASale;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\Support\WorksOutATax;
use Tests\TestCase;

/**
 * What approved reliefs offer in place of the ordinary tax on sales.
 *
 * The rule the whole page rests on: what the record shows takes something off the tax, and what the
 * record does not show is an if. The two are different fields, and only one of them is a saving.
 */
final class TaxAlternativesTest extends TestCase
{
    use BuildsASale, RefreshDatabase, SupersedesAnApprovedRule, WorksOutATax;

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-04-20 09:00:00', 'Asia/Kuwait'));
        $this->openTheBooks();
        $this->reader = $this->someoneWith([P::FINANCE_VIEW, P::FINANCE_VIEW_TAX, P::LEGAL_VIEW_FINANCIAL_EXPOSURE, P::TAX_VIEW_EXPOSURE]);

        foreach (['ledger_lines', 'invoices', 'invoice_items', 'invoice_taxes'] as $step) {
            SyncCheckpoint::query()->updateOrCreate(
                ['odoo_connection_id' => $this->connectionId, 'company_id' => null, 'step_key' => $step],
                ['model' => $step, 'last_success_at' => now(), 'backfill_complete' => true],
            );
        }
    }

    #[Test]
    public function a_relief_the_record_shows_says_what_it_takes_off_and_still_asks_for_a_review(): void
    {
        $this->sold('1000.000', category: 'Plain');
        $this->sold('400.000', category: 'Basic');
        $this->vatRate('5', more: ['publish' => false]);
        $relief = $this->relief(['full' => true, 'treatment' => TaxRelief::EXEMPT], category: 'Basic');

        [$one] = $all = $this->alternatives();

        self::assertCount(1, $all);
        self::assertSame([LawfulPlanning::RECORD_MEETS_IT, '20.000', 'estimated', null], [$one['standing'], $one['takes_off']['value'], $one['takes_off']['state'], $one['would_take_off']]);
        self::assertSame(['kind' => 'sales', 'count' => 1], $one['covers']);
        self::assertSame([(int) $relief->id, 'vat.relief'], [$one['rule']['rule_version_id'], $one['rule']['rule_key']]);
        self::assertSame([['goods', LawfulPlanning::MEETS]], array_map(static fn (array $c): array => [$c['input'], $c['record']], $one['conditions']));
        self::assertSame([TaxRelief::EXEMPT, 'Exempt', 'معفى', '0'], array_values($one['treatment']));
        self::assertSame(LawfulPlanning::REVIEW_REQUIRED, $one['review']['state']);
        // The tax the period comes to counts it already: 5% of the thousand and nothing else.
        self::assertSame('50.000', $this->position()['figures']['tax_estimated']->decimal());
    }

    /** The case the owner's rule is written for. Nothing here may read as money saved. */
    #[Test]
    public function a_relief_nobody_has_shown_is_not_established_and_is_no_saving(): void
    {
        $this->sold('400.000');
        $this->vatRate('5', more: ['publish' => false]);
        $this->relief(['full' => true, 'treatment' => TaxRelief::EXEMPT], category: 'Basic');

        [$one] = $this->alternatives();

        self::assertSame([LawfulPlanning::NOT_ESTABLISHED, 'Not established', 'غير مثبت'], [$one['standing'], $one['standing_label'], $one['standing_label_ar']]);
        self::assertNull($one['takes_off']);
        self::assertSame(['20.000', 'estimated'], [$one['would_take_off']['value'], $one['would_take_off']['state']]);
        self::assertStringContainsString('if every condition were shown', $one['would_take_off']['basis']);
        self::assertStringContainsString('لو ثبت', $one['would_take_off']['basis_ar']);
        self::assertSame([['goods', LawfulPlanning::NOT_RECORDED, 'Not recorded', 'غير مسجَّل']], array_map(
            static fn (array $c): array => [$c['input'], $c['record'], $c['record_label'], $c['record_label_ar']], $one['conditions'],
        ));
        self::assertContains('That every condition below is shown to hold. That has not been done.', array_column($one['rests_on'], 'en'));

        // And the tax of the period is still not settled. The if has not become a figure.
        self::assertSame(Unavailable::RATE_NOT_SETTLED, $this->position()['figures']['tax_estimated']->reason);
    }

    #[Test]
    public function one_relief_may_be_shown_for_some_sales_and_open_for_others(): void
    {
        $this->sold('400.000', category: 'Basic');
        $this->sold('100.000', category: 'Basic', on: '2026-03-02');
        $this->sold('300.000');
        $this->sold('1000.000', category: 'Plain');
        $this->vatRate('5', more: ['publish' => false]);
        $this->relief(['treatment' => TaxRelief::REDUCED, 'rate' => '1', 'unit' => 'percent'], category: 'Basic');

        $found = collect($this->alternatives())->keyBy('standing');

        // Four in every hundred less, of 500 that are shown and of 300 that are not.
        self::assertSame(['20.000', 2], [$found[LawfulPlanning::RECORD_MEETS_IT]['takes_off']['value'], $found[LawfulPlanning::RECORD_MEETS_IT]['covers']['count']]);
        self::assertSame(['12.000', 1], [$found[LawfulPlanning::NOT_ESTABLISHED]['would_take_off']['value'], $found[LawfulPlanning::NOT_ESTABLISHED]['covers']['count']]);
        self::assertCount(2, $found->pluck('id')->unique());
    }

    /** The standard rate rose in the middle. Each sale would have borne the rate of its own day. */
    #[Test]
    public function what_a_relief_is_worth_goes_by_the_rate_of_each_day(): void
    {
        $this->sold('100.000', '2026-01-10', category: 'Basic');
        $this->sold('100.000', '2026-03-10', category: 'Basic');
        $rate = $this->vatRate('5');
        $this->relief(['full' => true, 'treatment' => TaxRelief::ZERO_RATED], category: 'Basic', more: ['packCode' => 'FIX.reliefs', 'topic' => 'sector_specific']);
        $this->supersedeApprovedRule($rate, ['rate' => '15', 'unit' => 'percent'], effectiveFrom: '2026-03-01');

        [$one] = $this->alternatives();
        self::assertSame(['20.000', 2], [$one['takes_off']['value'], $one['covers']['count']]);
    }

    /** Two reliefs reach the same goods. Without either of them the other still stands. */
    #[Test]
    public function a_relief_that_another_one_would_have_given_anyway_takes_nothing_off(): void
    {
        $this->sold('400.000', category: 'Basic');
        $this->vatRate('5', more: ['publish' => false]);
        $this->relief(['full' => true, 'treatment' => TaxRelief::EXEMPT], 'vat.first', 'Basic', ['publish' => false]);
        $this->relief(['full' => true, 'treatment' => TaxRelief::EXEMPT], 'vat.second', 'Basic');

        self::assertSame(['0.000', '0.000'], array_map(static fn (array $one): ?string => $one['takes_off']['value'], $this->alternatives()));
    }

    #[Test]
    public function a_relief_that_no_sale_meets_is_listed_with_nothing_beside_it(): void
    {
        $this->sold('1000.000', category: 'Plain');
        $this->vatRate('5', more: ['publish' => false]);
        $this->relief(['full' => true, 'treatment' => TaxRelief::EXEMPT], category: 'Basic');

        [$one] = $this->alternatives();

        self::assertSame([LawfulPlanning::RECORD_DOES_NOT_MEET_IT, null, null, 0], [$one['standing'], $one['takes_off'], $one['would_take_off'], $one['covers']['count']]);
    }

    /** What the business is, and not what it sold: its own record answers, by name and never by value. */
    #[Test]
    public function a_relief_that_turns_on_the_business_is_answered_from_its_record_and_shows_no_value(): void
    {
        $this->sold('1000.000');
        $this->vatRate('5', more: ['publish' => false]);
        $this->relief(['full' => true, 'treatment' => TaxRelief::EXEMPT], more: [
            'expression' => ['compare' => ['input' => 'staff', 'op' => '>', 'value' => 5]],
            'inputs' => ['staff' => ['type' => RuleInputs::INTEGER, 'source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::EMPLOYEE_COUNT]],
        ]);
        self::assertSame([LawfulPlanning::NOT_ESTABLISHED, '50.000'], [$this->alternatives()[0]['standing'], $this->alternatives()[0]['would_take_off']['value']]);

        LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'fact_key' => LegalFactKey::EMPLOYEE_COUNT, 'value' => ['count' => 37219],
            'provenance' => LegalFactKey::ASSERTED, 'effective_from' => '2020-01-01', 'recorded_at' => now(),
        ]);
        $answer = $this->asks($this->reader)->assertOk();

        self::assertSame([LawfulPlanning::RECORD_MEETS_IT, '50.000'], [$answer->json('data.alternatives.0.standing'), $answer->json('data.alternatives.0.takes_off.value')]);
        self::assertStringNotContainsString('37219', (string) $answer->getContent());
    }

    #[Test]
    public function a_day_with_no_exchange_rate_leaves_no_figure_and_says_which(): void
    {
        Currency::query()->firstOrCreate(['code' => 'USD'], ['name' => 'USD', 'symbol' => '$', 'decimal_places' => 2, 'is_active' => true]);
        $this->sold('400.000', category: 'Basic');
        $this->sold('100.00', currency: 'USD', category: 'Basic');
        $this->vatRate('5', more: ['publish' => false]);
        $this->relief(['full' => true, 'treatment' => TaxRelief::ZERO_RATED], category: 'Basic');

        $figure = $this->alternatives()[0]['takes_off'];

        self::assertSame(['unavailable', null], [$figure['state'], $figure['value']]);
        self::assertStringContainsString('USD', $figure['detail']);
        self::assertStringContainsString('USD', $figure['detail_ar']);
    }

    /** Each state's relief is about that state's tax, and is worth what its own rate would have charged. */
    #[Test]
    public function a_states_relief_is_put_to_what_was_sold_there(): void
    {
        $north = $this->state('ZZ-N', 'Northshire');
        $south = $this->state('ZZ-S', 'Southshire');

        foreach ([[$north, '4', '100.000'], [$south, '10', '900.000']] as [$state, $rate, $amount]) {
            $this->approvedRule($state, RuleOutcome::RATE, ['rate' => $rate, 'unit' => 'percent', 'tax' => TaxType::SALES], key: 'sales.standard', packCode: 'FIX.'.$state->code, topic: 'sales_tax', publish: false);
            $this->approvedRule($state, RuleOutcome::EXEMPTION, ['scope' => 'Basic goods', 'full' => true, 'treatment' => TaxRelief::EXEMPT, 'tax' => TaxType::SALES],
                ...['key' => 'sales.basic', 'packCode' => 'FIX.'.$state->code, 'topic' => 'sales_tax', ...self::onlyFor('Basic')]);
            $this->sold($amount, category: 'Basic', customer: $this->customerIn($state));
        }

        self::assertSame(
            ['Northshire' => '4.000', 'Southshire' => '90.000'],
            collect($this->alternatives())->mapWithKeys(static fn (array $one): array => [$one['place']['name'] => $one['takes_off']['value']])->all(),
        );
    }

    #[Test]
    public function with_nothing_approved_it_is_not_known_whether_the_law_offers_anything(): void
    {
        $this->sold('400.000', category: 'Basic');
        $this->vatRate('5', more: ['publish' => false]);
        $this->relief(['full' => true, 'treatment' => TaxRelief::EXEMPT], category: 'Basic', more: ['activate' => false]);
        $answer = $this->asks($this->reader)->assertOk();

        self::assertSame([[], 'unavailable', Unavailable::NO_LEGAL_COVERAGE], [$answer->json('data.alternatives'), $answer->json('data.none.state'), $answer->json('data.none.reason')]);
        self::assertStringContainsString('not known', $answer->json('data.none.detail'));
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $answer->json('data.none.detail_ar'));
    }

    #[Test]
    public function every_figure_is_an_estimate_and_every_suggestion_is_for_review(): void
    {
        foreach (['Basic', null, 'Plain'] as $category) {
            $this->sold('100.000', category: $category);
        }

        $this->vatRate('5', more: ['publish' => false]);
        $this->relief(['full' => true, 'treatment' => TaxRelief::EXEMPT], category: 'Basic');
        $answer = $this->asks($this->reader)->assertOk();
        $figures = 0;

        foreach ($answer->json('data.alternatives') as $one) {
            self::assertSame(LawfulPlanning::REVIEW_REQUIRED, $one['review']['state']);

            foreach (array_filter([$one['takes_off'], $one['would_take_off']]) as $figure) {
                self::assertSame('estimated', $figure['state']);
                $figures++;
            }
        }

        self::assertSame(2, $figures);
        self::assertStringContainsString('Nothing here is guaranteed', $answer->json('meta.note'));
    }

    #[Test]
    public function the_figure_costs_what_the_return_costs_and_the_books_have_to_be_the_readers(): void
    {
        $this->sold('400.000', category: 'Basic');
        $this->vatRate('5', more: ['publish' => false]);
        $this->relief(['full' => true, 'treatment' => TaxRelief::EXEMPT], category: 'Basic');

        $withoutTheTax = $this->asks($this->someoneWith([P::FINANCE_VIEW, P::LEGAL_VIEW_FINANCIAL_EXPOSURE, P::TAX_VIEW_EXPOSURE]))->assertOk();
        self::assertSame([Unavailable::NOT_PERMITTED, null], [$withoutTheTax->json('data.alternatives.0.would_take_off.reason'), $withoutTheTax->json('data.alternatives.0.covers')]);
        self::assertStringNotContainsString('20.000', (string) $withoutTheTax->getContent());

        $this->asks($this->someoneWith([P::FINANCE_VIEW, P::FINANCE_VIEW_TAX, P::TAX_VIEW_EXPOSURE]))->assertForbidden();
        $other = (int) Company::query()->withoutGlobalScopes()->whereKeyNot($this->book->id)->value('id');
        $this->asks($this->userWithEverything([$other]))->assertNotFound();
    }

    #[Test]
    public function asking_chooses_nothing_and_records_nothing(): void
    {
        $this->sold('400.000');
        $this->vatRate('5', more: ['publish' => false]);
        $this->relief(['full' => true, 'treatment' => TaxRelief::EXEMPT], category: 'Basic');
        $rows = static fn (): array => collect(['legal_tax_credits', 'legal_tax_provisions', 'legal_tax_period_results', 'calculation_artifacts', 'what_if_scenarios', 'legal_obligations', 'taxes', 'invoice_taxes'])
            ->mapWithKeys(static fn (string $table): array => [$table => DB::table($table)->count()])->all();
        $before = $rows();
        $this->alternatives();

        self::assertSame($before, $rows());
    }

    // ------------------------------------------------------------------ helpers

    /** @param  list<string>  $grants */
    private function someoneWith(array $grants): User
    {
        return $this->userWith([P::LEGAL_VIEW, ...$grants], [(int) $this->book->id]);
    }

    private function asks(User $reader): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($reader, 'sanctum')->getJson('/api/v1/legal/entities/'.$this->entity->id.'/tax-alternatives?company_id='.$this->book->id.'&from='.self::FROM.'&to='.self::TO);
    }

    /** @return list<array<string, mixed>> */
    private function alternatives(): array
    {
        return $this->asks($this->reader)->assertOk()->json('data.alternatives');
    }

    private function state(string $code, string $name): Jurisdiction
    {
        return Jurisdiction::query()->create([
            'code' => $code, 'level' => 'state', 'country_code' => $this->place->country_code, 'parent_id' => $this->place->id,
            'name' => $name, 'name_ar' => 'ولاية '.$name, 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    private function customerIn(Jurisdiction $state): int
    {
        $odooId = $this->aCustomer($this->connectionId, (int) $this->book->id, (string) $state->country_code);
        DB::table('partners')->where('odoo_connection_id', $this->connectionId)->where('odoo_id', $odooId)->update(['state_name' => $state->name]);

        return $odooId;
    }
}
