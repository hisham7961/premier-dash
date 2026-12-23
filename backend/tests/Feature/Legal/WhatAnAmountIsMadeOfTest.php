<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\Capabilities\CapabilitySwitches;
use App\Domain\Legal\Modules\Cost\LegalCostVocabulary;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Tower\MadeOf;
use App\Domain\Legal\Tower\References;
use App\Models\Company;
use App\Models\LegalCost;
use App\Models\LegalRisk;
use App\Models\LegalRiskEvidence;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsASale;
use Tests\Support\LinksALegalEntity;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\Support\WorksOutATax;
use Tests\Support\WritesDatedLegalRecords;
use Tests\TestCase;

/**
 * What an amount of the control tower opens on: the parts that were added, and the records behind them.
 *
 * One company on 15 December 2026, in a country whose one rule is an invented rate of 5 in a hundred.
 */
final class WhatAnAmountIsMadeOfTest extends TestCase
{
    use BuildsASale, LinksALegalEntity, RefreshDatabase, SupersedesAnApprovedRule, WorksOutATax, WritesDatedLegalRecords;

    /** Each amount, and what the tower calls a company's own part of it. A projection opens on what was spent. */
    private const ON_THE_TOWER = [
        'tax_recorded' => 'tax_recorded',
        'estimated_tax_liability' => 'tax_estimated',
        'penalties_imposed' => 'penalties_imposed',
        'potential_penalty_exposure' => 'penalties_possible',
        'legal_cost_incurred' => 'cost_incurred',
        'legal_cost_committed' => 'cost_committed',
        'legal_cost_forecast' => 'cost_incurred',
    ];

