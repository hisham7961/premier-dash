<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Events\EventType;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Plans\LaysBefore;
use App\Domain\Workforce\Plans\Priority;
use App\Domain\Workforce\Plans\ProjectRights;
use App\Domain\Workforce\Who;
use App\Domain\Workforce\Work\PlanStep;
use App\Http\Resources\Workforce\OpsAnswer;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceEvent;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePlan;
use App\Models\WorkforcePlanStep;
use App\Models\WorkforceProject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** Projects as pages show them: how far each is, why it stands where it stands, what comes first and what may be done. */
final class WorkforceProjectView
{
    public const WITH = ['chief.employee', 'chief.department', 'asker', 'responsible', 'decider', 'witness'];

    private const WORDS = 'workforce_chief.';

    /** As many open projects are put in the order of what comes first. An office holds no more of them than that. */
    private const MOST = 500;

    /** What of its work is told on its own page. Single steps of an attempt are on the page of that work. */
    private const TOLD = [EventType::ProjectStage, EventType::OrderStage, EventType::DeliverableMade, EventType::CheckFailed, EventType::ReviewAsked, EventType::ReviewGiven, EventType::ApprovalAsked, EventType::ApprovalGiven];

    private const MOST_EVENTS = 80;

    /**
     * What is open comes first, in the order that is explained with each. What is over follows, the latest first.
     *
     * @param  array<string, mixed>  $by  as the request checked it
     * @return array<string, mixed>
     */
    public static function page(WorkforceOffice $office, User $reader, array $by): array
    {
        $today = app(OfficeClock::class)->today($office);
        $all = static fn (): Builder => WorkforceProject::query()->where('office_id', $office->id)
            ->when(($by['who'] ?? null) === 'me', static fn (Builder $mine): Builder => $mine->where(static fn (Builder $of): Builder => $of->where('asked_by', $reader->id)->orWhere('responsible_user_id', $reader->id)))
            ->when(trim((string) ($by['search'] ?? '')) !== '', static fn (Builder $found): Builder => $found->where(static fn (Builder $of): Builder => $of->whereLike('title', '%'.addcslashes(trim($by['search']), '%_\\').'%')->orWhereLike('request', '%'.addcslashes(trim($by['search']), '%_\\').'%')));
        $state = $by['state'] ?? null;
        $states = match ($state) {
            null => WorkforceProject::STATES, 'open' => WorkforceProject::OPEN, 'over' => array_diff(WorkforceProject::STATES, WorkforceProject::OPEN), default => [$state],
        };
        $open = $all()->whereIn('state', array_intersect($states, WorkforceProject::OPEN))->orderBy('id')->limit(self::MOST)->get();
        $waits = self::waiting($open);
        $open = $open->map(static fn (WorkforceProject $one): array => [(int) $one->id, Priority::of($one, $today, $waits[$one->id] ?? 0)])->sortBy(static fn (array $one): array => [-$one[1]['weight'], $one[0]])->values();
        [$page, $size] = [(int) ($by['page'] ?? 1), (int) ($by['per_page'] ?? 25)];
        $from = ($page - 1) * $size;
        $over = $all()->whereIn('state', array_diff($states, WorkforceProject::OPEN));
        $total = $open->count() + (clone $over)->count();
        $here = $open->slice($from, $size)->mapWithKeys(static fn (array $one): array => [$one[0] => $one[1]])->all();
        $rest = count($here) === $size ? [] : $over->latest('id')->offset(max(0, $from - $open->count()))->limit($size - count($here))->pluck('id')->all();
        $rows = WorkforceProject::query()->with(self::WITH)->whereKey([...array_keys($here), ...$rest])->get()->keyBy('id');
        $pages = new LengthAwarePaginator([], $total, $size, $page);
        $counts = $all()->toBase()->selectRaw('state, count(*) as many')->groupBy('state')->pluck('many', 'state');
        $steps = self::progress($rows->pluck('plan_id')->filter()->all());

        return [
            'data' => array_map(static fn (int $id): array => self::line($rows[$id], $here[$id] ?? null, $steps[$rows[$id]->plan_id] ?? null), [...array_keys($here), ...array_map(intval(...), $rest)]),
            'meta' => ['may' => self::mayAsk($office, $reader), 'total' => $total, 'page' => $page, 'pages' => $pages->lastPage(), 'counts' => array_map(static fn (string $one): array => ['state' => $one, ...Words::text(self::WORDS.'states.'.$one), 'count' => (int) ($counts[$one] ?? 0)], WorkforceProject::STATES)],
        ];
    }

