<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\ControlTower;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\NothingSoldBefore;
use Tests\TestCase;

/**
 * §4's figures, and the one sentence they exist to obey.
 *
 * **"No coverage means unknown, not 100% compliance."** Almost every test here is a way of asking
 * whether that still holds, because it is the claim the whole screen rests on and it fails silently:
 * a clean bill issued because nobody looked is indistinguishable from a real one, and it is wrong in
 * the reassuring direction — the direction nobody reports.
 *
 * The rest holds the other §4 rules: that a confirmed breach stays visible whatever the score says,
 * that every score publishes its denominator and what it excluded, that a partial score is badged as
 * partial rather than presented as the whole picture, and that an indicator the platform cannot yet
 * measure says so instead of returning a zero.
 */
final class ControlTowerTest extends TestCase
{
    use RefreshDatabase;

    // -----------------------------------------------------------------------------------
    // No coverage means unknown
    // -----------------------------------------------------------------------------------

    #[Test]
    public function with_no_coverage_the_score_is_unknown_and_emphatically_not_a_hundred_per_cent(): void
    {
        // An entity in a country nobody has researched. It owes nothing on record, and counting what
        // is on record would divide zero by zero or — worse — call it complete.
        $this->scopeWith($this->entityIn($this->jurisdiction('AE', covered: false)));

        $score = $this->figures()['compliance_score'];

        self::assertSame(Metric::UNAVAILABLE, $score->state);
        self::assertSame(Unavailable::NO_LEGAL_COVERAGE, $score->reason);
        self::assertNull($score->value, 'A score with no coverage behind it must carry no number at all.');
    }

    #[Test]
    public function a_hand_recorded_obligation_does_not_make_an_unresearched_country_covered(): void
    {
        // The subtle version of the same mistake. Somebody types an obligation in by hand, the
        // platform now has one obligation and one compliant answer, and a naive count reads 100%
        // compliance for a country with no published law at all.
        $entity = $this->entityIn($this->jurisdiction('AE', covered: false));
        $this->obligation($entity, ['compliance_status' => LegalObligation::COMPLIANT]);
        $this->scopeWith($entity);

        $score = $this->figures()['compliance_score'];

        self::assertSame(Metric::UNAVAILABLE, $score->state);
        self::assertSame(Unavailable::NO_LEGAL_COVERAGE, $score->reason);
    }

    #[Test]
    public function with_coverage_but_nothing_evaluated_the_score_says_which_of_the_two_it_is(): void
    {
        // Distinct from the above and actionable: the law IS in the platform and the nightly run has
        // not reached this entity. A reader can do something about one of these and not the other.
        $this->scopeWith($this->entityIn($this->jurisdiction('AE', covered: true)));

        $score = $this->figures()['compliance_score'];

        self::assertSame(Metric::UNAVAILABLE, $score->state);
        self::assertSame(Unavailable::NO_OBLIGATIONS_ON_RECORD, $score->reason);
        self::assertNotSame(Unavailable::NO_LEGAL_COVERAGE, $score->reason);
    }

    #[Test]
    public function a_reader_entitled_to_nothing_gets_unknown_rather_than_an_error_or_a_clean_bill(): void
    {
        $this->entityIn($this->jurisdiction('AE', covered: true));

        // No reader resolved at all: the scopes fail closed and every count is zero.
        app(CompanyContext::class)->resolve(null);
        app(LegalEntityContext::class)->resolve(null);

        $figures = $this->figures();

        self::assertSame(0, $figures['legal_entities_live']->value);
        self::assertSame(Metric::UNAVAILABLE, $figures['compliance_score']->state);
        self::assertSame(Unavailable::NO_LEGAL_COVERAGE, $figures['compliance_score']->reason);
    }

    // -----------------------------------------------------------------------------------
    // The score, when there is one
    // -----------------------------------------------------------------------------------

