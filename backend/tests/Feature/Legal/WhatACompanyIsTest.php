<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\LegalRegistrationKind;
use App\Domain\Legal\LegalRuleRegistry;
use App\Domain\Legal\Obligations\DutiesOfThen;
use App\Domain\Legal\Obligations\EntityVerdict;
use App\Domain\Legal\Obligations\FactEvidence;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Domain\Legal\Packs\NextVersion;
use App\Domain\Legal\Rules\EntityAttribute;
use App\Domain\Legal\Rules\FirstPeriod;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Status\EvaluationReplay;
use App\Domain\Legal\Status\StatusView;
use App\Jobs\ReevaluateLegalEntity;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityFact;
use App\Models\LegalEntityRegistration;
use App\Models\LegalObligation;
use App\Models\LegalObligationContribution;
use App\Models\LegalObligationEvaluation;
use App\Models\LegalRuleVersion;
use App\Models\User;
use App\Providers\Legal\CompanyTaxChanges;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * What a rule may ask of the company itself, and the return that begins with a registration.
 *
 * The form, the registrations, the places and the rules are invented.
 */
final class WhatACompanyIsTest extends TestCase
{
    use BuildsAnApprovedRule;
    use RecordsALegalEntity;
    use RefreshDatabase;

    private const REGISTERED = [
        'type' => RuleInputs::BOOLEAN, 'source' => RuleInputs::FROM_ENTITY,
        'entity_key' => EntityAttribute::IS_REGISTERED, 'registration' => 'vat', 'where' => EntityAttribute::HERE,
    ];

    /** All that is said where a tax registration on record leaves an answer open. */
    private const NOT_SETTLED = 'its_tax_registrations_do_not_settle_it';

    private const FORM = ['type' => RuleInputs::STRING, 'source' => RuleInputs::FROM_ENTITY, 'entity_key' => EntityAttribute::LEGAL_FORM];

    private const AGE = ['type' => RuleInputs::INTEGER, 'source' => RuleInputs::FROM_ENTITY, 'entity_key' => EntityAttribute::MONTHS_SINCE_FORMATION];

    private const BRANCHES = ['type' => RuleInputs::INTEGER, 'source' => RuleInputs::FROM_ENTITY, 'entity_key' => EntityAttribute::BRANCHES, 'where' => EntityAttribute::HERE];

    private LegalEntity $entity;

    private Jurisdiction $emirates;

    private Jurisdiction $dubai;