    /** @return list<string> whether this reader may ask the Chief of Staff for something here */
    public static function mayAsk(WorkforceOffice $office, User $reader): array
    {
        return in_array(Permissions::WORKFORCE_ASSIGN, OfficesInReach::heldAt($reader, (int) $office->id), true) ? ['ask'] : [];
    }

    /** @return array<string, mixed> everything of one, with what its reader may do with it */
    public static function whole(WorkforceProject $project, WorkforceOffice $office, User $reader): array
    {
        $plans = WorkforcePlan::query()->where('project_id', $project->id)->with(['author', 'accepter'])->orderByDesc('number')->get();
        $last = $plans->first();
        $current = $project->plan_id === null ? null : $plans->firstWhere('id', $project->plan_id);
        $lies = LaysBefore::liesWith($project);
        $result = $project->result_id === null ? null : WorkforceDeliverable::query()->with(['deployment.employee', 'deployment.department', 'order'])->find($project->result_id);

        return self::line($project, Priority::of($project, app(OfficeClock::class)->today($office), self::waiting(collect([$project]))[$project->id] ?? 0), self::progress([$project->plan_id ?? 0])[$project->plan_id] ?? null) + [
            'request' => $project->request, 'language' => $project->language, 'note' => $project->note, 'expected_outcome' => $project->expected_outcome, 'came_from' => OpsAnswer::originOf($project, $reader),
            // The version it goes by, and the one that waits for a word, where that is another.
            'plan' => $current === null ? null : WorkforcePlanView::version($current, $office), 'proposed' => $last === null || $last->is($current) || ! in_array($last->state, [WorkforcePlan::ASKS, WorkforcePlan::PROPOSED], true) ? null : WorkforcePlanView::version($last, $office),
            'plans' => $plans->map(WorkforcePlanView::head(...))->all(),
            // One that rests on records this reader may not open is there and says nothing.
            'result' => $project->result_id === null ? null : ($result === null ? ['id' => $project->result_id, 'is_closed_to_you' => true] : WorkforceWorkView::line($result) + ['is_closed_to_you' => false]),
            'lies_with' => $lies === null ? null : $lies + ['to' => $lies['kind'] === LaysBefore::ON_THE_BOARD ? '/strategy/decisions/'.$lies['id'] : '/workforce/approvals/'.$lies['id']],
            'verdict' => $project->verdict === null ? null : ['key' => $project->verdict, ...Words::text(self::WORDS.'verdicts.'.$project->verdict), 'note' => $project->verdict_note, 'by' => Who::person($project->decider), 'at' => $project->decided_at?->toIso8601String()],
            'led_to' => array_map(static fn (array $one): array => $one + ['to' => match ($one['kind']) {
                'order' => '/workforce/work/'.$one['id'], LaysBefore::ON_THE_BOARD => '/strategy/decisions/'.$one['id'], default => '/workforce/approvals/'.$one['id'],
            }], $project->led_to),
            'outcome' => $project->outcome === null ? null : ['key' => $project->outcome, ...Words::text(self::WORDS.'outcomes.'.$project->outcome), 'note' => $project->outcome_note, 'by' => Who::person($project->witness), 'at' => $project->outcome_at?->toIso8601String()],
            'trail' => self::trail($project, $current ?? $last),
            'may' => ProjectRights::of($project, $last, $reader, $office),
        ];
    }

    /** @return list<array<string, mixed>> what happened to it and to each part of it, the latest first */
    private static function trail(WorkforceProject $project, ?WorkforcePlan $plan): array
    {
        $titles = $plan === null ? [] : array_column(array_map(static fn (PlanStep $one): array => [$one->key, $one->title], $plan->draft()->steps), 1, 0);
        $parts = WorkforcePlanStep::query()->where('project_id', $project->id)->whereNotNull('order_id')->pluck('key', 'order_id');
        $events = WorkforceEvent::query()->whereIn('order_id', WorkforceOrder::query()->where('project_id', $project->id)->select('id'))->whereIn('type', array_column(self::TOLD, 'value'))->orderByDesc('seq')->limit(self::MOST_EVENTS)->get();

        return WorkforceOrderView::happened($events, $parts->map(static fn (string $key, int $order): ?array => isset($titles[$key]) ? ['title' => $titles[$key]['en'], 'title_ar' => $titles[$key]['ar'], 'to' => '/workforce/work/'.$order] : null)->all());
    }