    #[Test]
    public function a_complete_score_is_exact_and_publishes_its_denominator(): void
    {
        $entity = $this->entityIn($this->jurisdiction('AE', covered: true));

        for ($i = 0; $i < 3; $i++) {
            $this->obligation($entity, ['compliance_status' => LegalObligation::COMPLIANT], $i);
        }

        $this->obligation($entity, ['compliance_status' => LegalObligation::PENDING], 3);
        $this->scopeWith($entity);

        $score = $this->figures()['compliance_score'];

        self::assertSame(Metric::OK, $score->state, 'Nothing was excluded, so this is the whole picture.');
        self::assertSame('75.00', (string) $score->value);
        self::assertSame(3, $score->meta['numerator']);
        self::assertSame(4, $score->meta['denominator']);
        // A denominator is published by saying what it counted, to a reader of either language.
        self::assertSame('duties with accepted evidence that they were met', $score->meta['numerator_is']);
        self::assertSame('التزامات عليها دليل مقبول بالوفاء بها', $score->meta['numerator_is_ar']);
        self::assertStringContainsString('duties that apply', $score->meta['denominator_is']);
        self::assertStringContainsString('الالتزامات المنطبقة', $score->meta['denominator_is_ar']);
        self::assertSame(0, $score->meta['excluded_applicability_unknown']);
    }

    #[Test]
    public function an_undecided_applicability_makes_the_score_an_estimate_rather_than_a_fact(): void
    {
        // The denominator is incomplete, so the figure is real but partial. `estimated` is what every
        // client badges, which is the whole reason for not calling it `ok`.
        $entity = $this->entityIn($this->jurisdiction('AE', covered: true));
        $this->obligation($entity, ['compliance_status' => LegalObligation::COMPLIANT], 0);
        $this->obligation($entity, [
            'applicability' => 'unknown',
            'compliance_status' => LegalObligation::UNKNOWN,
        ], 1);
        $this->scopeWith($entity);

        $score = $this->figures()['compliance_score'];

        self::assertSame(Metric::ESTIMATED, $score->state);
        self::assertSame('100.00', (string) $score->value);
        self::assertSame(1, $score->meta['denominator']);
        self::assertSame(1, $score->meta['excluded_applicability_unknown']);
        self::assertStringContainsString('could not be decided', (string) $score->basis);
        self::assertNotNull($score->basisAr, 'Arabic is the default language, not a translation layer.');
    }

    #[Test]
    public function partial_coverage_makes_the_score_an_estimate_and_names_what_it_left_out(): void
    {
        $covered = $this->entityIn($this->jurisdiction('AE', covered: true));
        $this->entityIn($this->jurisdiction('KW', covered: false), 'Second Entity');
        $this->obligation($covered, ['compliance_status' => LegalObligation::COMPLIANT]);

        $this->scopeWithAll();

        $score = $this->figures()['compliance_score'];

        self::assertSame(Metric::ESTIMATED, $score->state);
        self::assertSame(1, $score->meta['jurisdictions_without_a_pack']);
        self::assertSame(1, $score->meta['jurisdictions_covered']);
        self::assertSame('One place in scope has no approved rules, so nothing owed there is counted.', $score->basis);
        self::assertSame('مكان واحد ضمن النطاق بلا قواعد معتمدة، فلا يُحسب شيء مما قد يستحق فيه.', $score->basisAr);
    }

    #[Test]
    public function the_score_is_one_ratio_and_not_a_blend_of_weighted_sub_scores(): void
    {
        // §4: "Do not average opaque scores." A weighted blend is the shortest road to one, so there
        // are no weights to publish — and the absence is asserted rather than assumed, because a
        // later hand would otherwise add one and nothing would notice.
        $entity = $this->entityIn($this->jurisdiction('AE', covered: true));
        $this->obligation($entity, ['compliance_status' => LegalObligation::COMPLIANT]);
        $this->scopeWith($entity);

        $meta = $this->figures()['compliance_score']->meta;

        self::assertArrayNotHasKey('weights', $meta);
        self::assertArrayNotHasKey('weighted', $meta);
        self::assertArrayHasKey('numerator', $meta);
        self::assertArrayHasKey('denominator', $meta);
    }

    // -----------------------------------------------------------------------------------
    // A breach stays visible
    // -----------------------------------------------------------------------------------

