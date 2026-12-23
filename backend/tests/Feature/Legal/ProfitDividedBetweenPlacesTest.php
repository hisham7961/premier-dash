<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\CorporateTaxComputation as Tax;
use App\Domain\Legal\Tax\PlaceMeasure;
use App\Domain\Legal\Tax\ProfitDivision;
use App\Domain\Legal\Tax\RateBasis;
use App\Domain\Legal\Tax\TaxComputation;
use App\Domain\Legal\Tax\TaxComputationLine;
use App\Domain\Legal\Tax\TaxType;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalRuleVersion;
use App\Models\LegalTaxPlaceFigure;
use App\Models\User;
use App\Providers\Legal\RuleWorkings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsBooks;
use Tests\Support\RunsATaxLedger;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\TestCase;

/**
 * A profit that more than one place taxes, each on the part an approved rule gives it.
 *
 * Every place, rule and figure is invented. The books hold a profit of 12,000 for the whole business: what
 * is tested is that each place taxes what its own rule says of it, from what a person recorded for the
 * place, and that without the rule or the record there is no tax and a reason.
 */
final class ProfitDividedBetweenPlacesTest extends TestCase
{
    use KeepsBooks, RefreshDatabase, RunsATaxLedger, SupersedesAnApprovedRule;

    private const FROM = '2026-01-01';

    private const TO = '2026-11-30';

    private User $owner;

    private Jurisdiction $country;

    private Jurisdiction $north;

    private Jurisdiction $south;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->owner = $this->userWith([], [], true);
        $this->contextFor($this->owner);

        $this->country = $this->jurisdiction = $this->place('ZZ', 'country', 'Fixtureland');
        $this->north = $this->place('ZZ-N', 'state', 'Northshire', (int) $this->country->id);
        $this->south = $this->place('ZZ-S', 'state', 'Southshire', (int) $this->country->id);
        $this->entity = $this->anEntityOwning($this->company);
        LegalEntity::query()->withoutGlobalScopes()->whereKey($this->entity->id)->update([
            'jurisdiction_id' => $this->north->id, 'country_code' => 'ZZ', 'formation_date' => self::FROM,
        ]);
        $this->entity = LegalEntity::query()->withoutGlobalScopes()->findOrFail($this->entity->id);
        $this->officeIn($this->south);