    /**
     * @param  array{weight: int, because: list<array<string, mixed>>}|null  $priority
     * @param  array{all: int, done: int, without: int}|null  $steps
     * @return array<string, mixed>
     */
    private static function line(WorkforceProject $project, ?array $priority, ?array $steps): array
    {
        return [
            'id' => (int) $project->id, 'title' => $project->title, 'playbook' => $project->playbook_key, 'state' => $project->state, 'state_text' => Words::text(self::WORDS.'states.'.$project->state), 'state_at' => $project->state_at?->toIso8601String(),
            'why' => $project->why === null ? null : WorkforceOrderView::why($project->why), 'steps' => $steps, 'priority' => $project->priority, 'priority_text' => Words::text(self::WORDS.'priorities.'.$project->priority),
            'risk' => $project->risk, 'risk_text' => Words::text(self::WORDS.'risks.'.$project->risk), 'decides' => ['key' => $project->decides, ...Words::text(self::WORDS.'decides.'.$project->decides)],
            'comes_first' => $priority === null ? null : ['weight' => $priority['weight'], 'because' => array_map(self::because(...), $priority['because'])],
            'due_on' => $project->due_on?->toDateString(), 'look_on' => $project->look_on?->toDateString(), 'chief' => Who::employee($project->chief), 'asked_by' => Who::person($project->asker), 'responsible' => Who::person($project->responsible),
            'order_id' => $project->whole_id, 'at' => $project->created_at?->toIso8601String(), 'seen' => $project->lock_version, 'to' => '/workforce/projects/'.$project->id,
        ];
    }

    /** @return array{key: string, weight: int, text: string, text_ar: string} */
    private static function because(array $one): array
    {
        $with = static fn (string $locale): array => array_map(static fn (int|string $value): string => is_int($value) ? (string) $value : (string) __(self::WORDS.($one['key'] === 'risk' ? 'risks.' : 'priorities.').$value, [], $locale), array_diff_key($one['with'], ['state' => 1]));
        $in = static fn (string $locale): string => trans_choice(self::WORDS.'priority.'.$one['key'], $one['with']['days'] ?? $one['with']['count'] ?? 1, $with($locale), $locale);

        return ['key' => $one['key'], 'weight' => $one['weight'], 'text' => $in('en'), 'text_ar' => $in('ar')];
    }

    /**
     * @param  list<int>  $plans
     * @return array<int, array{all: int, done: int, without: int}> how many steps of each version are finished
     */
    private static function progress(array $plans): array
    {
        return WorkforcePlanStep::query()->whereIn('workforce_plan_steps.plan_id', $plans)->toBase()->leftJoin('workforce_orders as work', 'work.id', '=', 'workforce_plan_steps.order_id')->groupBy('workforce_plan_steps.plan_id')
            ->selectRaw("workforce_plan_steps.plan_id, count(*) as every, count(*) filter (where workforce_plan_steps.left_out is null and work.stage in ('completed', 'closed')) as done, count(*) filter (where workforce_plan_steps.left_out is not null) as gone")
            ->get()->mapWithKeys(static fn (object $one): array => [(int) $one->plan_id => ['all' => (int) $one->every, 'done' => (int) $one->done, 'without' => (int) $one->gone]])->all();
    }

    /**
     * How many pieces of work of each wait for something.
     *
     * @param  Collection<int, WorkforceProject>  $projects
     * @return array<int, int>
     */
    private static function waiting(Collection $projects): array
    {
        return WorkforceOrder::query()->toBase()->whereIn('project_id', $projects->pluck('id'))->whereNotNull('parent_id')->where('stage', Stage::Waiting->value)->groupBy('project_id')->selectRaw('project_id, count(*) as many')->pluck('many', 'project_id')->map(intval(...))->all();
    }
}