    #[Test]
    public function a_confirmed_breach_stays_visible_whatever_the_score_says(): void
    {
        // §4: "a critical confirmed violation must remain visible regardless of score." Nine
        // compliant obligations and one breach is a 90% score, which reads as healthy. The breach is
        // its own figure, with the ids to reach it.
        $entity = $this->entityIn($this->jurisdiction('AE', covered: true));

        for ($i = 0; $i < 9; $i++) {
            $this->obligation($entity, ['compliance_status' => LegalObligation::COMPLIANT], $i);
        }

        $breach = $this->obligation($entity, ['compliance_status' => LegalObligation::NON_COMPLIANT], 9);
        $this->scopeWith($entity);

        $figures = $this->figures();

        self::assertSame('90.00', (string) $figures['compliance_score']->value);
        self::assertSame(1, $figures['obligations_in_breach']->value);
        self::assertSame([(int) $breach->id], $figures['obligations_in_breach']->meta['obligation_ids']);
        self::assertTrue($figures['obligations_in_breach']->meta['stays_visible']);
        self::assertSame(
            1,
            $figures['compliance_score']->meta['obligations_in_breach'],
            'And the score itself carries the breach count, so a reader of the number alone still sees it.',
        );
    }

    #[Test]
    public function a_ninety_eight_percent_score_still_returns_its_one_critical_confirmed_breach(): void
    {
        $entity = $this->entityIn($this->jurisdiction('AE', covered: true));

        for ($i = 0; $i < 49; $i++) {
            $this->obligation($entity, ['compliance_status' => LegalObligation::COMPLIANT], $i);
        }

        $breach = $this->obligation($entity, ['compliance_status' => LegalObligation::NON_COMPLIANT], 49);
        $this->scopeWith($entity);

        $answer = app(ControlTower::class)->figures();

        self::assertSame('98.00', (string) $answer['figures']['compliance_score']->value);
        self::assertSame(1, $answer['confirmed_critical']['count']);
        self::assertSame((int) $breach->id, $answer['confirmed_critical']['items'][0]['id']);
        self::assertSame('obligation', $answer['confirmed_critical']['items'][0]['kind']);

        // Ahead of the score in the answer itself, and on the way out of the route that serves it.
        $keys = array_keys($answer);
        self::assertLessThan(
            array_search('figures', $keys, true),
            array_search('confirmed_critical', $keys, true),
        );

        $reader = $this->userWith([Permissions::LEGAL_VIEW], [
            (int) LegalEntityCompany::query()->withoutLegalEntityScope()->where('legal_entity_id', $entity->id)->value('company_id'),
        ]);
        $this->actingAs($reader)->getJson('/api/v1/legal/control-tower')
            ->assertOk()
            ->assertJsonPath('data.confirmed_critical.count', 1)
            ->assertJsonPath('data.confirmed_critical.items.0.id', (int) $breach->id);
    }

    #[Test]
    public function no_confirmed_finding_is_said_and_not_left_out(): void
    {
        $entity = $this->entityIn($this->jurisdiction('AE', covered: true));
        $this->obligation($entity, ['compliance_status' => LegalObligation::COMPLIANT]);
        $this->scopeWith($entity);

        $answer = app(ControlTower::class)->figures();

        self::assertSame(0, $answer['confirmed_critical']['count']);
        self::assertSame([], $answer['confirmed_critical']['items']);
        self::assertNotSame('', $answer['confirmed_critical']['what_it_is']['ar']);
    }