    private Jurisdiction $kuwait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-22 09:00:00');
        $this->seedPermissions();
        $this->emirates = $this->placeOnTheMap('AE');
        $this->dubai = $this->placeOnTheMap('AE-DU', 'AE', 'emirate', $this->emirates);
        $this->kuwait = $this->placeOnTheMap('KW', 'KW');
        $this->entity = $this->entityOf(null, ['jurisdiction_id' => $this->emirates->id, 'formation_date' => '2024-02-10']);
    }

    #[Test]
    public function one_registration_on_record_is_a_yes_and_none_on_record_is_not_a_no(): void
    {
        self::assertSame([[], ['asked' => 'nobody_recorded_it']], $this->asked(self::REGISTERED, $this->emirates));

        $this->registeredIn($this->kuwait);
        self::assertSame([[], ['asked' => self::NOT_SETTLED]], $this->asked(self::REGISTERED, $this->emirates));

        // Somebody says that there is none, and that answers.
        $this->saidToHaveNone('2026-01-01');
        self::assertSame([['asked' => false], []], $this->asked(self::REGISTERED, $this->emirates));
        self::assertSame([['asked' => false], []], $this->asked(self::REGISTERED, $this->dubai));

        // Until one is on record, which leaves open what it means for one part of the country.
        $here = $this->registeredIn($this->emirates, ['effective_from' => '2026-05-15']);
        self::assertSame([['asked' => true], []], $this->asked(self::REGISTERED, $this->emirates));
        self::assertSame([[], ['asked' => self::NOT_SETTLED]], $this->asked(self::REGISTERED, $this->dubai));
        self::assertSame([['asked' => false], []], $this->asked(self::REGISTERED, $this->emirates, '2026-05-14'), 'each day is answered by what stood on it');

        $here->update(['status' => 'suspended']);
        self::assertSame([[], ['asked' => self::NOT_SETTLED]], $this->asked(self::REGISTERED, $this->emirates));
        $here->update(['status' => 'deregistered', 'effective_to' => '2026-08-10']);
        self::assertSame([['asked' => false], []], $this->asked(self::REGISTERED, $this->emirates));
    }

    /** Which licence a company holds is told to whoever opens its file, so what is open about one is said. */
    #[Test]
    public function what_is_open_about_a_registration_for_no_tax_is_said_as_it_is(): void
    {
        $licensed = ['registration' => LegalRegistrationKind::COMMERCIAL_LICENCE] + self::REGISTERED;
        $licence = $this->registeredIn($this->kuwait, ['kind' => LegalRegistrationKind::COMMERCIAL_LICENCE]);
        self::assertSame([[], ['asked' => 'it_is_recorded_only_for_another_place']], $this->asked($licensed, $this->emirates));

        $licence->update(['jurisdiction_id' => $this->emirates->id]);
        self::assertSame([[], ['asked' => 'it_is_recorded_only_for_a_wider_place']], $this->asked($licensed, $this->dubai));

        $licence->update(['status' => 'suspended']);
        self::assertSame([[], ['asked' => 'its_registration_is_suspended']], $this->asked($licensed, $this->emirates));
    }

    /** More people open a duty than may see tax registrations, so it says the same whatever is open about one. */
    #[Test]
    public function a_duty_does_not_say_what_became_of_a_tax_registration(): void
    {
        $this->approvedRule($this->emirates, RuleOutcome::FILING_REQUIREMENT, ['form' => 'SYN-1', 'frequency' => 'year'], packCode: 'SYN.vat',
            expression: ['compare' => ['input' => 'asked', 'op' => '=', 'value' => true]], inputs: ['asked' => self::REGISTERED]);
        $onRecord = $this->registeredIn($this->kuwait);
        $reader = $this->readerOf($this->entity);
        $told = [];

        foreach ([
            'it is registered elsewhere' => [],
            'it is suspended' => ['jurisdiction_id' => $this->emirates->id, 'status' => 'suspended'],
        ] as $case => $change) {
            $onRecord->update($change);
            $duty = $this->evaluated();
            $this->startOver();
            $page = $this->actingAs($reader)->getJson('/api/v1/legal/obligations/'.$duty->id)->assertOk()->json('data');
            $listed = $this->getJson('/api/v1/legal/status/duties?companies=all&entities='.$this->entity->id)->assertOk()->json('data');
            $told[$case] = [$page['applicability'], $page['applicability_reason'], $page['missing'], array_column($listed, 'missing')];
        }

        self::assertSame($told['it is registered elsewhere'], $told['it is suspended']);

        [$answer, , [$missing], [$inTheList]] = $told['it is suspended'];
        self::assertSame(['unknown', self::NOT_SETTLED], [$answer, $missing['why']['code']]);
        self::assertSame([$missing], $inTheList);
        // It leads to where registrations are, which asks for the right to see them.
        self::assertSame(['look_at_its_tax_registrations', "/legal/entities/{$this->entity->id}/who"], [$missing['remediation']['code'], $missing['remediation']['path']]);
    }

    #[Test]
    public function a_form_is_told_by_the_code_of_the_rule_that_describes_it_and_an_age_from_the_day_it_was_formed(): void
    {
        self::assertSame([[], ['asked' => 'no_legal_form_is_recorded']], $this->asked(self::FORM, $this->emirates));
        $this->entity->forceFill(['entity_form' => 'Invented Company'])->save();
        self::assertSame([[], ['asked' => 'no_rule_in_force_names_the_forms_of_company']], $this->asked(self::FORM, $this->emirates));

        $this->approvedRule($this->emirates, RuleOutcome::ENTITY_FORM, ['form' => 'invented', 'called' => 'Invented company', 'called_ar' => 'شركة مخترعة', 'least_owners' => 1],
            key: 'form.invented', packCode: 'SYN.forms', topic: 'company_formation');

        self::assertSame([['asked' => 'invented'], []], $this->asked(self::FORM, $this->emirates));
        self::assertSame([[], ['asked' => 'it_was_formed_under_the_law_of_another_country']], $this->asked(self::FORM, $this->kuwait));

        self::assertSame([['asked' => 34], []], $this->asked(self::AGE, $this->emirates));
        self::assertSame([['asked' => 0], []], $this->asked(self::AGE, $this->emirates, '2024-01-01'));
    }

    /** The register of places holds what somebody entered, and nobody promised that it was whole. */
    #[Test]
    public function how_many_places_are_on_record_is_the_least_there_can_be(): void
    {
        // One pack for each subject, as a place has it.
        $asks = fn (string $op, string $value, string $key, string $topic): LegalRuleVersion => $this->approvedRule(
            $this->emirates, RuleOutcome::FILING_REQUIREMENT, ['form' => 'SYN-'.$key, 'frequency' => 'year'], key: 'fixture.'.$key, packCode: 'SYN.'.$key, topic: $topic,
            expression: ['compare' => ['input' => 'branches', 'op' => $op, 'value' => $value]], inputs: ['branches' => self::BRANCHES],
        );
        [$some, $one, $none] = [$asks('>=', '1', 'some', 'licensing'), $asks('=', '1', 'one', 'employment'), $asks('=', '0', 'none', 'governance_and_filings')];
        $answers = fn (): array => $this->within(fn (): array => array_map(
            fn (LegalRuleVersion $version): string => EntityVerdict::of($this->entity->fresh(), $version, '2026-12-22')->answer, [$some, $one, $none],
        ));

        self::assertSame(['unknown', 'unknown', 'unknown'], $answers());

        $branch = $this->placeOf('branch', $this->dubai);
        self::assertSame(['yes', 'unknown', 'no'], $answers());

        $branch->update(['closed_on' => '2026-06-30']);
        $this->saidToHaveNone('2026-07-01', EntityAttribute::A_BRANCH);
        self::assertSame(['no', 'no', 'yes'], $answers());
    }

    #[Test]
    public function a_place_of_its_own_answers_a_rule_about_presence_and_leaves_open_who_works_there(): void
    {
        $asks = fn (string $key, string $type, string $attribute, string $op, string $value): LegalRuleVersion => $this->approvedRule(
            $this->kuwait, RuleOutcome::FILING_REQUIREMENT, ['form' => 'SYN-'.$key, 'frequency' => 'year'], key: 'fixture.'.$key, packCode: 'SYN.'.$key,
            topic: $key === 'stores' ? 'customs_and_trade' : 'employment',
            expression: ['compare' => ['input' => 'asked', 'op' => $op, 'value' => $value]],
            inputs: ['asked' => ['type' => $type, 'source' => 'record', 'record_key' => $attribute]],
        );
        $asks('stores', 'string', 'presence_kind', '=', 'warehouse');
        $asks('people', 'integer', 'personnel_count', '>=', '3');
        $this->placeOf('warehouse', $this->kuwait);

        self::assertSame(
            ['customs_and_trade' => 'yes', 'employment' => 'unknown'],
            $this->within(function (): array {
                $this->evaluate();

                return LegalObligation::query()->where('jurisdiction_id', $this->kuwait->id)->orderBy('topic')->pluck('applicability', 'topic')->all();
            }),
        );
    }

    #[Test]
    public function a_stored_trace_says_what_was_asked_and_neither_the_answer_nor_the_row_it_came_from(): void
    {
        $this->approvedRule($this->emirates, RuleOutcome::FILING_REQUIREMENT, ['form' => 'SYN-1', 'frequency' => 'year'], packCode: 'SYN.vat',
            expression: ['compare' => ['input' => 'asked', 'op' => '=', 'value' => true]], inputs: ['asked' => self::REGISTERED]);
        $this->registeredIn($this->emirates, ['number' => 'SYN-NUMBER-41']);
        $duty = $this->evaluated();

        self::assertSame(['yes', LegalFactKey::MASK], [$duty->applicability, $duty->applicability_reason['trace']['evidence']]);
        $line = $this->within(fn () => LegalObligationContribution::query()->where('legal_obligation_id', $duty->id)->sole());
        self::assertSame([[], true], [$line->facts_read[0]['registration_ids'], $line->facts_read[0]['withheld']]);
        self::assertStringNotContainsString('SYN-NUMBER-41', DB::table('legal_obligations')->get()->toJson().DB::table('legal_obligation_contributions')->get()->toJson());
    }

    /** The period a registration begins in is the first one, and one it ended in is still filed for. */
    #[Test]
    public function a_return_that_begins_with_a_registration_is_asked_for_in_its_periods_and_in_no_other(): void
    {
        $this->approvedRule($this->emirates, RuleOutcome::FILING_REQUIREMENT, [
            'form' => 'SYN-1', 'frequency' => 'quarter', 'tax' => 'vat', 'first_period_after_registration' => true,
        ], packCode: 'SYN.first');
        $asked = 'registered_for.vat';
        $onRecord = null;

        // The period is the last quarter of the year, and the day it is asked on is the 22nd of December.
        foreach ([
            'nothing on record' => [null, 'unknown', 'nobody_recorded_it'],
            'registered in it' => [['effective_from' => '2026-11-20'], 'yes', null],
            'registered after it' => [['effective_from' => '2027-01-15'], 'no', FirstPeriod::OUTSIDE],
            'ended in it' => [['effective_from' => '2025-01-01', 'effective_to' => '2026-10-10', 'status' => 'deregistered'], 'yes', null],
            'ended before it' => [['effective_from' => '2025-01-01', 'effective_to' => '2026-09-30', 'status' => 'deregistered'], 'no', FirstPeriod::OUTSIDE],
            'only applied for' => [['effective_from' => null, 'effective_to' => null, 'status' => 'pending'], 'no', FirstPeriod::OUTSIDE],
            'suspended' => [['effective_from' => '2025-01-01', 'effective_to' => null, 'status' => 'suspended'], 'unknown', self::NOT_SETTLED],
        ] as $case => [$row, $answer, $why]) {
            $onRecord?->delete();
            $onRecord = $row === null ? null : $this->registeredIn($this->emirates, $row);
            $this->isAnswered($answer, $why, $asked, $case);
        }

        $onRecord->delete();
        $none = $this->saidToHaveNone('2026-11-01');
        $this->isAnswered('unknown', self::NOT_SETTLED, $asked, 'said of a part of the period');
        $none->update(['effective_from' => '2026-10-01']);
        $this->isAnswered('no', FirstPeriod::OUTSIDE, $asked, 'said of the whole of it');
    }

    /** It is answered for whoever may see tax registrations, and for the rest it is said to be kept from them. */
    #[Test]
    public function what_a_draft_would_make_of_a_registration_is_told_only_to_whoever_may_see_it(): void
    {
        $live = $this->approvedRule($this->emirates, RuleOutcome::FILING_REQUIREMENT, ['form' => 'SYN-1', 'frequency' => 'quarter'], packCode: 'SYN.live');
        $this->saidToHaveNone('2026-01-01');
        [$next, $problems] = app(NextVersion::class)->from($live->packVersion, ['version_label' => '2027.01', 'effective_from' => '2027-01-01'], $this->ruleCurator());
        self::assertSame([], $problems);
        [, $problems] = app(LegalRuleRegistry::class)->reviseVersion($next->ruleVersions()->sole(), [
            'outcome' => ['form' => 'SYN-1', 'frequency' => 'quarter', 'tax' => 'vat', 'first_period_after_registration' => true],
        ]);
        self::assertSame([], $problems);

        $told = [];

        foreach (['may' => $this->clerkOf($this->entity), 'may not' => $this->readerOf($this->entity)] as $who => $person) {
            $this->startOver();
            $duties = $this->actingAs($person)
                ->getJson("/api/v1/legal/packs/{$next->country_pack_id}/versions/{$next->id}/impact?companies=all&entities={$this->entity->id}")
                ->assertOk()->json('data.moved.0.duties');
            $told[$who] = [array_column(array_column($duties, 'move'), 'code'), count($duties[0]['withheld'])];
        }

        self::assertSame(['may' => [['ends'], 0], 'may not' => [['withheld'], 1]], $told);
    }

    #[Test]
    public function a_rule_from_before_this_was_asked_is_carried_on_as_it_is_and_a_new_one_names_its_tax(): void
    {
        $outcome = ['form' => 'SYN-2', 'frequency' => 'quarter', 'first_period_after_registration' => true];
        $older = $this->approvedRule($this->emirates, RuleOutcome::FILING_REQUIREMENT, ['form' => 'SYN-2', 'frequency' => 'quarter'], packCode: 'SYN.older', activate: false, publish: false);
        DB::table('legal_rule_versions')->where('id', $older->id)->update(['outcome' => json_encode($outcome)]);
        $older = $older->fresh();

        self::assertNull(FirstPeriod::of($older->rule, $older), 'nobody can tell which registration it follows, so its conditions alone decide');

        [$next, $problems] = app(NextVersion::class)->from($older->packVersion, ['version_label' => '2027.01'], $this->ruleCurator());
        self::assertSame([], $problems);

        $written = fn (array $more): array => app(LegalRuleRegistry::class)->versionProblemsWith($older->rule, $next, [
            'version_label' => '2027.01.new', 'expression' => ['always' => true], 'inputs' => [], 'outcome' => [...$outcome, 'form' => 'SYN-3', ...$more],
        ]);
        self::assertSame(['a_first_period_needs_its_tax:first_period_after_registration'], $written([]));
        self::assertSame([], $written(['tax' => 'vat']));
    }

    #[Test]
    public function saying_there_is_none_of_a_tax_takes_the_right_over_registrations_and_is_refused_while_one_is_on_record(): void
    {
        $said = ['fact_key' => LegalFactKey::HAS_NONE, 'effective_from' => '2026-12-01', 'provenance' => 'asserted',
            'value' => ['what' => 'vat', 'where' => LegalFactKey::IN_ONE_COUNTRY, 'country' => 'AE']];
        $say = fn (User $person) => $this->actingAs($person)->postJson($this->entityUrl($this->entity, 'facts'), $said);

        $say($this->granted([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES], $this->entity))
            ->assertUnprocessable()->assertJsonPath('problems', ['takes_the_right_to_manage_tax_registrations:what']);
        $this->startOver();

        $row = $this->registeredIn($this->emirates);
        $clerk = $this->clerkOf($this->entity);
        $say($clerk)->assertUnprocessable()->assertJsonPath('problems', ['it_is_on_record:what']);
        $row->update(['status' => 'deregistered', 'effective_to' => '2026-11-30']);
        $this->startOver();
        $say($clerk)->assertCreated();
    }

    /** The tax settings of its books say whether a company is registered, and a presence abroad that it has a warehouse. */
    #[Test]
    public function another_answer_about_a_company_asks_for_its_own_duties_again_and_for_those_of_no_other(): void
    {
        [, $books, $others] = $this->seedCompanies();
        $this->entity = $this->entityOf($books, ['name' => 'Example Books', 'country_code' => 'KW', 'jurisdiction_id' => $this->kuwait->id]);
        $this->entityOf($others, ['name' => 'Example Neighbour', 'jurisdiction_id' => $this->emirates->id]);
        $clerk = $this->granted([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS], $books);
        $restsOn = fn (): string => $this->within(fn (): string => (string) json_encode(app(DutiesOfThen::class)->restsOn($this->entity->fresh(), CarbonImmutable::parse('2026-12-22'))));
        $say = function (array $values) use ($books, $clerk): void {
            $this->travel(1)->minutes();
            app(CompanyTaxChanges::class)->write((int) $books->id, $values, (int) $clerk->id, $clerk);
        };
        Queue::fake();

        $say(['note' => 'Nothing is said of a registration.']);
        Queue::assertNothingPushed();
        $before = $restsOn();

        $say(['registration_state' => 'registered', 'registered_from' => '2026-05-01']);
        Queue::assertPushed(ReevaluateLegalEntity::class, 1);
        self::assertNotSame($before, $restsOn(), 'the periods before today are looked at again as well');

        // What a model proposed answers no rule, so nothing is asked again for it.
        $there = ['jurisdiction_id' => $this->emirates->id, 'kind' => 'warehouse', 'effective_from' => '2026-06-01'];
        $record = fn (array $more = []) => $this->actingAs($clerk)->postJson($this->entityUrl($this->entity, 'presences'), $there + $more)->assertCreated();
        $record(['provenance' => LegalFactKey::AI_PROPOSED]);
        Queue::assertPushed(ReevaluateLegalEntity::class, 1);
        $record();
        Queue::assertPushed(ReevaluateLegalEntity::class, 2);

        Queue::assertNotPushed(ReevaluateLegalEntity::class, fn (ReevaluateLegalEntity $job): bool => $job->legalEntityId !== (int) $this->entity->id);
    }

    /** What the duty of this period says, why, and that the kept answer is given again as it was. */
    private function isAnswered(string $answer, ?string $why, string $asked, string $case): void
    {
        $duty = $this->evaluated();
        $reason = $duty->applicability_reason;

        self::assertSame($answer, $duty->applicability, $case);
        self::assertSame($answer === 'unknown' ? [$asked => $why] : [], $reason['gaps'], $case);
        self::assertSame($answer === 'unknown' ? [$why.':'.$asked] : null, $reason[LegalObligation::LEFT_OPEN_BY] ?? null, $case);
        self::assertSame($answer === 'no' ? $why : null, $reason[LegalObligation::NOT_ASKED] ?? null, $case);
        self::assertSame(
            ['yes' => 'the_rule_names_everybody', 'no' => $why, 'unknown' => 'something_it_reads_is_missing'][$answer],
            StatusView::appliesBecause($duty->applicability, $reason)['code'],
            $case,
        );
        self::assertSame('same', $this->within(fn (): string => app(EvaluationReplay::class)->replay(
            LegalObligationEvaluation::query()->where('legal_obligation_id', $duty->id)->orderByDesc('id')->firstOrFail(),
        )['verdict']), $case);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    private function asked(array $input, Jurisdiction $place, string $on = '2026-12-22'): array
    {
        [$facts, $missing, $lacks] = $this->within(fn (): array => FactEvidence::gather($this->entity->fresh(), ['asked' => $input], CarbonImmutable::parse($on), place: $place->fresh()));
        self::assertSame([], $lacks, 'None of these is read out of the books.');

        return [$facts, $missing];
    }

    /** @param  array<string, mixed>  $more */
    private function registeredIn(Jurisdiction $place, array $more = []): LegalEntityRegistration
    {
        return LegalEntityRegistration::query()->withoutLegalEntityScope()->create($more + [
            'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $place->id, 'kind' => 'vat', 'status' => 'active', 'effective_from' => '2026-01-01',
        ]);
    }

    private function saidToHaveNone(string $from, string $what = 'vat'): LegalEntityFact
    {
        return $this->factOn($this->entity, LegalFactKey::HAS_NONE, ['what' => $what, 'where' => LegalFactKey::IN_ONE_COUNTRY, 'country' => 'AE'], $from);
    }

    private function placeOf(string $kind, Jurisdiction $where): LegalEntityEstablishment
    {
        return LegalEntityEstablishment::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'kind' => $kind, 'name' => 'Example '.$kind, 'jurisdiction_id' => $where->id,
            'country_code' => $where->country_code, 'opened_on' => '2025-01-01',
        ]);
    }

    private function evaluated(): LegalObligation
    {
        return $this->within(function (): LegalObligation {
            $this->evaluate();

            return LegalObligation::query()->where('legal_entity_id', $this->entity->id)->sole();
        });
    }

    private function evaluate(): void
    {
        app(ObligationEngine::class)->evaluateEntity($this->entity->fresh(), CarbonImmutable::parse('2026-12-22'));
    }

    private function within(callable $ask): mixed
    {
        return app(LegalEntityContext::class)->runOnly((int) $this->entity->id, $ask);
    }

    /** Another person's request begins with nothing held over from the last one's. */
    private function startOver(): void
    {
        $this->app->forgetScopedInstances();

        foreach (Route::getRoutes() as $route) {
            $route->flushController();
        }
    }
}