    private LegalRuleVersion $rule;

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-15 09:00:00');
        $this->openTheBooks();
        $this->rule = $this->vatRate('5');
        $this->reader = $this->readerWithout();
    }

    #[Test]
    public function the_parts_come_to_what_the_tower_shows_of_the_company(): void
    {
        $this->sold('200.000', '2026-11-10', tax: '10.000');
        $this->bought('40.000', [[null, '2.000']], '2026-11-12');
        $this->penalty('100.000', RiskVocabulary::ESTIMATED_FROM_A_RULE);
        $this->penalty('7.500', RiskVocabulary::ESTIMATED_FROM_A_RULE);
        $this->penalty('30.000', RiskVocabulary::IMPOSED);
        $this->cost('12.000', LegalCostVocabulary::INCURRED, '2026-06-01');
        $this->cost('3.250', LegalCostVocabulary::INCURRED, '2026-12-01');
        $this->cost('900.000', LegalCostVocabulary::INCURRED, '2024-01-01');
        $this->cost('40.000', LegalCostVocabulary::COMMITTED, '2027-02-01');

        $company = $this->actingAs($this->reader)->getJson('/api/v1/legal/control-tower')->assertOk()->json('data.companies.0');
        self::assertSame(array_keys(MadeOf::AMOUNTS), array_keys(self::ON_THE_TOWER));

        foreach (self::ON_THE_TOWER as $amount => $its) {
            $made = $this->behind($amount);
            self::assertNotNull($company[$its]['value'], $amount);
            self::assertSame($company[$its]['value'], $made['figure']['value'], $amount);

            // What was paid on purchases is taken off what was collected on sales. Everything else is added.
            $come = array_map(static fn (array $part): BigDecimal => BigDecimal::of($part['amount']['value']), $made['parts']);
            $total = $amount === 'tax_recorded' ? $come[0]->minus($come[1]) : array_reduce($come, static fn (BigDecimal $sum, BigDecimal $one): BigDecimal => $sum->plus($one), BigDecimal::zero());
            self::assertTrue($total->isEqualTo($company[$its]['value']), $amount.' comes to '.$total);
        }

        // Spent before the year the tower counts, so it is in neither the figure nor the list.
        self::assertSame(['2026-12-01', '2026-06-01'], array_column($this->behind('legal_cost_incurred')['parts'], 'on'));
        // The projection is not made of what was spent, and says so.
        self::assertNotNull($this->behind('legal_cost_forecast')['note']);
        self::assertNull($this->behind('legal_cost_incurred')['note']);
    }

    #[Test]
    public function a_part_names_the_records_it_rests_on_and_the_page_each_is_read_on(): void
    {
        $at = '?entity='.$this->entity->id;
        $duty = $this->duty($this->entity, $this->place, $this->rule, '2026-12-10');
        $paper = $this->paper($this->entity, null, ['title' => 'Letter of the authority']);
        $risk = $this->penalty('100.000', RiskVocabulary::ESTIMATED_FROM_A_RULE, [
            'jurisdiction_id' => $this->place->id, 'legal_obligation_id' => $duty->id, 'legal_rule_version_id' => $this->rule->id,
        ]);
        LegalRiskEvidence::query()->withoutLegalEntityScope()->create([
            'legal_risk_id' => $risk->id, 'legal_entity_id' => $this->entity->id, 'kind' => 'document', 'legal_document_id' => $paper->id,
            'reference' => 'FIXTURE-1', 'description' => 'Written by a fixture.', 'provenance' => 'observed', 'recorded_at' => now(),
        ]);
        $this->sold('200.000', '2026-11-10', tax: '10.000');
        $matter = $this->matter($this->entity);
        $this->cost('12.000', LegalCostVocabulary::INCURRED, '2026-12-01', ['legal_case_id' => $matter->id, 'legal_obligation_id' => $duty->id]);

        [$penalty] = $this->behind('potential_penalty_exposure')['parts'];
        self::assertSame([['risk', $risk->title, '/legal/risks/'.$risk->id.$at]], self::named($penalty['about']));
        self::assertSame(
            [[$this->place->name, '/legal/jurisdictions/'.$this->place->id], ['/legal/status/'.$duty->id.$at], ['Letter of the authority', '/legal/documents/'.$paper->id.$at], [$this->rule->rule->title, '/legal/rules/versions/'.$this->rule->id]],
            [
                self::firstOf($penalty, References::JURISDICTIONS), [self::firstOf($penalty, References::OBLIGATIONS)[1]],
                self::firstOf($penalty, References::EVIDENCE), self::firstOf($penalty, References::RULE_VERSIONS),
            ],
        );

        [$tax] = $this->behind('estimated_tax_liability')['parts'];
        self::assertSame('/legal/tax-position?period=2026-Q4&entity='.$this->entity->id, $tax['link']);
        self::assertSame((int) $this->rule->id, $tax['references'][References::RULE_VERSIONS]['rows'][0]['id']);
        self::assertSame([1, '/legal/tax-position/reconciliation?period=2026-Q4&entity='.$this->entity->id], [
            $tax['references'][References::TRANSACTIONS]['count'], $tax['references'][References::TRANSACTIONS]['link'],
        ]);

        [$cost] = $this->behind('legal_cost_incurred')['parts'];
        self::assertSame([['case', $matter->title, '/legal/cases/'.$matter->id.$at]], self::named($cost['about']));
        self::assertSame((int) $duty->id, $cost['references'][References::OBLIGATIONS]['rows'][0]['id']);
    }

    #[Test]
    public function several_penalties_of_which_one_applies_are_one_part_that_names_them_all(): void
    {
        $either = ['jurisdiction_id' => $this->place->id, 'penalty_exclusivity_group' => 'fixture'];
        $one = $this->penalty('10.000', RiskVocabulary::ESTIMATED_FROM_A_RULE, $either);
        $other = $this->penalty('50.000', RiskVocabulary::ESTIMATED_FROM_A_RULE, $either);

        $made = $this->behind('potential_penalty_exposure');

        self::assertCount(1, $made['parts']);
        self::assertSame(['range', '10.000', '50.000'], [$made['parts'][0]['amount']['state'], $made['parts'][0]['amount']['low'], $made['parts'][0]['amount']['high']]);
        self::assertSame([$made['figure']['low'], $made['figure']['high']], [$made['parts'][0]['amount']['low'], $made['parts'][0]['amount']['high']]);
        self::assertEqualsCanonicalizing([(int) $one->id, (int) $other->id], array_column($made['parts'][0]['about'], 'id'));
    }

    #[Test]
    public function an_amount_of_a_company_the_reader_was_not_given_is_an_address_nobody_has(): void
    {
        $elsewhere = $this->legalEntity(Company::query()->whereKeyNot($this->book->id)->firstOrFail(), ['functional_currency' => 'KWD']);
        $this->cost('77.125', LegalCostVocabulary::INCURRED, '2026-12-01', ['legal_entity_id' => $elsewhere->id]);

        foreach (array_keys(MadeOf::AMOUNTS) as $amount) {
            $this->actingAs($this->reader)->getJson('/api/v1/legal/entities/'.$elsewhere->id.'/amounts/'.$amount)->assertNotFound();
        }

        $this->actingAs($this->reader)->getJson('/api/v1/legal/entities/'.$this->entity->id.'/amounts/profit')->assertNotFound();
        self::assertSame([], $this->behind('legal_cost_incurred')['parts'], 'nor is it among those of the one they were given');
    }

    #[Test]
    public function an_amount_somebody_may_not_see_has_no_parts_and_a_name_they_may_not_see_is_not_given(): void
    {
        $this->sold('200.000', '2026-11-10', tax: '10.000');
        $this->penalty('123.450', RiskVocabulary::ESTIMATED_FROM_A_RULE);
        $matter = $this->matter($this->entity);
        $this->cost('67.890', LegalCostVocabulary::INCURRED, '2026-12-01', ['legal_case_id' => $matter->id]);

        foreach ([
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE => ['estimated_tax_liability', 'potential_penalty_exposure', 'legal_cost_incurred', 'legal_cost_forecast'],
            Permissions::FINANCE_VIEW_TAX => ['tax_recorded'],
        ] as $missing => $amounts) {
            foreach ($amounts as $amount) {
                $made = $this->behind($amount, $this->readerWithout($missing));
                self::assertSame([Unavailable::NOT_PERMITTED, null, []], [$made['figure']['reason'], $made['figure']['value'], $made['parts']], $amount);
            }
        }

        // The lines of the books are recorded tax, whoever may see what a rule makes of them.
        [$tax] = $this->behind('estimated_tax_liability', $this->readerWithout(Permissions::FINANCE_VIEW_TAX))['parts'];
        self::assertSame(References::withheld(), $tax['references'][References::TRANSACTIONS]);

        $reader = $this->readerWithout(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES);

        foreach (['potential_penalty_exposure', 'legal_cost_incurred'] as $amount) {
            $made = $this->behind($amount, $reader);
            self::assertSame([null, null], [$made['parts'][0]['about'][0]['title'], $made['parts'][0]['about'][0]['title_ar']], $amount);
            self::assertStringNotContainsString('Saffron', json_encode($made, JSON_THROW_ON_ERROR));
        }
    }

    #[Test]
    public function what_a_part_of_the_centre_that_is_off_keeps_is_not_opened_from_the_side(): void
    {
        $this->penalty('123.450', RiskVocabulary::ESTIMATED_FROM_A_RULE);
        app(CapabilitySwitches::class)->decide('risks', false, $this->reader);
        app(CapabilityStates::class)->forget();

        $made = $this->behind('potential_penalty_exposure');

        self::assertSame([null, 'risks', []], [$made['figure']['value'], $made['figure']['meta']['part_off'], $made['parts']]);
    }

    // -----------------------------------------------------------------------------------

    private function readerWithout(string ...$permissions): User
    {
        return $this->userWith(array_values(array_diff(array_keys(Permissions::catalogue()), $permissions)), [(int) $this->book->id]);
    }

    /** @return array<string, mixed> */
    private function behind(string $amount, ?User $reader = null): array
    {
        return $this->actingAs($reader ?? $this->reader)->getJson('/api/v1/legal/entities/'.$this->entity->id.'/amounts/'.$amount)->assertOk()->json('data');
    }

    /** @param  array<string, mixed>  $overrides */
    private function penalty(string $amount, string $basis, array $overrides = []): LegalRisk
    {
        return $this->risk($this->entity, null, $overrides + ['penalty_amount' => $amount, 'penalty_currency' => 'KWD', 'penalty_basis' => $basis]
            + ($basis === RiskVocabulary::IMPOSED ? ['determination' => 'established', 'attested_by' => $this->reader->id, 'attested_at' => now()] : []));
    }

    /** @param  array<string, mixed>  $overrides */
    private function cost(string $amount, string $state, string $on, array $overrides = []): LegalCost
    {
        return LegalCost::query()->withoutLegalEntityScope()->create($overrides + [
            'legal_entity_id' => $this->entity->id, 'category' => LegalCostVocabulary::ADVISOR_FEE, 'state' => $state,
            'amount' => $amount, 'currency' => 'KWD', ($state === LegalCostVocabulary::INCURRED ? 'incurred_on' : 'due_on') => $on,
            'period_start' => $on, 'period_end' => $on,
            'recorded_at' => now(), 'recorded_by' => $this->reader->id,
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{0: string, 1: ?string, 2: ?string}>
     */
    private static function named(array $rows): array
    {
        return array_map(static fn (array $row): array => [$row['kind'], $row['title'], $row['to']], $rows);
    }

    /**
     * @param  array<string, mixed>  $part
     * @return array{0: ?string, 1: ?string}
     */
    private static function firstOf(array $part, string $which): array
    {
        $row = $part['references'][$which]['rows'][0];

        return [$row['title'], $row['to']];
    }
}