    #[Test]
    public function no_compliance_score_is_published_without_its_denominator_and_unknown_count(): void
    {
        $entity = $this->entityIn($this->jurisdiction('AE', covered: true));
        $this->obligation($entity, ['compliance_status' => LegalObligation::COMPLIANT], 0);
        $this->obligation($entity, ['applicability' => 'unknown', 'compliance_status' => LegalObligation::UNKNOWN], 1);
        $this->obligation($entity, ['applicability' => 'no', 'compliance_status' => LegalObligation::NOT_APPLICABLE], 2);
        $this->scopeWith($entity);

        $figures = $this->figures();
        $meta = $figures['compliance_score']->meta;

        foreach (['numerator', 'denominator', 'numerator_is', 'numerator_is_ar', 'denominator_is', 'denominator_is_ar', 'compliance_unknown', 'uncovered'] as $key) {
            self::assertArrayHasKey($key, $meta);
        }

        self::assertSame(1, $meta['compliance_unknown']);
        // One duty that does not apply is one, although both of its columns say so.
        self::assertSame(1, $meta['excluded_not_applicable']);
        self::assertSame(1, $figures['obligations_not_applicable']->value);

        // Everything a reader needs to judge the share, in one block and in both languages. No weights,
        // and that is said rather than left out.
        self::assertSame(
            ['weights', 'denominator', 'coverage', 'exclusions', 'unknown_count', 'how_this_was_measured'],
            array_keys($meta['method']),
        );
        self::assertNull($meta['method']['weights']);
        self::assertSame(1, $meta['method']['exclusions']['could_not_be_decided']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $meta['method']['how_this_was_measured']['ar']);

        // And where there is no score at all, what is unknown is still counted.
        LegalObligation::query()->withoutLegalEntityScope()->where('applicability', 'yes')->each(
            fn (LegalObligation $row) => $row->forceFill([
                'compliance_status' => LegalObligation::UNKNOWN, 'applicability' => 'unknown',
            ])->save(),
        );
        $none = $this->figures()['compliance_score'];

        self::assertSame(Metric::UNAVAILABLE, $none->state);
        self::assertSame(2, $none->meta['compliance_unknown']);
        self::assertSame(2, $none->meta['method']['unknown_count']);
    }

    #[Test]
    public function a_risk_is_not_counted_as_a_breach(): void
    {
        // §9: "distinguish actual breach from possible risk". Conflating them turns every approaching
        // deadline into a violation, and a screen that cries wolf is a screen nobody reads.
        $entity = $this->entityIn($this->jurisdiction('AE', covered: true));
        $this->obligation($entity, ['compliance_status' => LegalObligation::AT_RISK]);
        $this->scopeWith($entity);

        $figures = $this->figures();

        self::assertSame(0, $figures['obligations_in_breach']->value);
        self::assertSame(1, $figures['obligations_at_risk']->value);
    }

    // -----------------------------------------------------------------------------------
    // Deadlines
    // -----------------------------------------------------------------------------------

    #[Test]
    public function overdue_counts_only_what_is_applicable_dated_past_and_unmet(): void
    {
        $entity = $this->entityIn($this->jurisdiction('AE', covered: true));

        $late = $this->obligation($entity, ['due_on' => '2026-01-31'], 0);
        $this->obligation($entity, ['due_on' => '2026-01-31', 'compliance_status' => LegalObligation::COMPLIANT], 1);
        $this->obligation($entity, ['due_on' => now()->addMonths(6)->toDateString()], 2);
        $this->obligation($entity, ['due_on' => '2026-01-31', 'applicability' => 'unknown',
            'compliance_status' => LegalObligation::UNKNOWN], 3);
        $this->obligation($entity, [], 4);

        $this->scopeWith($entity);

        $overdue = $this->figures(ControlTower::DUE_SOON_DAYS)['obligations_overdue'];

        self::assertSame(1, $overdue->value, 'Only the applicable, dated, past and unmet one.');
        self::assertSame([(int) $late->id], $overdue->meta['obligation_ids']);
        self::assertSame(
            'applicable, dated, past its date, and not compliant',
            $overdue->meta['definition'],
            'The definition travels with the figure, so nobody has to guess what it counted.',
        );
    }

    #[Test]
    public function an_obligation_with_no_deadline_is_neither_overdue_nor_due_soon(): void
    {
        // A missing date is not a date in the past. This is the same rule as a missing figure not
        // being a zero, applied to the calendar.
        $entity = $this->entityIn($this->jurisdiction('AE', covered: true));
        $this->obligation($entity, ['due_on' => null]);
        $this->scopeWith($entity);

        $figures = $this->figures();

        self::assertSame(0, $figures['obligations_overdue']->value);
        self::assertSame(0, $figures['obligations_due_soon']->value);
        self::assertSame(1, $figures['obligations_applicable']->value, 'It is still counted as owed.');
    }

    // -----------------------------------------------------------------------------------
    // What is not measured, and what is not permitted
    // -----------------------------------------------------------------------------------

