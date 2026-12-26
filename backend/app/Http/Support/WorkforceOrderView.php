<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\Permissions;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Work\WorkIsAbout;
use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Contracts\Runner;
use App\Domain\Workforce\Governance\HoldsInForce;
use App\Domain\Workforce\Governance\WaysOut;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\OrderList;
use App\Domain\Workforce\Orders\OrderRights;
use App\Domain\Workforce\Orders\OrderStanding;
use App\Domain\Workforce\Orders\OrderWork;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Orders\WhyItStands;
use App\Domain\Workforce\Who;
use App\Domain\Workforce\Work\Methods;
use App\Http\Resources\Workforce\GovAnswer;
use App\Models\Approval;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceEvent;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceOrderAim;
use App\Models\WorkforceOrderNeed;
use App\Models\WorkforceOrderNote;
use App\Models\WorkforceReview;
use App\Models\WorkforceRunStep;
use Illuminate\Database\Eloquent\Collection;

/** A piece of work as its reader is told of it: as a line of a list, and as the one page about it. */
final class WorkforceOrderView
{
    /** The latest of what happened. What came before stands in the trail of the office. */
    private const MOST_EVENTS = 100;

    private const PARTS = 50;

    /**
     * @param  iterable<WorkforceOrder>  $orders  with `OrderList::WITH` and their tasks
     * @return list<array<string, mixed>>
     */
    public static function lines(iterable $orders, User $reader): array
    {
        $orders = $orders instanceof Collection ? $orders : new Collection($orders);
        $closed = self::closed($orders, $reader);
        $parts = $orders->isEmpty() ? collect() : WorkforceOrder::query()->whereIn('parent_id', $orders->modelKeys())->toBase()->selectRaw('parent_id, count(*) as every, count(*) filter (where stage in (?, ?, ?)) as over', Stage::settled())->groupBy('parent_id')->get()->keyBy('parent_id');

        return $orders->map(static fn (WorkforceOrder $order): array => self::line($order, isset($closed[(int) $order->task_id]), $parts->get($order->id)))->values()->all();
    }

    /** Whoever was asked for the look that is waited for, and until then who the order names. @return array<string, mixed>|null */
    private static function looksAt(WorkforceOrder $order): ?array
    {
        $asked = $order->stage !== Stage::InReview ? null : WorkforceReview::query()->whateverItNeeds()->where('order_id', $order->id)
            ->where('kind', WorkforceReview::DUE)->where('state', WorkforceReview::WAITING)->with(['reviewer:id,name', 'reviewingEmployee.employee'])->latest('id')->first();

        return Who::person($asked?->reviewer) ?? Who::employee($asked?->reviewingEmployee) ?? Who::person($order->reviewerPerson) ?? Who::employee($order->reviewerEmployee);
    }

