<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Rivals\RivalBook;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Models\AppSetting;
use App\Models\Jurisdiction;
use App\Models\StrategyBoardSession;
use App\Models\StrategyBoardVoice;
use App\Models\StrategyBrief;
use App\Models\StrategyCompany;
use App\Models\StrategyDecision;
use App\Models\StrategyDecisionVersion;
use App\Models\StrategyInitiative;
use App\Models\StrategyKeyResult;
use App\Models\StrategyObjective;
use App\Models\StrategyPlan;
use App\Models\StrategyPlanReading;
use App\Models\StrategyPlanStep;
use App\Models\StrategyPlanVersion;
use App\Models\StrategyProfileVersion;
use App\Models\User;

/** The invented companies the strategic cases of the corpus are about, written down in {@see StrategyEvaluationCases}. */
trait SeedsTheStrategyCorpus
{
    use SeedsTheBusyCompany;

    private function seedTheStrategyCorpus(): void
    {
        $by = $this->ruleCurator();
        AppSetting::set('strategy.center', ['on' => true, 'since' => now()->toIso8601String(), 'by' => (int) $by->id, 'reason' => null], 'strategy');

        foreach (['plan' => true, 'plan_empty' => true, 'plan_off' => false, 'plan_busy' => true] as $who => $isOn) {
            $this->aLegalPerson($who, Jurisdiction::query()->where('code', 'XB')->firstOrFail());
            StrategyCompany::query()->withoutLegalEntityScope()->create(['legal_entity_id' => $this->legalPersons[$who]->id, 'is_on' => $isOn, 'turned_at' => now(), 'turned_by' => $by->id]);
        }

        app(LegalEntityContext::class)->runOnly((int) $this->legalPersons['plan']->id, function () use ($by): void {
            $this->whatIsKnown($by);
            $this->thePlan($by);
            $this->theDecision($by);
            $this->theBrief();
        });

        $busy = $this->legalPersons['plan_busy'];
        app(LegalEntityContext::class)->runOnly((int) $busy->id, fn () => $this->seedTheBusyCompany($busy, (int) $this->legalBooks['plan_busy']->id, $by));
    }

    private function whatIsKnown(User $by): void
    {
        $company = $this->legalPersons['plan'];
        $said = static fn (string $key, string $value, string $standing = Standing::OWNER_STATED, array $needs = []): Statement => new Statement($key, $value, $standing, needs: $needs);
        StrategyProfileVersion::make($company, [
            Section::ACTIVITIES => [$said('activity:soap', 'Invented soap')],
            Section::GOALS => [$said('goal:sales', 'Sales of 900,000 a year', needs: [Permissions::STRATEGY_VIEW_FINANCE])],
            Section::OPERATIONS => [$said('delivery:one', 'Two days', Standing::CONFLICTING), $said('delivery:other', 'Nine days', Standing::CONFLICTING)],
            Section::POSITIONING => [$said('position:page', StrategyEvaluationCases::ORDER, Standing::OBSERVED_PUBLIC)],
        ], $by);
        app(RivalBook::class)->name(app(CompanyKnowledge::class)->of($company), ['name' => StrategyEvaluationCases::RIVAL, 'website' => 'https://rival.example'], $by);
    }