    #[Test]
    public function a_figure_with_nothing_behind_it_says_so_rather_than_returning_zero(): void
    {
        $this->scopeWith($this->entityIn($this->jurisdiction('AE', covered: true)));

        $figures = $this->figures();

        // Each for the reason of the engine that owns it: no approved rate, no priced risk, no cost,
        // and no case, close or dated duty on any register.
        foreach ([
            'estimated_tax_liability' => Unavailable::NO_RATE_RULE_IN_FORCE,
            'potential_penalty_exposure' => Unavailable::NOT_YET_MEASURED,
            'legal_cost_forecast' => Unavailable::NOT_YET_MEASURED,
            'cases_open' => Unavailable::NOBODY_RECORDED_IT,
            'audit_readiness' => Unavailable::NOBODY_RECORDED_IT,
            'legal_health' => Unavailable::NOBODY_RECORDED_IT,
        ] as $name => $reason) {
            self::assertSame(Metric::UNAVAILABLE, $figures[$name]->state, "{$name} must not read as a number");
            self::assertSame($reason, $figures[$name]->reason, $name);
            self::assertNull($figures[$name]->value, "{$name} must carry no value at all, not a zero");
            self::assertNotNull($figures[$name]->detail, "{$name} must say why");
            self::assertNotNull($figures[$name]->detailAr);
        }
    }

    #[Test]
    public function the_money_figures_are_withheld_by_name_without_the_exposure_permission(): void
    {
        // §4's three money indicators are behind `legal.view_financial_exposure`, whose own docblock
        // promises they are "withheld by name". Withheld, not omitted: a figure that vanishes from
        // the response reads as a figure that is zero.
        $this->scopeWith($this->entityIn($this->jurisdiction('AE', covered: true)));

        $figures = app(ControlTower::class)->figures(null, maySeeFinancialExposure: false)['figures'];

        foreach (['estimated_tax_liability', 'potential_penalty_exposure', 'legal_cost_forecast'] as $name) {
            self::assertArrayHasKey($name, $figures, "{$name} must still be present");
            self::assertSame(Unavailable::NOT_PERMITTED, $figures[$name]->reason);
        }

        self::assertSame(
            Unavailable::NOBODY_RECORDED_IT,
            $figures['cases_open']->reason,
            'Cases are not one of §4\'s money figures, so the permission does not reach them.',
        );
    }

    #[Test]
    public function the_permission_answer_wins_over_the_measurement_state(): void
    {
        // So that the reason a reader sees says nothing about what is there. Whether an amount could
        // be worked out is itself not theirs to know.
        $this->scopeWith($this->entityIn($this->jurisdiction('AE', covered: true)));

        $withheld = app(ControlTower::class)->figures(null, maySeeFinancialExposure: false)['figures'];
        $granted = app(ControlTower::class)->figures(null, maySeeFinancialExposure: true)['figures'];

        self::assertSame(Unavailable::NOT_PERMITTED, $withheld['estimated_tax_liability']->reason);
        self::assertSame(Unavailable::NO_RATE_RULE_IN_FORCE, $granted['estimated_tax_liability']->reason);
    }

    // -----------------------------------------------------------------------------------
    // Coverage and scope
    // -----------------------------------------------------------------------------------

    #[Test]
    public function coverage_is_a_ratio_of_the_jurisdictions_in_scope_and_not_of_every_country_known(): void
    {
        // A country nobody in this scope operates in is not this reader's coverage gap. Counting it
        // would make every owner's figure depend on how many countries the platform happens to know.
        $this->jurisdiction('US', covered: false);
        $this->jurisdiction('SA', covered: false);

        $entity = $this->entityIn($this->jurisdiction('AE', covered: true));
        $this->scopeWith($entity);

        $coverage = $this->figures()['coverage'];

        self::assertSame(Metric::OK, $coverage->state);
        self::assertSame('100.00', (string) $coverage->value);
        self::assertSame(1, $coverage->meta['denominator'], 'One jurisdiction is in scope, not three.');
    }