        // Earned 20,000 and spent 8,000.
        $this->openBook($this->company);
        $this->booksRead($this->company, '2026-12-09 22:00:00');
        $this->document($this->company, '2026-03-05', '20000.000');
        $this->journalEntry($this->company, '2026-04-30', [['5000', '8000', '0'], ['1200', '0', '8000']]);
        app(LegalEntityContext::class)->resolve($this->owner);
    }

    #[Test]
    public function each_place_taxes_the_part_its_own_rule_gives_it(): void
    {
        $abroad = $this->place('YY', 'country', 'Otherland', country: 'YY');
        $this->officeIn($abroad);
        $this->rules($this->country, ['standard' => $this->taxed('10')]);
        $north = $this->rules($this->north, [
            'standard' => $this->taxed('4'), 'fines' => $this->taxed('50', RateBasis::ADDED_BACK),
            // Twice the weight on sales, once the profit has been adjusted.
            'divided' => $this->divided(ProfitDivision::SHARES, ['sales_parts' => 2, 'wages_parts' => 1, 'divided_when' => ProfitDivision::AFTER_ADJUSTMENTS]),
        ]);
        $this->rules($this->south, [
            'standard' => $this->taxed('5'), 'fines' => $this->taxed('50', RateBasis::ADDED_BACK),
            'divided' => $this->divided(ProfitDivision::SHARES, ['sales_parts' => 1, 'property_parts' => 1, 'people_parts' => 1, 'divided_when' => ProfitDivision::BEFORE_ADJUSTMENTS]),
        ]);
        $this->rules($abroad, ['standard' => $this->taxed('20'), 'divided' => $this->divided(ProfitDivision::OWN_RESULT)]);

        foreach ([[$this->north, 'sales', '9000', '20000'], [$this->north, 'wages', '1000', '4000'], [$this->south, 'sales', '11000', '20000'],
            [$this->south, 'property', '0', '500'], [$this->south, 'people', '3', '9.5'], [$abroad, 'profit', '-250.5', null]] as [$place, $measure, $here, $everywhere]) {
            $this->record($place, $measure, $here, $everywhere)->assertCreated();
        }

        $this->adjust($this->north, '600');
        $this->adjust($this->south, '600');
        $worked = $this->worked();

        // Nothing divides the country's own tax: ten on the whole 12,000.
        self::assertSame('1200.000', $this->amount($worked, Tax::DUE));

        // 12,000 and half of 600, of which (2 x 9,000/20,000 + 1,000/4,000) / 3 is taxed here, at four.
        self::assertSame(['12300.000', '4715.000', '188.600'], [
            $this->amount($worked, 'ZZ-N:profit_adjusted'), $this->amount($worked, 'ZZ-N:'.Tax::TAXED_HERE), $this->amount($worked, 'ZZ-N:'.Tax::DUE),
        ]);
        self::assertSame((int) $north['divided']->id, $worked->line('ZZ-N:'.Tax::TAXED_HERE)->ruleVersionId);
        self::assertStringContainsString('38.3333%', (string) $worked->line('ZZ-N:'.Tax::TAXED_HERE)->how);
        self::assertStringContainsString('with a weight of 2 in 3', (string) $worked->line('ZZ-N:'.Tax::TAXED_HERE)->how);
        self::assertStringContainsString('38.3333%', (string) $worked->line('ZZ-N:'.Tax::TAXED_HERE)->howAr);

        // A third each of 11,000/20,000, nought and 3/9.5 of the 12,000, then its own half of 600, at five.
        self::assertSame(['3463.158', '3763.158', '188.158'], [
            $this->amount($worked, 'ZZ-S:'.Tax::TAXED_HERE), $this->amount($worked, 'ZZ-S:'.Tax::TAXABLE_PROFIT), $this->amount($worked, 'ZZ-S:'.Tax::DUE),
        ]);
        // The profit of the whole business stands beside it, and is no part of what is added up.
        self::assertSame(TaxComputationLine::MEMO, $worked->line('ZZ-S:'.Tax::ACCOUNTING_PROFIT)->level);

        // The branch abroad lost money, which is no tax there and is not taken from anybody else's.
        self::assertSame(['-250.500', '0.000'], [$this->amount($worked, 'YY:'.Tax::TAXED_HERE), $this->amount($worked, 'YY:'.Tax::DUE)]);

        // What was kept is added up again from itself, and comes to the same.
        $again = TaxComputation::again(json_decode((string) json_encode($worked->kept()), true));
        self::assertArrayHasKey('ZZ-S:'.Tax::DUE, $again);
        self::assertSame([], array_keys(array_filter($again, static fn (array $line): bool => ! $line['agrees'])));
    }

    #[Test]
    public function what_a_rule_asks_for_and_nobody_recorded_leaves_no_tax_and_is_named(): void
    {
        $this->rules($this->north, ['standard' => $this->taxed('4'), 'divided' => $this->divided(ProfitDivision::SHARES, [
            'sales_parts' => 1, 'wages_parts' => 1, 'divided_when' => ProfitDivision::BEFORE_ADJUSTMENTS,
        ])]);
        $this->record($this->north, 'sales', '9000', '20000')->assertCreated();

        $worked = $this->worked();
        $part = $worked->line(Tax::TAXED_HERE)->amount;
        self::assertSame(Unavailable::NOBODY_RECORDED_IT, $part?->reason);
        self::assertStringContainsString('Northshire', (string) $part->detail);
        self::assertStringContainsString('wages', (string) $part->detail);
        self::assertStringNotContainsString('sales', (string) $part->detail, 'What is recorded is not asked for again.');
        self::assertStringContainsString('الأجور', (string) $part->detailAr);
        self::assertNull($worked->figure(Tax::DUE)->money());

        // Nought of nought is no share of anything, and is not read as none.
        $this->record($this->north, 'wages', '0', '0')->assertCreated();
        self::assertSame(Unavailable::RULES_DO_NOT_SETTLE_IT, $this->worked()->line(Tax::TAXED_HERE)->amount?->reason);
    }

    #[Test]
    public function a_law_of_the_country_divides_the_taxes_of_its_states_and_not_its_own(): void
    {
        $ofTheCountry = $this->rules($this->country, ['standard' => $this->taxed('10'), 'parts' => $this->divided(ProfitDivision::SHARES, [
            'sales_parts' => 1, 'divided_when' => ProfitDivision::BEFORE_ADJUSTMENTS, 'for_its_parts' => true,
        ])])['parts'];
        $this->rules($this->north, ['standard' => $this->taxed('4')]);
        $south = $this->rules($this->south, ['standard' => $this->taxed('5'), 'whole' => $this->divided(ProfitDivision::WHOLE)])['whole'];
        $this->record($this->north, 'sales', '5000', '20000')->assertCreated();

        $worked = $this->worked();
        self::assertSame(['1200.000', '3000.000', '120.000'], [$this->amount($worked, Tax::DUE), $this->amount($worked, 'ZZ-N:'.Tax::TAXED_HERE), $this->amount($worked, 'ZZ-N:'.Tax::DUE)]);
        self::assertSame((int) $ofTheCountry->id, $worked->line('ZZ-N:'.Tax::TAXED_HERE)->ruleVersionId);

        // The south says of itself that it taxes the whole. Two rules that differ settle nothing.
        $open = $worked->line('ZZ-S:'.Tax::ACCOUNTING_PROFIT)->amount;
        self::assertSame(Unavailable::RULES_DO_NOT_SETTLE_IT, $open?->reason);
        self::assertStringContainsString('do not say the same', (string) $open->detail);
        self::assertNull($worked->figure('ZZ-S:'.Tax::DUE)->money());
        self::assertNotNull($south->id);
    }

    #[Test]
    public function a_place_that_taxes_the_whole_profit_says_so_by_its_rule(): void
    {
        $rule = $this->rules($this->north, ['standard' => $this->taxed('4'), 'whole' => $this->divided(ProfitDivision::WHOLE)])['whole'];
        $worked = $this->worked();

        self::assertSame(['12000.000', '480.000'], [$this->amount($worked, Tax::ACCOUNTING_PROFIT), $this->amount($worked, Tax::DUE)]);
        self::assertSame((int) $rule->id, $worked->line(Tax::ACCOUNTING_PROFIT)->ruleVersionId);
        self::assertNull($worked->line(Tax::TAXED_HERE));
    }

    #[Test]
    public function a_rule_that_changes_inside_the_period_leaves_the_part_open(): void
    {
        $this->rules($this->north, ['standard' => $this->taxed('4')]);
        // In the pack of another subject: what replaces it says nothing about the rate.
        $rule = $this->rules($this->north, ['divided' => $this->divided(ProfitDivision::SHARES, [
            'sales_parts' => 1, 'divided_when' => ProfitDivision::BEFORE_ADJUSTMENTS,
        ])], 'accounting_and_audit')['divided'];
        $this->record($this->north, 'sales', '9000', '20000')->assertCreated();
        self::assertSame('5400.000', $this->amount($this->worked(), Tax::TAXED_HERE));

        $this->supersedeApprovedRule($rule, ['tax' => TaxType::CORPORATE_INCOME, 'divided_by' => ProfitDivision::WHOLE], effectiveFrom: '2026-07-01');

        $open = $this->worked()->line(Tax::ACCOUNTING_PROFIT)->amount;
        self::assertSame(Unavailable::RULES_DO_NOT_SETTLE_IT, $open?->reason);
        self::assertStringContainsString('inside this period', (string) $open->detail);
    }

    #[Test]
    public function a_figure_is_corrected_with_a_reason_and_the_earlier_one_stays_on_record(): void
    {
        $this->rules($this->north, ['standard' => $this->taxed('4'), 'divided' => $this->divided(ProfitDivision::SHARES, [
            'sales_parts' => 1, 'divided_when' => ProfitDivision::BEFORE_ADJUSTMENTS,
        ])]);

        $first = (int) $this->record($this->north, 'sales', '9000', '20000')->assertCreated()->json('data.id');
        self::assertSame(['already_recorded'], $this->record($this->north, 'sales', '9500', '20000')->assertUnprocessable()->json('problems'));
        $this->record($this->north, 'sales', '9500', '20000', ['instead_of' => $first])->assertUnprocessable()->assertJsonValidationErrors('reason');

        $second = (int) $this->record($this->north, 'sales', '10000', '20000', ['instead_of' => $first, 'reason' => 'The first left out a month.'])->assertCreated()->json('data.id');
        self::assertSame(['no_longer_stands'], $this->record($this->north, 'sales', '1', '2', ['instead_of' => $first, 'reason' => 'Corrected once more.'])->assertUnprocessable()->json('problems'));
        self::assertSame('6000.000', $this->amount($this->worked(), Tax::TAXED_HERE));

        $earlier = LegalTaxPlaceFigure::query()->withoutGlobalScopes()->findOrFail($first);
        self::assertSame(['9000.000000', 'The first left out a month.', (int) $this->owner->id], [$earlier->here, $earlier->removal_reason, (int) $earlier->removed_by]);

        $url = '/api/v1/legal/tax-place-figures/';
        $this->actingAs($this->owner)->deleteJson($url.$first, ['reason' => 'It no longer stands.'])->assertStatus(409);
        $this->actingAs($this->owner)->deleteJson($url.$second, ['reason' => 'Recorded for another year.'])->assertNoContent();
        self::assertNull($this->worked()->figure(Tax::DUE)->money(), 'Without its figure the part is open again.');

        // The trail says who did what about which place, and never the figure.
        $trail = AuditLog::query()->where('action', 'like', 'legal.tax_place_figure_%')->orderBy('id')->get();
        self::assertSame(['legal.tax_place_figure_recorded', 'legal.tax_place_figure_corrected', 'legal.tax_place_figure_removed'], $trail->pluck('action')->all());
        self::assertStringNotContainsString('10000', (string) $trail->toJson());
    }

    #[Test]
    public function what_cannot_be_a_share_is_refused_before_anything_is_kept(): void
    {
        foreach ([
            'more_than_the_whole' => ['wages', '3', '2'], 'below_nought' => ['wages', '-3', '2'], 'needs_the_whole' => ['wages', '1', null],
            'the_whole_profit_is_in_the_books' => ['profit', '1', '2'], 'more_decimals_than_the_currency_has' => ['wages', '1.0001', '2'], 'people_to_two_places' => ['people', '1.005', '2'],
        ] as $problem => [$measure, $here, $everywhere]) {
            $refused = $this->record($this->north, $measure, $here, $everywhere)->assertUnprocessable();
            self::assertSame([$problem], $refused->json('problems'));
            self::assertNotSame('', trim((string) $refused->json('details.0.en')));
            self::assertNotSame('', trim((string) $refused->json('details.0.ar')));
        }

        self::assertSame(0, LegalTaxPlaceFigure::query()->withoutGlobalScopes()->count());

        $reader = $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::FINANCE_VIEW_PROFIT, Permissions::TAX_VIEW_EXPOSURE,
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::REPORTS_VIEW,
        ], [(int) $this->company->id]);
        $this->record($this->north, 'wages', '1', '2', by: $reader)->assertForbidden();
    }

    #[Test]
    public function the_page_of_the_adjustments_lists_each_place_with_what_is_still_missing(): void
    {
        $this->rules($this->north, ['standard' => $this->taxed('4'), 'divided' => $this->divided(ProfitDivision::SHARES, [
            'sales_parts' => 1, 'wages_parts' => 1, 'divided_when' => ProfitDivision::BEFORE_ADJUSTMENTS,
        ])]);
        $this->rules($this->south, ['standard' => $this->taxed('5')]);
        $this->record($this->north, 'sales', '9000', '20000')->assertCreated();

        $page = $this->actingAs($this->owner)->getJson('/api/v1/legal/entities/'.$this->entity->id.'/tax-adjustments?'.http_build_query([
            'company_id' => $this->company->id, 'from' => self::FROM, 'to' => self::TO,
        ]))->assertOk();
        [$north, $south] = $page->json('data.places');

        self::assertSame(['Northshire', true, null], [$north['name'], $north['is_open'], $north['why']]);
        self::assertStringContainsString('divided by sales (1 of 2), wages (1 of 2)', $north['rule']['says']['en']);
        self::assertSame([['sales', true, '9000.000', '20000.000'], ['wages', true, null, null]], array_map(
            static fn (array $figure): array => [$figure['measure'], $figure['asked'], $figure['here'], $figure['everywhere']], $north['figures'],
        ));
        self::assertSame(['Southshire', true, null, []], [$south['name'], $south['is_open'], $south['rule'], $south['figures']]);
        self::assertStringContainsString('No approved rule says how the profit is divided', $south['why']);
        self::assertSame(PlaceMeasure::ALL, array_column($page->json('data.measures'), 'code'));
    }

    /** A business in one place has no profit to divide, and is asked for nothing. */
    #[Test]
    public function a_business_in_one_place_is_asked_nothing(): void
    {
        LegalEntityEstablishment::query()->withoutGlobalScopes()->where('legal_entity_id', $this->entity->id)->delete();
        $this->rules($this->north, ['standard' => $this->taxed('4')]);

        $page = $this->actingAs($this->owner)->getJson('/api/v1/legal/entities/'.$this->entity->id.'/tax-adjustments?'.http_build_query([
            'company_id' => $this->company->id, 'from' => self::FROM, 'to' => self::TO,
        ]))->assertOk();

        self::assertSame([], $page->json('data.places'));
        self::assertSame('480.000', $this->amount($this->worked(), Tax::DUE));
    }

    /** What part of a supposed profit a place would tax is on no record, so a scenario has no tax for it. */
    #[Test]
    public function a_scenario_charges_no_tax_on_a_profit_a_rule_taxes_only_a_part_of(): void
    {
        $this->rules($this->north, ['standard' => $this->taxed('4')]);
        $plan = fn (): TestResponse => $this->actingAs($this->owner)->getJson('/api/v1/legal/simulations/'.$this->actingAs($this->owner)->postJson('/api/v1/legal/simulations', [
            'name' => 'Invented plan', 'scenario_type' => 'sales_growth', 'legal_definition' => ['as_of' => '2026-06-15', 'jurisdiction_ids' => [$this->north->id]],
            'range' => 'custom', 'start' => self::FROM, 'end' => self::TO, 'legal_entity_id' => $this->entity->id,
            'assumptions' => [['lever' => 'sales_volume', 'change_percent' => '10']],
        ])->assertCreated()->json('data.id').'/outcome')->assertOk();

        // Ten in a hundred more of 20,000 and of what it cost: a profit of 13,200, at four.
        self::assertSame('528.000', $plan()->json('data.tax.liability.value'));

        $this->rules($this->north, ['divided' => $this->divided(ProfitDivision::SHARES, ['sales_parts' => 1, 'divided_when' => ProfitDivision::BEFORE_ADJUSTMENTS])], 'accounting_and_audit');
        $liability = $plan()->json('data.tax.liability');
        self::assertSame([Metric::UNAVAILABLE, null, Unavailable::RULES_DO_NOT_SETTLE_IT], [$liability['state'], $liability['value'], $liability['reason']]);
        self::assertStringContainsString('only a part of the profit', $liability['detail']);
    }

    // ───────────────────────────────────── the invented world ─────────────────────────────────────

    private function worked(): TaxComputation
    {
        app(LegalEntityContext::class)->resolve($this->owner);

        return app(RuleWorkings::class)->of(Tax::KIND, Company::query()->findOrFail($this->company->id), self::FROM, self::TO);
    }

    private function amount(TaxComputation $worked, string $key): ?string
    {
        return $worked->line($key)?->amount?->money()?->toResponseString();
    }

    private function place(string $code, string $level, string $name, ?int $under = null, string $country = 'ZZ'): Jurisdiction
    {
        return Jurisdiction::query()->create([
            'code' => $code, 'level' => $level, 'country_code' => $country, 'parent_id' => $under,
            'name' => $name, 'name_ar' => $name, 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    /**
     * The rules of one place about its tax on a profit, approved together. A place has one pack for each subject.
     *
     * @param  array<string, array{0: string, 1: array<string, mixed>}>  $rules
     * @return array<string, LegalRuleVersion>
     */
    private function rules(Jurisdiction $place, array $rules, string $topic = 'corporate_tax'): array
    {
        $last = array_key_last($rules);
        $made = [];

        foreach ($rules as $name => [$kind, $outcome]) {
            $made[$name] = $this->approvedRule(
                $place, $kind, ['tax' => TaxType::CORPORATE_INCOME, ...$outcome], key: 'profit.'.$name,
                packCode: 'FIX.'.$place->code.'.'.$topic, topic: $topic, publish: $name === $last,
            );
        }

        return $made;
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function taxed(string $rate, ?string $basis = null): array
    {
        return [RuleOutcome::RATE, ['rate' => $rate, 'unit' => 'percent', ...($basis === null ? [] : ['basis' => $basis])]];
    }

    /**
     * @param  array<string, mixed>  $more
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function divided(string $way, array $more = []): array
    {
        return [RuleOutcome::PROFIT_DIVISION, ['divided_by' => $way, ...$more]];
    }

    /** @param  array<string, mixed>  $more */
    private function record(Jurisdiction $place, string $measure, string $here, ?string $everywhere, array $more = [], ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->owner)->postJson('/api/v1/legal/entities/'.$this->entity->id.'/tax-place-figures', [
            'company_id' => $this->company->id, 'period_from' => self::FROM, 'period_to' => self::TO, 'jurisdiction_id' => $place->id,
            'measure' => $measure, 'here' => $here, ...($everywhere === null ? [] : ['everywhere' => $everywhere]), 'basis' => 'Written for this test.', ...$more,
        ]);
    }

    private function adjust(Jurisdiction $place, string $amount): void
    {
        $this->actingAs($this->owner)->postJson('/api/v1/legal/entities/'.$this->entity->id.'/tax-adjustments', [
            'company_id' => $this->company->id, 'period_from' => self::FROM, 'period_to' => self::TO, 'jurisdiction_id' => $place->id,
            'direction' => 'added_back', 'name' => 'Invented fines', 'rule_key' => 'profit.fines', 'amount' => $amount, 'basis' => 'Written for this test.',
        ])->assertCreated();
    }

    private function officeIn(Jurisdiction $place): void
    {
        LegalEntityEstablishment::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $place->id, 'name' => 'Synthetic office '.$place->code,
            'kind' => 'branch', 'country_code' => $place->country_code, 'opened_on' => self::FROM,
        ]);
    }
}