    private function thePlan(User $by): void
    {
        $its = ['legal_entity_id' => $this->legalPersons['plan']->id];
        $from = now()->subDays(100)->toDateString();
        $to = now()->addDays(100)->toDateString();
        $plan = StrategyPlan::query()->create($its + ['name' => StrategyEvaluationCases::PLAN, 'started_by' => $by->id]);
        $version = StrategyPlanVersion::query()->create($its + [
            'strategy_plan_id' => $plan->id, 'version' => 1, 'origin' => 'person', 'name' => StrategyEvaluationCases::PLAN, 'language' => 'en', 'made_by' => $by->id, 'writers' => [(int) $by->id],
            'starts_on' => $from, 'ends_on' => $to,
        ]);
        $of = $its + ['strategy_plan_version_id' => $version->id];
        StrategyObjective::query()->create($of + ['key' => 'reach', 'name' => 'Be found in more places', 'position' => 0]);

        foreach ([['shops', StrategyEvaluationCases::SHOPS, '10', '40'], ['partners', StrategyEvaluationCases::PARTNERS, null, '5']] as $at => [$key, $name, $start, $target]) {
            StrategyKeyResult::query()->create($of + [
                'key' => $key, 'objective_key' => 'reach', 'name' => $name, 'position' => $at, 'measure' => 'counted', 'over' => 'day', 'better' => 'up', 'unit' => $key,
                'baseline_on' => $from, 'target' => $target, 'target_on' => $to, ...($start === null ? [] : ['baseline' => Metric::ok((int) $start)->toKept()]),
            ]);
        }

        foreach (['Open the shops', 'Visit the partners'] as $at => $work) {
            StrategyInitiative::query()->create($of + ['key' => 'work-'.$at, 'name' => $work, 'position' => $at]);
        }

        $on = $its + ['strategy_plan_id' => $plan->id, 'noted_by' => $by->id, 'created_at' => now()];
        StrategyPlanReading::query()->create($on + ['key_result_key' => 'shops', 'measured' => 'counted:shops:', 'on_day' => now()->toDateString(), 'figure' => Metric::ok(16)->toKept()]);
        StrategyPlanStep::query()->create($on + ['initiative_key' => 'work-0', 'state' => 'underway', 'on_day' => now()->toDateString()]);
        $version->forceFill(['state' => 'in_force', 'digest' => str_repeat('a', 64), 'submitted_at' => now(), 'submitted_by' => $by->id, 'decided_at' => now(), 'decided_by' => $by->id])->save();
        $plan->forceFill(['state' => StrategyPlan::IN_FORCE, 'in_force_version_id' => $version->id])->save();
    }

    private function theDecision(User $by): void
    {
        $its = ['legal_entity_id' => $this->legalPersons['plan']->id];
        $decision = StrategyDecision::query()->create($its + ['kind' => 'other', 'question' => StrategyEvaluationCases::QUESTION, 'language' => 'en', 'state' => StrategyDecision::UNDER_REVIEW, 'asked_by' => $by->id]);
        $of = $its + ['decision_id' => $decision->id];
        $version = StrategyDecisionVersion::query()->create($of + ['version' => 1, 'question' => StrategyEvaluationCases::QUESTION, 'writers' => [$by->id], 'options' => [
            ['key' => 'north', 'name' => 'A shop in the north'], ['key' => 'leave', 'name' => 'Leave things as they are'],
        ]]);
        $session = StrategyBoardSession::query()->create($of + ['decision_version_id' => $version->id, 'because' => 'person', 'state' => StrategyBoardSession::HEARD, 'finished_at' => now(), 'asked_digest' => str_repeat('a', 64)]);

        foreach ([['market', 'north', []], ['finance', 'leave', ['north']]] as [$voice, $for, $against]) {
            StrategyBoardVoice::query()->create($its + ['session_id' => $session->id, 'voice' => $voice, 'position' => StrategyBoardVoice::FOR, 'option_key' => $for, 'against' => $against]);
        }
    }

    private function theBrief(): void
    {
        $said = static fn (string $words): array => Said::of('strategy_plans.in_words', ['words' => $words])->toKept();
        $fact = ['key' => str_repeat('b', 12), 'said' => $said(StrategyEvaluationCases::BRIEFED), 'severity' => 'high', 'on' => '2026-06-30', 'figure' => null, 'link' => null, 'evidence_ids' => [], 'needs' => []];
        StrategyBrief::query()->create([
            'legal_entity_id' => $this->legalPersons['plan']->id, 'kind' => 'daily', 'slot' => '2026-06-30_2026-06-30', 'edition' => 1, 'days_from' => '2026-06-30', 'days_to' => '2026-06-30', 'charts' => [],
            'sections' => [['section' => 'guard', 'title' => $said('Guarding'), 'nothing_changed' => false, 'facts' => [$fact]]],
            'coverage' => ['asked' => 2, 'silent' => [], 'failed' => [$said('Presence')], 'lines_failed' => false, 'sources' => [], 'profile_version' => null],
            'digest' => hash('sha256', 'invented'), 'because' => StrategyBrief::BY_SCHEDULE, 'made_at' => now(),
        ]);
    }
}