    #[Test]
    public function the_uncovered_jurisdictions_are_named_so_a_reader_can_act_on_them(): void
    {
        $this->entityIn($this->jurisdiction('KW', covered: false));
        $this->scopeWithAll();

        $scope = app(ControlTower::class)->figures()['scope'];

        self::assertSame(1, $scope['jurisdictions']);
        self::assertSame(0, $scope['jurisdictions_covered']);
        self::assertCount(1, $scope['jurisdictions_without_a_pack']);
        self::assertSame('KW', $scope['jurisdictions_without_a_pack'][0]['code']);
        self::assertNotSame(
            '',
            $scope['jurisdictions_without_a_pack'][0]['name_ar'],
            'Named in both languages, because the gap is read on an Arabic screen too.',
        );
    }

    #[Test]
    public function another_companys_obligations_are_not_in_this_readers_figures(): void
    {
        [$connection, $first, $second] = $this->seedCompanies();
        unset($connection);

        $mine = $this->linkedEntity($first, 'Mine', $this->jurisdiction('AE', covered: true));
        $theirs = $this->linkedEntity($second, 'Theirs', $this->jurisdiction('AE', covered: true));

        $this->obligation($mine, ['compliance_status' => LegalObligation::COMPLIANT], 0);
        $this->obligation($theirs, ['compliance_status' => LegalObligation::NON_COMPLIANT], 1);

        $reader = $this->userWith([], [(int) $first->id]);
        app(CompanyContext::class)->resolve($reader, [(int) $first->id]);
        app(LegalEntityContext::class)->resolve($reader);

        $figures = $this->figures();

        self::assertSame(1, $figures['obligations_on_record']->value);
        self::assertSame(0, $figures['obligations_in_breach']->value, 'Their breach is not this reader\'s.');
        self::assertSame('100.00', (string) $figures['compliance_score']->value);
    }

    // -----------------------------------------------------------------------------------
    // The route that serves them
    // -----------------------------------------------------------------------------------

    #[Test]
    public function the_route_answers_every_figure_with_its_state_and_the_coverage_sentence(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $this->linkedEntity($company, 'Mine', $this->jurisdiction('AE', covered: false));

        $reader = $this->userWith([Permissions::LEGAL_VIEW], [(int) $company->id]);

        $body = $this->actingAs($reader)->getJson('/api/v1/legal/control-tower')->assertOk()->json();

        self::assertSame(Metric::UNAVAILABLE, $body['data']['figures']['compliance_score']['state']);
        self::assertSame(
            Unavailable::NO_LEGAL_COVERAGE,
            $body['data']['figures']['compliance_score']['reason'],
        );

        // §4: publish the coverage. On the screen, not only in the tracker.
        self::assertStringContainsString('not counted as compliant', (string) $body['meta']['coverage_note']);
        self::assertNotSame('', (string) $body['meta']['score_note']);
        self::assertSame(ControlTower::DUE_SOON_DAYS, $body['meta']['due_soon_days']);
        self::assertArrayHasKey('jurisdictions_without_a_pack', $body['data']['scope']);
    }

