<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Plans;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Work\Assignee;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Contracts\Deliverables;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficeIsClosed;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\Given;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\OrderDraft;
use App\Domain\Workforce\Orders\OrderStanding;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Work\Methods;
use App\Domain\Workforce\Work\PlanDraft;
use App\Domain\Workforce\Work\PlanStep;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceOrderNeed;
use App\Models\WorkforcePlan;
use App\Models\WorkforcePlanStep;
use App\Models\WorkforceProject;

/**
 * Turns a plan that was accepted into work on the one board: a whole that joins the parts, a piece for each step, and
 * what waits for what. Then it follows how they go. It does none of them itself and passes no order by.
 */
final readonly class CarriesOut
{
    /** Stages in which a part waits for a person. The rest goes on without one that may be missing, after some days. */
    private const FOR_A_PERSON = [Stage::NeedsAnswer, Stage::NeedsApproval, Stage::InReview, Stage::Paused];

    /** The plan was replaced, and its step is not in the new one. */
    public const NOT_IN_THE_PLAN = 'not_in_the_plan_any_more';

    public function __construct(
        private OrderBoard $orders,
        private OfficeContext $offices,
        private OfficeClock $clock,
        private Deliverables $deliverables,
        private Book $book,
        private LaysBefore $before,
    ) {}

    /**
     * Give every step to whoever has it, and let those begin that wait for nothing. What another version did already
     * and still fits stays as it is.
     *
     * @return list<string>
     */
    public function begin(WorkforceProject $project, WorkforcePlan $plan, WorkforceOffice $office, ?User $by): array
    {
        $draft = $plan->draft();
        $chief = $draft->chief === null ? null : WorkforceDeployment::query()->with(['employee', 'department', 'version', 'responsible', 'office'])->find($draft->chief);
        $asker = OfficesInReach::person($project->asked_by, (int) $office->id);

        if ($asker === null || $chief === null || ! $chief->isAtWork()) {
            return [$asker === null ? 'the_asker_is_not_there_any_more' : 'nobody_joins_the_parts'];
        }

        try {
            // For whoever asked, with what they may, whoever said yes to it.
            return $this->offices->within($office, $asker, fn (WorkforceOffice $office, User $asker): array => $this->giveAll($project, $plan, $draft, $chief, $office, $asker, $by));
        } catch (OfficeIsClosed) {
            return ['the_asker_is_not_there_any_more'];
        }
    }

    /** How the work goes, and what follows from it for the project. */
    public function follow(WorkforceProject $project, WorkforceOffice $office): void
    {
        $whole = $project->whole_id === null ? null : WorkforceOrder::query()->find($project->whole_id);

        if ($whole === null || ! in_array($project->state, WorkforceProject::UNDER_WAY, true)) {
            return;
        }

        if ($whole->stage === Stage::Cancelled) {
            $this->book->put($project, $office, WorkforceProject::CANCELLED, null, 'its_work_was_called_off');

            return;
        }

        $why = $this->followTheSteps($project, $office, $whole);
        $whole->refresh();

        if (in_array($whole->stage, [Stage::Completed, Stage::Closed], true)) {
            $result = $this->deliverables->passed($whole);
            $result === null ? $this->book->put($project, $office, WorkforceProject::STUCK, null, OrderBoard::NO_RESULT_BEFORE) : $this->before->lay($project, $office, $result);

            return;
        }

        $why ??= in_array($whole->stage, [Stage::Failed, Stage::Blocked], true) && ! OrderStanding::waits($whole->stage_reason) ? ($whole->stage_reason ?? 'went_wrong') : null;
        $state = $why === null ? WorkforceProject::RUNNING : WorkforceProject::STUCK;

        if ([$project->state, $project->why] !== [$state, $why]) {
            $this->book->put($project, $office, $state, null, $why);
        }
    }

    /** The rest goes on without a step: whoever waits for it waits no longer, and what is open of it is called off. */
    public function without(WorkforcePlanStep $step, string $why, ActingFor|Actor $by, ?User $person): void
    {
        $order = $step->order;

        foreach ($order === null ? [] : WorkforceOrder::query()->whereIn('id', WorkforceOrderNeed::query()->where('needs_order_id', $order->id)->where('kind', '<>', WorkforceOrderNeed::WITHOUT)->select('order_id'))->orderBy('id')->pluck('id') as $waits) {
            $this->orders->goesWithout(WorkforceOrder::query()->findOrFail($waits), $order, $by);
        }

        $step->fill(['left_out' => mb_substr($why, 0, 60), 'left_out_at' => now(), 'left_out_by' => $person?->id])->save();

        if ($order !== null && ! $order->stage->isSettled()) {
            $this->callOff($order, 'the_rest_went_on_without_it');
        }
    }

    /** @return list<string> */
    private function giveAll(WorkforceProject $project, WorkforcePlan $plan, PlanDraft $draft, WorkforceDeployment $chief, WorkforceOffice $office, User $asker, ?User $by): array
    {
        $as = ActingFor::person($asker, $office);
        [$whole, $problems] = $this->whole($project, $draft, $chief, $as);

        if ($problems !== []) {
            return $problems;
        }

        $handsOn = Team::of($as)->handsOn($chief);
        $hands = $handsOn ? ActingFor::employee($chief, $asker, $office, $chief->version->terms['permissions'] ?? [], $whole) : $as;
        $digests = PlanCheck::digests($draft->steps);
        $did = WorkforcePlanStep::query()->with('order')->where('project_id', $project->id)->whereNull('left_out')->whereNotNull('order_id')->orderBy('id')->get()->keyBy('digest');
        $numbers = WorkforcePlan::query()->where('project_id', $project->id)->pluck('number', 'id');
        $given = [];
        $stays = static fn (PlanStep $one): ?WorkforcePlanStep => ($same = $did->get($digests[$one->key]))?->order !== null && ! in_array($same->order->stage, [Stage::Cancelled, Stage::Failed], true) ? $same : null;
        $kept = array_values(array_filter(array_map(static fn (PlanStep $one): ?int => $stays($one)?->order_id, $draft->steps)));

        // What the former version began and this one does not know is not finished for nothing, and makes room.
        foreach ($whole->children()->whereNotIn('id', $kept)->whereNotIn('stage', Stage::settled())->get() as $gone) {
            $this->orders->goesWithout($whole, $gone, Actor::platform());
            $this->callOff($gone, self::NOT_IN_THE_PLAN);
        }

        foreach (PlanCheck::inOrder($draft->steps) as $step) {
            $same = $stays($step);
            $order = $same?->order;

            if ($order === null && $step->deployment !== null && $step->why === null) {
                $before = array_values(array_filter(array_map(static fn (string $key): ?int => $given[$key] ?? null, $step->after)));
                $answer = $this->part($project, $plan, $step, $whole, $before, $hands);

                if ($answer->problems !== []) {
                    return $answer->problems;
                }

                $order = $answer->order;
            }

            $order === null || $given[$step->key] = (int) $order->id;
            WorkforcePlanStep::query()->create([
                'office_id' => $office->id, 'project_id' => $project->id, 'plan_id' => $plan->id, 'key' => $step->key, 'digest' => $digests[$step->key], 'order_id' => $order?->id,
                'kept_from' => $same !== null ? $same->kept_from ?? $numbers[$same->plan_id] : null, 'left_out' => $order === null ? mb_substr($step->why ?? Team::NOBODY, 0, 60) : null, 'left_out_at' => $order === null ? now() : null,
            ]);
        }

        foreach ($whole->waitsFor()->whereNotIn('needs_order_id', array_values($given))->wherePivot('kind', '<>', WorkforceOrderNeed::WITHOUT)->get() as $gone) {
            $this->orders->goesWithout($whole, $gone, Actor::platform());
        }

        foreach (array_diff($given, $whole->waitsFor()->pluck('workforce_orders.id')->all()) as $one) {
            if (($problems = $this->orders->needs($whole->refresh(), WorkforceOrder::query()->findOrFail($one), $as, 'result')) !== []) {
                return $problems;
            }
        }

        $whole->refresh();
        $problems = $whole->stage === Stage::Planned || in_array($whole->stage, [Stage::Blocked, Stage::Failed, Stage::Reopened], true) ? $this->orders->goOn($whole, $as) : [];

        if ($problems !== [] && $problems !== ['nothing_to_do']) {
            return $problems;
        }

        $this->book->put($project, $office, WorkforceProject::RUNNING, $by, null, ['plan_id' => $plan->id, 'whole_id' => $whole->id, 'chief_id' => $chief->id, 'risk' => ChiefPlanner::risk($draft->steps), 'result_id' => null, 'verdict' => null, 'verdict_note' => null, 'decided_by' => null, 'decided_at' => null]);

        return [];
    }

    /** @return array{0: WorkforceOrder|null, 1: list<string>} the work all parts stand under, new or as it stands */
    private function whole(WorkforceProject $project, PlanDraft $draft, WorkforceDeployment $chief, ActingFor $as): array
    {
        $whole = $project->whole_id === null ? null : WorkforceOrder::query()->find($project->whole_id);
        $risk = ChiefPlanner::risk($draft->steps);
        $responsible = OfficesInReach::person($project->responsible_user_id, (int) $project->office_id);
        // Looked at by somebody who did not ask for it. Where nobody else is there, whoever asked decides on it, which
        // is said on the project.
        $reviewer = $risk !== 'routine' && $responsible !== null && ! $responsible->is($as->user) && OfficesInReach::holdsFor($responsible, Permissions::WORKFORCE_REVIEW, $as->office) ? Assignee::person($responsible) : null;
        $risk = $reviewer === null ? 'routine' : $risk;
        $input = ['method' => Methods::JOIN] + (isset($draft->understood['period']) ? ['period' => $draft->understood['period'] + ($draft->understood['days'] ?? [])] : []);
        $expects = ['result' => $draft->understood['result'][$project->language] ?? $project->title, 'form' => $project->decides === 'none' ? 'report' : 'decision_paper', 'evidence' => true, 'language' => $project->language];
        $due = $this->due($project, $as->office);

        if ($whole !== null) {
            // The same work with the aim of the new version, held to what it would be held to if it were given now.
            $why = $this->words('new_version', $project);

            foreach ([
                fn (): array => $whole->stage->isSettled() ? $this->orders->reopen($whole, $as, $why) : [],
                fn (): array => (int) $whole->deployment_id === (int) $chief->id ? [] : $this->orders->reassign($whole, $as, Assignee::employee($chief), $why),
                fn (): array => $this->orders->redirect($whole, $as, ['title' => $project->title, 'purpose' => $project->request, 'input' => $input, 'expects' => $expects, 'due_on' => $due, 'risk' => $risk, 'reviewer' => $reviewer, 'playbook' => $project->playbook_key], $why, evenTheSame: true),
            ] as $act) {
                if (($problems = $act()) !== []) {
                    return [$whole->refresh(), $problems];
                }
            }

            return [$whole->refresh(), []];
        }

        $given = $this->orders->give(new OrderDraft(
            $project->title, $project->request, Assignee::employee($chief), kind: 'collaborative', project: (int) $project->id, responsible: $responsible?->id, reviewer: $reviewer, playbook: $project->playbook_key,
            input: $input, expects: $expects, priority: $project->priority, dueOn: $due, risk: $risk, key: 'project:'.$project->id, begins: false,
        ), $as);

        return [$given->order, $given->problems];
    }

    /** @param  list<int>  $before */
    private function part(WorkforceProject $project, WorkforcePlan $plan, PlanStep $step, WorkforceOrder $whole, array $before, ActingFor $hands): Given
    {
        $reviewer = OfficesInReach::person($step->reviewer, (int) $project->office_id);

        return $this->orders->give(new OrderDraft(
            mb_substr($step->title[$project->language], 0, 200), $project->title.' — '.$step->title[$project->language], Assignee::employee(WorkforceDeployment::query()->findOrFail($step->deployment)), kind: 'delegated', parent: $whole, project: (int) $project->id,
            responsible: $project->responsible_user_id, reviewer: $reviewer === null ? null : Assignee::person($reviewer), skill: $step->skill, playbook: $project->playbook_key, input: $step->input,
            expects: ['result' => $step->title[$project->language], 'evidence' => true, 'language' => $project->language], resultsOf: $before, priority: $project->priority, dueOn: $this->due($project, $hands->office), risk: $step->risk,
            key: 'project:'.$project->id.':'.$plan->number.':'.$step->key,
        ), $hands);
    }

    /** @return string|null what the project cannot go on for */
    private function followTheSteps(WorkforceProject $project, WorkforceOffice $office, WorkforceOrder $whole): ?string
    {
        $steps = $project->plan->draft()->steps;
        $mayBeMissing = array_column(array_map(static fn (PlanStep $one): array => [$one->key, $one->mayBeMissing], $steps), 1, 0);
        $patience = now()->subDays((int) config('premier.workforce.projects.patience_days'));
        $today = $this->clock->today($office)->toDateString();
        $why = null;

        foreach (WorkforcePlanStep::query()->with('order')->where('plan_id', $project->plan_id)->whereNull('left_out')->orderBy('id')->get() as $one) {
            $order = $one->order;
            $failed = match (true) {
                $order === null || $order->stage === Stage::Completed => null,
                $order->stage === Stage::Closed => $this->deliverables->passed($order) === null ? OrderBoard::NO_RESULT_BEFORE : null,
                $order->stage === Stage::Cancelled => 'was_called_off',
                $order->stage === Stage::Failed => $order->stage_reason ?? 'went_wrong',
                // It stands because of another step, which is judged by itself.
                $order->stage === Stage::Blocked => in_array($order->stage_reason, OrderBoard::ENDS_WITH_WHAT_IT_NEEDS, true) ? null : ($order->stage_reason ?? 'went_wrong'),
                default => null,
            };

            if ($failed === null && ($mayBeMissing[$one->key] ?? false) && in_array($order?->stage, self::FOR_A_PERSON, true)
                && ($order->stage_at?->lessThan($patience) || ($order->due_on !== null && $order->due_on->toDateString() < $today))) {
                $failed = 'nobody_saw_to_it_in_time';
            }

            if ($failed !== null && ($mayBeMissing[$one->key] ?? false)) {
                $this->without($one, $failed, Actor::platform(), null);
            } elseif ($failed !== null) {
                $why ??= $failed;
            }
        }

        return $why;
    }

    private function callOff(WorkforceOrder $order, string $why): void
    {
        $behalf = User::query()->findOrFail($order->on_behalf_of);
        $this->orders->cancel(WorkforceOrder::query()->findOrFail($order->id), ActingFor::person($behalf, WorkforceOffice::query()->findOrFail($order->office_id), $order), (string) __('workforce_chief.why.'.$why));
    }

    /** A day that is over is nobody's due day any more. */
    private function due(WorkforceProject $project, WorkforceOffice $office): ?string
    {
        $due = $project->due_on?->toDateString();

        return $due !== null && $due >= $this->clock->today($office)->toDateString() ? $due : null;
    }

    private function words(string $key, WorkforceProject $project): string
    {
        return (string) __('workforce_chief.said.'.$key, [], $project->language);
    }
}