    /** @return array<string, mixed> everything of one, with what its reader may do with it */
    public static function whole(WorkforceOrder $order, WorkforceOffice $office, User $reader): array
    {
        $withTask = ['task' => static fn ($task) => $task->withoutGlobalScopes()->with('assignee:id,name')];
        $order->loadMissing([...OrderList::WITH, ...$withTask, 'asker:id,name', 'askingEmployee.employee', 'behalf:id,name', 'responsible:id,name', 'reviewerPerson:id,name', 'reviewerEmployee.employee', 'version:id,number']);
        $isClosed = self::closed([$order], $reader) !== [];
        $related = static fn ($query): array => self::lines($query->seenBy($reader)->with([...OrderList::WITH, ...$withTask])->limit(self::PARTS)->get(), $reader);
        $needs = $order->waitsFor()->seenBy($reader)->with([...OrderList::WITH, ...$withTask])->limit(self::PARTS)->get();
        $of = $needs->mapWithKeys(static fn (WorkforceOrder $one): array => [(int) $one->id => $one->pivot->kind]);
        $seen = $order->deployment_id === null ? null : app(Runner::class)->seen($order);

        return [
            ...self::line($order, $isClosed),
            'detail' => $isClosed ? null : $order->task?->detail,
            'kind' => $order->kind,
            'purpose' => $isClosed ? null : $order->purpose, 'input' => (object) ($isClosed ? [] : $order->input), 'expects' => (object) ($isClosed ? [] : $order->expects), 'sources' => $isClosed ? [] : $order->sources,
            'expected_outcome' => $isClosed ? null : $order->expected_outcome, 'look_on' => $order->look_on?->toDateString(),
            'skill' => $order->skill_key, 'playbook' => $order->playbook_key, 'limits' => (object) $order->limits, 'attempts' => $order->attempts, 'version' => $order->version?->number,
            'asked_by' => Who::person($order->asker) ?? Who::employee($order->askingEmployee), 'on_behalf_of' => Who::person($order->behalf), 'responsible' => Who::person($order->responsible),
            'reviewer' => self::looksAt($order),
            'came_from' => $order->came_from, 'about' => $isClosed ? null : $order->about, 'needs_permissions' => $order->needs,
            'parent' => $order->parent_id === null ? null : ($related(WorkforceOrder::query()->whereKey($order->parent_id))[0] ?? null),
            'children' => $related($order->children()->orderBy('id')),
            'needs' => array_map(static fn (array $one): array => [...$one, 'kind' => $of[$one['id']]], self::lines($needs, $reader)),
            'holds_up' => $related(WorkforceOrder::query()->whereIn('id', WorkforceOrderNeed::query()->where('needs_order_id', $order->id)->select('order_id'))->orderBy('id')),
            'waits_for' => self::waitsFor($order, $isClosed), 'decided_at' => self::decidedAt($order),
            'hold' => self::hold($order, $office, $reader), 'ways' => $isClosed ? [] : self::ways($order, $office, $reader),
            'run' => $seen === null ? null : [
                'id' => $seen->run, 'state' => $seen->state, 'attempt' => $seen->attempt, 'step' => $isClosed ? null : $seen->step, 'steps_done' => $seen->stepsDone, 'steps_known' => $seen->stepsKnown,
                'heard_at' => $seen->heardAt?->format(DATE_ATOM), 'outcome' => $seen->outcome, 'why' => $isClosed ? null : $seen->why,
            ],
            'links' => self::links($order, $isClosed),
            'aims' => $isClosed ? [] : self::aims($order),
            'said' => $isClosed ? [] : self::said($order),
            'trail' => self::trail($order),
            'accepted_at' => $isClosed ? null : $order->acceptedAt()?->toIso8601String(),
            'may' => OrderRights::of($order, $reader, $office)->acts(),
        ];
    }

    /** @return array<string, mixed> */
    private static function line(WorkforceOrder $order, bool $isClosed, ?object $parts = null): array
    {
        $task = $order->task;
        $settled = $order->stage->isSettled();

        return [
            'id' => (int) $order->id, 'office_id' => $order->office_id, 'task_id' => $order->task_id,
            'title' => $isClosed ? null : $task?->title, 'title_ar' => null, 'is_closed_to_you' => $isClosed,
            'who' => $order->deployment_id !== null ? Who::employee($order->deployment) : Who::person($task?->assignee),
            'department' => $order->department === null ? null : ['id' => (int) $order->department->id, 'name' => $order->department->name_en, 'name_ar' => $order->department->name_ar],
            'stage' => $order->stage->value, 'task_state' => $task?->state,
            'why' => $order->stage_reason === null ? null : self::why($order->stage_reason), 'note' => $isClosed ? null : $order->stage_note, 'since' => $order->stage_at?->toIso8601String(),
            'steps_done' => $parts === null ? null : (int) $parts->over, 'steps_known' => $parts === null ? null : (int) $parts->every,
            'due' => $order->due_on?->toDateString(), 'due_zone' => $order->due_zone, 'due_clock' => $order->due_zone === null ? null : Words::zone($order->due_zone), 'is_overdue' => ! $settled && $order->due_at !== null && $order->due_at->isPast(),
            'priority' => $order->priority, 'risk' => $order->risk, 'project_id' => $order->project_id, 'parent_id' => $order->parent_id,
            'at' => $order->created_at?->toIso8601String(), 'seen' => $order->lock_version, 'plan_version' => $order->plan_version, 'to' => Who::pageOfOrder($order),
        ];
    }