    #[Test]
    public function the_route_withholds_the_money_figures_by_name_from_a_reader_without_the_key(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $this->linkedEntity($company, 'Mine', $this->jurisdiction('AE', covered: true));

        $without = $this->userWith([Permissions::LEGAL_VIEW], [(int) $company->id]);
        $with = $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE],
            [(int) $company->id],
        );

        $withheld = $this->actingAs($without)->getJson('/api/v1/legal/control-tower')
            ->assertOk()->json('data.figures');
        $granted = $this->actingAs($with)->getJson('/api/v1/legal/control-tower')
            ->assertOk()->json('data.figures');

        self::assertSame(Unavailable::NOT_PERMITTED, $withheld['estimated_tax_liability']['reason']);
        self::assertSame(Unavailable::NO_RATE_RULE_IN_FORCE, $granted['estimated_tax_liability']['reason']);
        self::assertArrayHasKey(
            'potential_penalty_exposure',
            $withheld,
            'Withheld by name. A figure that vanishes from the response reads as a figure that is zero.',
        );
    }

    #[Test]
    public function the_route_is_closed_to_a_reader_without_legal_view(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();

        $this->actingAs($this->userWith([], [(int) $company->id]))
            ->getJson('/api/v1/legal/control-tower')
            ->assertForbidden();
    }

    #[Test]
    public function a_figure_that_carries_a_list_of_ids_says_the_list_is_capped(): void
    {
        // The count is exact and the list beside it is not. A client holding fifty ids under a
        // count of four hundred should not have to infer the cap by comparing the two — and for
        // one release it had to, because `breaches()` published the cap and `overdue()` did not.
        $this->scopeWith($this->entityIn($this->jurisdiction('AE', covered: true)));

        $figures = $this->figures();
        $carryIds = [];

        foreach ($figures as $name => $metric) {
            if (array_key_exists('obligation_ids', $metric->meta)) {
                $carryIds[] = $name;
                self::assertSame(
                    ControlTower::LINK_LIMIT,
                    $metric->meta['ids_are_capped_at'] ?? null,
                    "{$name} hands back a list of ids without saying what caps it",
                );
            }
        }

        self::assertNotSame([], $carryIds, 'no figure carries a list of ids — this guard is vacuous');
    }

    // -----------------------------------------------------------------------------------
    // Fixture
    // -----------------------------------------------------------------------------------

    /** @return array<string, Metric> */
    private function figures(?int $unusedDays = null): array
    {
        unset($unusedDays);

        return app(ControlTower::class)->figures()['figures'];
    }

    private function jurisdiction(string $code, bool $covered): Jurisdiction
    {
        /** @var Jurisdiction $jurisdiction */
        $jurisdiction = Jurisdiction::query()->firstOrCreate(
            ['code' => $code],
            [
                'level' => 'country',
                'country_code' => $code,
                'name' => $code.' Country',
                'name_ar' => 'دولة '.$code,
                'timezone' => 'Asia/Dubai',
                // Written directly rather than through `CountryPackRegistry::refreshCoverage()`: this
                // file is about what the figures do with a coverage status, not about how one is
                // derived. `CoverageIsDerivedTest` holds the derivation.
                'coverage_status' => $covered ? 'active' : Jurisdiction::COVERAGE_UNKNOWN,
            ],
        );

        if ($jurisdiction->coverage_status !== ($covered ? 'active' : Jurisdiction::COVERAGE_UNKNOWN)) {
            $jurisdiction->forceFill(['coverage_status' => $covered ? 'active' : Jurisdiction::COVERAGE_UNKNOWN])->save();
        }

        return $jurisdiction;
    }

    private function entityIn(Jurisdiction $jurisdiction, string $name = 'Premier Holding'): LegalEntity
    {
        [$connection, $company] = $this->seedCompanies();
        unset($connection);

        return $this->linkedEntity($company, $name, $jurisdiction);
    }

    private function linkedEntity(Company $company, string $name, Jurisdiction $jurisdiction): LegalEntity
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => $name,
            'country_code' => (string) $jurisdiction->country_code,
            'jurisdiction_id' => $jurisdiction->id,
        ]);

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'company_id' => $company->id,
            'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED,
            'verified_by' => $this->userWith([], [], true)->id,
            'verified_at' => now(),
        ]);
        NothingSoldBefore::of((int) $entity->id);

        return $entity;
    }

    /**
     * One obligation, with whatever the database insists must come with it.
     *
     * A `compliant` status is written **after** a piece of evidence exists, because M3a's
     * `premier_obligation_compliance_needs_evidence` trigger refuses it otherwise — "a compliant
     * status with no evidence is a claim this platform cannot support". Writing the status first and
     * the evidence second is not a workaround for the trigger; it is the order the trigger describes,
     * and a fixture that bypassed it would be testing a state the platform cannot reach.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function obligation(LegalEntity $entity, array $overrides = [], int $nonce = 0): LegalObligation
    {
        if (($overrides['due_on'] ?? null) !== null) {
            $overrides['due_timezone'] ??= 'Asia/Dubai';
            $overrides['due_rule_version_id'] ??= $this->aRuleVersion($entity);
        }

        $wantsCompliant = ($overrides['compliance_status'] ?? null) === LegalObligation::COMPLIANT;

        if ($wantsCompliant) {
            $overrides['compliance_status'] = LegalObligation::PENDING;
        }

        /** @var LegalObligation $obligation */
        $obligation = LegalObligation::query()->withoutLegalEntityScope()->create($overrides + [
            'legal_entity_id' => $entity->id,
            'jurisdiction_id' => $entity->jurisdiction_id,
            'obligation_key' => 'value_added_tax:vat.return',
            'topic' => 'value_added_tax',
            'recurrence' => 'periodic',
            'period_key' => '2026-Q'.(1 + ($nonce % 4)).'-'.$nonce,
            'period_start' => '2026-10-01',
            'period_end' => '2026-12-31',
            'trigger_key' => '',
            'origin' => LegalObligation::MANUAL,
            'manual_provenance' => 'Recorded by hand for a Control Tower test.',
            'applicability' => 'yes',
            'applicability_reason' => [],
            'compliance_status' => LegalObligation::PENDING,
            'lifecycle_state' => LegalObligation::DRAFT,
            'determined_at' => now(),
        ]);

        if ($wantsCompliant) {
            LegalObligationEvidence::query()->withoutLegalEntityScope()->create([
                'legal_obligation_id' => $obligation->id,
                'legal_entity_id' => $entity->id,
                'kind' => LegalObligationEvidence::FILING_RECEIPT,
                'reference' => 'TOWER-'.$obligation->id,
                'description' => 'Recorded so the compliance trigger is satisfied honestly.',
                'occurred_on' => '2026-12-01',
                'recorded_at' => now(),
                'recorded_by' => $this->userWith([], [], true)->id,
                // Recorded evidence is a claim. The trigger counts what somebody accepted.
                'review_state' => LegalObligationEvidence::ACCEPTED,
                'reviewed_at' => now(),
            ]);

            $obligation->forceFill(['compliance_status' => LegalObligation::COMPLIANT])->save();
        }

        return $obligation->fresh() ?? $obligation;
    }

    private function aRuleVersion(LegalEntity $entity): int
    {
        // A counter rather than the jurisdiction id: a pack's identity is
        // `(jurisdiction, topic, test_only)` and its code is unique, so a test wanting several dated
        // obligations in one country needs several packs — each on a different real topic, because
        // `country_packs_topic_known` holds a closed vocabulary and a fixture may not invent one.
        static $nth = -1;
        $nth++;

        $topics = ['value_added_tax', 'corporate_tax', 'withholding_tax', 'payroll_and_social',
            'licensing', 'employment', 'governance_and_filings', 'accounting_and_audit'];

        $packId = DB::table('country_packs')->insertGetId([
            'jurisdiction_id' => $entity->jurisdiction_id,
            'topic' => $topics[$nth % count($topics)],
            'code' => 'pack.'.$entity->jurisdiction_id.'.'.$nth,
            'title' => 'Value added tax',
            'title_ar' => 'ضريبة القيمة المضافة',
            'test_only' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $packVersionId = DB::table('country_pack_versions')->insertGetId([
            'country_pack_id' => $packId,
            'version_label' => '2026.01',
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ruleId = DB::table('legal_rules')->insertGetId([
            'country_pack_id' => $packId,
            'key' => 'vat.return.due',
            'kind' => 'due_date',
            'title' => 'When the return is due',
            'title_ar' => 'موعد استحقاق الإقرار',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (int) DB::table('legal_rule_versions')->insertGetId([
            'legal_rule_id' => $ruleId,
            'country_pack_version_id' => $packVersionId,
            'version_label' => '2026.01',
            'status' => 'draft',
            'expression' => json_encode(['always' => true]),
            'expression_digest' => hash('sha256', 'tower-fixture-'.$packId.'-'.$nth),
            'inputs' => json_encode([]),
            'outcome' => json_encode(['anchor' => 'period_end', 'offset_days' => 28]),
            'provenance' => 'human',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function scopeWith(LegalEntity $entity): void
    {
        $companyId = (int) LegalEntityCompany::query()->withoutLegalEntityScope()
            ->where('legal_entity_id', $entity->id)->value('company_id');

        $reader = $this->userWith([], [$companyId]);
        app(CompanyContext::class)->resolve($reader, [$companyId]);
        app(LegalEntityContext::class)->resolve($reader);
    }

    /** A reader holding every company, for the tests about more than one jurisdiction. */
    private function scopeWithAll(): void
    {
        $ids = Company::query()->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        /** @var User $reader */
        $reader = $this->userWith([], $ids);
        app(CompanyContext::class)->resolve($reader, $ids);
        app(LegalEntityContext::class)->resolve($reader);
    }
}