    /** @return array{key: string, text: string, text_ar: string} */
    public static function why(string $reason): array
    {
        $said = static fn (string $locale): string => WhyItStands::said($reason, $locale) ?? (string) __('workforce_board.why.another', locale: $locale);

        return ['key' => $reason, 'text' => $said('en'), 'text_ar' => $said('ar')];
    }

    /**
     * What it is held by: who asked for it, when, why and where it is lifted, for whoever may read the holds of the office.
     * Anybody else is told since when it is held.
     *
     * @return array<string, mixed>|null
     */
    private static function hold(WorkforceOrder $order, WorkforceOffice $office, User $reader): ?array
    {
        $hold = $order->stage->isSettled() ? null : app(HoldsInForce::class)->overTheWork($order);

        if ($hold === null) {
            return null;
        }

        return ['is_told' => $mayRead = OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_VIEW, $office)] + ($mayRead
            ? array_intersect_key(app(GovAnswer::class)->hold($hold, $office, $reader), array_flip(['scope', 'kind', 'about', 'why', 'asked_by', 'asked_at'])) + ['to' => WaysOut::HOLDS.'?office='.$office->id]
            : ['asked_at' => $hold->asked_at->toIso8601String(), 'to' => null]);
    }

    /**
     * What is missing by its name and where it is given, for the step it came to a halt at. What is held says so in {@see self::hold()}.
     *
     * @return list<array<string, string|null>>
     */
    private static function ways(WorkforceOrder $order, WorkforceOffice $office, User $reader): array
    {
        if ($order->stage_reason === null || $order->stage->isSettled() || OrderStanding::waits($order->stage_reason)) {
            return [];
        }

        $step = WorkforceRunStep::query()->where('why', $order->stage_reason)->whereHas('run', static fn ($run) => $run->where('order_id', $order->id))->orderByDesc('id')->value('skill_key');
        $method = (string) ($order->input['method'] ?? '');

        return app(WaysOut::class)->of($order->stage_reason, $office, $reader, $order->deployment, $order->on_behalf_of, array_filter($step !== null ? [$step] : ($order->skill_key !== null ? [$order->skill_key] : ((Methods::all()[$method] ?? null)?->needs() ?? []))));
    }

    /** @return array{what: string, asked: string|null, at: string|null}|null what has to happen before it goes on */
    private static function waitsFor(WorkforceOrder $order, bool $isClosed): ?array
    {
        $what = match (true) {
            $order->stage->isSettled() => null,
            $order->awaits !== null => $order->awaits,
            $order->stage === Stage::Waiting && OrderStanding::waits($order->stage_reason) => $order->stage_reason === OrderStanding::HELD ? 'hold' : 'office',
            $order->stage === Stage::Waiting => $order->stage_reason === OrderBoard::ITS_TURN ? 'turn' : 'work',
            $order->stage === Stage::RetryScheduled => 'moment',
            $order->stage === Stage::InReview => $order->stage_reason === OrderBoard::CONFIRMED_OUTSIDE ? 'decision' : 'review',
            in_array($order->stage, [Stage::Blocked, Stage::Paused, Stage::Failed], true) => 'decision',
            default => null,
        };

        return $what === null ? null : [
            'what' => $what,
            'asked' => $what === 'answer' && ! $isClosed ? $order->notes()->where('kind', WorkforceOrderNote::QUESTION)->reorder()->orderByDesc('id')->value('said') : null,
            'at' => $order->retry_at?->toIso8601String(),
        ];
    }

    /** @return array{what: string, to: string}|null the page where the yes or the look it waits for is given */
    private static function decidedAt(WorkforceOrder $order): ?array
    {
        [$what, $at] = match (true) {
            $order->stage === Stage::NeedsApproval => ['approval', Approval::query()->withoutGlobalScopes()->forSubject($order->getMorphClass(), (int) $order->id)->pending()->orderByDesc('id')->value('id')],
            $order->stage === Stage::InReview => ['review', WorkforceDeliverable::query()->whateverItNeeds()->where('order_id', $order->id)->where('state', WorkforceDeliverable::IN_REVIEW)->orderByDesc('number')->value('review_id')],
            default => [null, null],
        };

        return $at === null ? null : ['what' => (string) $what, 'to' => ($what === 'approval' ? '/workforce/approvals/' : '/workforce/quality/reviews/').$at];
    }

    /** @return list<array{kind: string, title: string|null, to: string|null}> where else it stands: the record of an older center it is about */
    private static function links(WorkforceOrder $order, bool $isClosed): array
    {
        $task = $order->task;

        return $task === null || $task->kind === OrderWork::KIND || $isClosed ? [] : [['kind' => 'task', 'title' => $task->title, 'to' => RecordPage::ofWork($task)]];
    }

    /** @return list<array<string, mixed>> every aim it had, the first one first */
    private static function aims(WorkforceOrder $order): array
    {
        return WorkforceOrderAim::query()->with(['person:id,name', 'employee.employee'])->where('order_id', $order->id)->orderBy('number')->get()->map(static fn (WorkforceOrderAim $one): array => [
            'number' => (int) $one->number, 'purpose' => $one->purpose, 'input' => (object) $one->input, 'expects' => (object) $one->expects, 'due' => $one->due_on?->toDateString(), 'why' => $one->why, 'by' => Who::person($one->person) ?? Who::employee($one->employee), 'at' => $one->created_at?->toIso8601String(),
        ])->all();
    }

    /** @return list<array<string, mixed>> what was asked, answered and handed on */
    private static function said(WorkforceOrder $order): array
    {
        return WorkforceOrderNote::query()->with(['person:id,name', 'employee.employee'])->where('order_id', $order->id)->orderBy('id')->get()->map(static fn (WorkforceOrderNote $one): array => [
            'id' => (int) $one->id, 'kind' => $one->kind, 'said' => $one->said, 'open' => $one->open, 'reference' => $one->reference, 'happened_on' => $one->happened_on?->toDateString(), 'document_id' => $one->document_id !== null && app(LegalDocumentView::class)->opens((int) $one->document_id) ? $one->document_id : null, 'by' => Who::person($one->person) ?? Who::employee($one->employee), 'at' => $one->created_at?->toIso8601String(),
        ])->all();
    }

    /** @return list<array<string, mixed>> the latest first */
    private static function trail(WorkforceOrder $order): array
    {
        return self::happened(WorkforceEvent::query()->where('order_id', $order->id)->orderByDesc('seq')->limit(self::MOST_EVENTS)->get());
    }

    /**
     * What happened, as it is told to a reader who may see the work it is of.
     *
     * @param  Collection<int, WorkforceEvent>  $events
     * @param  array<int, array{title: string, title_ar: string|null, to: string}>  $about  what each piece of work is called, by its number
     * @return list<array<string, mixed>>
     */
    public static function happened(Collection $events, array $about = []): array
    {
        $employees = WorkforceDeployment::query()->with(['employee', 'department'])->findMany($events->where('actor_kind', Actor::EMPLOYEE)->pluck('actor_id')->unique()->all())->keyBy('id');
        $people = User::query()->withTrashed()->whereKey($events->where('actor_kind', Actor::PERSON)->pluck('actor_id')->unique()->all())->get(['id', 'name'])->keyBy('id');

        return $events->map(static fn (WorkforceEvent $one): array => [
            'seq' => $one->seq, 'type' => $one->type->value, 'at' => $one->at->toIso8601String(),
            'who' => match ($one->actor_kind) {
                Actor::EMPLOYEE => Who::employee($employees->get($one->actor_id)),
                Actor::PERSON => Who::person($people->get($one->actor_id)),
                default => null,
            },
            'about' => $about[$one->order_id] ?? null, 'facts' => (object) $one->facts, 'why' => isset($one->facts['why']) ? self::why((string) $one->facts['why']) : null,
        ])->values()->all();
    }

    /**
     * Those whose words are kept from this reader, because the record they are about is.
     *
     * @param  iterable<WorkforceOrder>  $orders
     * @return array<int, true> by the number of the task
     */
    public static function closed(iterable $orders, User $reader): array
    {
        // What a meeting gave is asked as well: it can be handed on by whoever may not open the meeting.
        $asked = collect($orders)->filter(static fn (WorkforceOrder $order): bool => $order->task !== null && ($order->task->kind !== OrderWork::KIND || $order->meeting_id !== null))->map(static fn (WorkforceOrder $order) => $order->task);

        return $asked->isEmpty() ? [] : WorkIsAbout::to($reader)->closedAmong($asked);
    }
}
