<?php

declare(strict_types=1);

namespace App\Http\Resources\Workforce;

use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation as O;
use App\Domain\Approvals\ApprovalWords;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Enterprise\Tower\RequestsOfTheCenter;
use App\Domain\Legal\Work\RequestedRecords;
use App\Domain\Strategy\Board\BoardPages;
use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\Academy\LessonDesk;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Costs\InDollars;
use App\Domain\Workforce\Costs\OfficeLedger;
use App\Domain\Workforce\Governance\ApprovalCenter;
use App\Domain\Workforce\Governance\HoldBook;
use App\Domain\Workforce\Governance\HoldDesk;
use App\Domain\Workforce\Governance\Reckoning;
use App\Domain\Workforce\Governance\WhatIsAsked;
use App\Domain\Workforce\Governance\WhoDecides;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Staff\StaffDesk;
use App\Domain\Workforce\Staff\Terms;
use App\Domain\Workforce\Studio\Comparison;
use App\Domain\Workforce\Work\PlanStep;
use App\Http\Support\Refusal;
use App\Http\Support\Requests\RequestInWords;
use App\Models\Approval;
use App\Models\ApprovalEvent;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceGrant;
use App\Models\WorkforceHold;
use App\Models\WorkforceLesson;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePlan;
use App\Models\WorkforcePolicy;
use App\Models\WorkforceProject;
use App\Models\WorkforceSchedule;
use App\Providers\Legal\WaitingNotices;
use Brick\Math\BigDecimal;

/** How the governing of an office is told: every key with its words in both languages. */
final readonly class GovAnswer
{
    public const WORDS = 'workforce_gov';

    /** So many of those who may decide are named. */
    private const NAMED = 12;

    public function __construct(
        private ApprovalGate $gate, private ApprovalCenter $center, private WhoDecides $who, private RequestInWords $words, private HoldDesk $desk, private HoldBook $book, private StaffDesk $staff, private SkillCatalogue $skills, private OfficeLedger $ledger, private Comparison $comparison,
    ) {}

    /** @return array{key: string, name: string, name_ar: string} */
    public static function said(string $group, string $key): array
    {
        return ['key' => $key, 'name' => (string) __(self::WORDS.'.'.$group.'.'.$key, [], 'en'), 'name_ar' => (string) __(self::WORDS.'.'.$group.'.'.$key, [], 'ar')];
    }

    /**
     * @param  iterable<string>  $keys
     * @return list<array{key: string, name: string, name_ar: string}>
     */
    public static function each(string $group, iterable $keys): array
    {
        $said = [];

        foreach ($keys as $key) {
            $said[] = self::said($group, $key);
        }

        return $said;
    }

    /**
     * @param  iterable<string>  $keys
     * @return list<array{key: string, name: string, name_ar: string}>
     */
    public static function permissions(iterable $keys): array
    {
        $said = [];

        foreach ($keys as $key) {
            [, $name, $nameAr] = P::catalogue()[$key] ?? [null, $key, $key];
            $said[] = ['key' => $key, 'name' => $name, 'name_ar' => $nameAr];
        }

        return $said;
    }

    /**
     * @param  iterable<Approval>  $all
     * @return list<array<string, mixed>>
     */
    public function requests(iterable $all, WorkforceOffice $office, User $reader): array
    {
        $all = collect($all);
        WhatIsAsked::ahead($all);
        // What a page of the business decides is told with that page, to whoever opens it.
        $pages = RequestedRecords::pagesOf($all->filter(static fn (Approval $one): bool => WaitingNotices::opensItsPage($reader, $one)));

        return $all->map(fn (Approval $one): array => $this->request($one, $office, $reader, $pages[(int) $one->id] ?? null))->values()->all();
    }

    /** @return array<string, mixed> a line of the list */
    private function request(Approval $one, WorkforceOffice $office, User $reader, ?string $page): array
    {
        $here = ApprovalCenter::isAnsweredHere($one);
        // What somebody wrote beside work that is not open to this reader tells of it as well.
        $isKept = $this->center->isKeptFrom($one, $reader);
        $mayAnswer = ! $isKept && $this->gate->mayAnswer($reader, $one);
        $why = match (true) {
            ! $one->isPending() || $mayAnswer => null,
            default => $this->gate->whyNotTheirs($reader, $one) ?? ($isKept ? ($here ? 'the_work_is_not_open_to_you' : 'the_subject_is_not_open_to_you') : null),
        };
        $title = $here ? WhatIsAsked::title($one) : null;

        return [
            'id' => (int) $one->id, 'office_id' => (int) $office->id,
            'operation' => ['key' => $one->operation, 'name' => (string) (__('legal.approval_operation', [], 'en')[$one->operation] ?? $one->operation), 'name_ar' => (string) (__('legal.approval_operation', [], 'ar')[$one->operation] ?? $one->operation)],
            'of' => self::centerOf($one), 'answered_here' => $here, 'to' => $page ?? ($isKept && ! $here ? null : self::pageOf($one, $office, $reader)),
            'status' => $one->status, 'title' => $title['en'] ?? null, 'title_ar' => $title['ar'] ?? null, 'version' => $one->subject_version, 'digest' => $here ? $one->payload_digest : null,
            'asked_by' => StaffAnswer::person($one->requester), 'asked_at' => $one->requested_at?->toIso8601String(), 'note' => $here && ! $isKept ? $one->request_note : null,
            'decided_by' => StaffAnswer::person($one->decider), 'decided_at' => $one->decided_at?->toIso8601String(), 'answer' => $here && ! $isKept ? $one->decision_note : null, 'expires_at' => $one->expires_at?->toIso8601String(),
            'may' => [...($mayAnswer && $here ? ['approve', 'refuse'] : []), ...($here && $one->isPending() && (int) $one->requested_by === (int) $reader->id ? ['withdraw'] : [])],
            'waits_for_you' => $mayAnswer,
            'why_not_yours' => $why === null ? null : self::sentences([$why])[0],
            'takes' => $one->isPending() && ! $mayAnswer && $why === null ? MissingPermission::field($this->gate->permissionMissingFor($reader, $one), $reader) : null,
        ];
    }

    /** @return array<string, mixed> one request with everything a yes rests on */
    public function wholeRequest(Approval $one, WorkforceOffice $office, User $reader): array
    {
        $here = ApprovalCenter::isAnsweredHere($one);
        $line = $this->requests([$one], $office, $reader)[0];
        $isKept = $here && WhatIsAsked::isKeptFrom($one, $reader);
        // What the button would be refused with is said where the button would stand.
        $against = $here && in_array('approve', $line['may'], true) ? $this->who->against($one, $reader) : [];

        return [
            ...$line,
            'may' => $against === [] ? $line['may'] : array_values(array_diff($line['may'], ['approve'])),
            'in_the_way' => self::sentences($against),
            'decides' => $this->decides($one, $office),
            'asked' => $here ? $this->words->of($one, (array) $one->payload, $reader) : [],
            'about' => $here && ! $isKept ? $this->aboutOf($one, $office, $reader) : null,
            'steps' => ApprovalEvent::query()->where('approval_id', $one->id)->with('actor')->orderBy('id')->get()->map(static fn (ApprovalEvent $step): array => [
                'action' => $step->action, 'from' => $step->from_status, 'to' => $step->to_status, 'by' => StaffAnswer::person($step->actor), 'at' => $step->occurred_at?->toIso8601String(),
                'note' => $here && ! $isKept && $step->action !== ApprovalEvent::REFUSED ? $step->note : null,
                'because' => $here && $step->action === ApprovalEvent::REFUSED ? self::sentences(array_values(array_filter(explode(' ', (string) $step->note)))) : [],
            ])->all(),
        ];
    }

    /** @return array{permissions: list<array<string, string>>, second_person: bool, people: list<array<string, mixed>>|null, more: int} who may say yes to it now. Null where it is told on the page of another center */
    private function decides(Approval $one, WorkforceOffice $office): array
    {
        // A version of the third or fourth level takes somebody who governs as well.
        $governs = $one->operation === O::WORKFORCE_VERSION_APPROVE && (int) ($one->payload['level'] ?? 0) >= Terms::BEGINS_FROM ? [P::WORKFORCE_GOVERN] : [];
        $needs = array_values(array_unique(array_filter([O::permissionFor($one->operation), ...O::alsoCosts($one->operation), ...$governs])));
        $people = ApprovalCenter::isAnsweredHere($one) && $one->isPending() ? $this->who->mayApprove($one, $office) : null;

        return [
            'permissions' => self::permissions($needs), 'second_person' => O::needsASecondPerson($one->operation),
            'people' => $people === null ? null : array_map(StaffAnswer::person(...), array_slice($people, 0, self::NAMED)), 'more' => max(0, count($people ?? []) - self::NAMED),
        ];
    }

    /** @return array<string, mixed>|null the record behind it: what changes, what it was tested with, what it may cost */
    private function aboutOf(Approval $one, WorkforceOffice $office, User $reader): ?array
    {
        if ($one->operation === O::WORKFORCE_VERSION_APPROVE) {
            $version = WorkforceDeploymentVersion::query()->with(['deployment.employee', 'deployment.version'])->find($one->subject_id);

            if ($version === null) {
                return null;
            }

            $trial = $this->staff->trial($version);
            [$now, $next] = [$version->deployment->version === null ? null : Terms::read($version->deployment->version->terms), Terms::read($version->terms)];

            return [
                'kind' => 'version', 'id' => (int) $version->id, 'employee' => StaffAnswer::employee($version->deployment), 'state' => $version->state,
                'number' => (int) $version->number, 'before' => $version->deployment->version?->number,
                'changes' => $this->changes($now, $next), 'compared' => $this->comparison->of($version->deployment->version->terms ?? [], $version->terms, $office, $reader), 'budget' => $next->budget, 'missing' => self::sentences($this->staff->missing($version)),
                'test' => ['passed' => $trial->passed, 'covers' => $this->skillsNamed($trial->covers), 'at' => $trial->at?->format(DATE_ATOM), 'why' => $trial->why === null ? null : self::sentences([$trial->why])[0]],
            ];
        }

        if ($one->operation === O::WORKFORCE_GRANT_GIVE) {
            $grant = WorkforceGrant::query()->with(['deployment.employee', 'asker', 'giver', 'ender', 'order.task'])->find($one->subject_id);

            return $grant === null ? null : ['kind' => 'grant'] + self::grant($grant, $office, null);
        }

        if ($one->operation === O::WORKFORCE_LESSON_ADOPT) {
            $lesson = WorkforceLesson::query()->with(['order', 'deployment.employee', 'maker', 'reviewer', 'settler'])->find($one->subject_id);

            return $lesson === null ? null : ['kind' => 'lesson', 'is_the_same' => LessonDesk::digest($lesson) === $one->subject_version] + app(AcademyAnswer::class)->lesson($lesson, $office, $reader);
        }

        if ($one->operation === O::WORKFORCE_WORK_APPROVE) {
            $order = WorkforceOrder::query()->with('deployment.employee')->find($one->subject_id);

            return $order === null ? null : [
                'kind' => 'work', 'id' => (int) $order->id, 'employee' => StaffAnswer::employee($order->deployment), 'state' => $order->stage->value,
                'acts' => self::each('acts', (array) ($one->payload['acts'] ?? [])), 'questions' => array_values((array) ($one->payload['questions'] ?? [])), 'limits' => $order->limits, 'risk' => $order->risk, 'sources' => self::each('sources', array_values(array_intersect((array) $order->sources, Terms::SOURCES))),
                'is_the_same' => (string) $order->plan_version === (string) $one->subject_version && ($one->payload['deployment'] ?? null) === $order->deployment_id,
            ];
        }

        if (in_array($one->operation, [O::WORKFORCE_PLAN_START, O::WORKFORCE_DELIVERABLE_ACCEPT], true)) {
            $project = WorkforceProject::query()->with('chief.employee')->find($one->subject_id);
            $isAPlan = $one->operation === O::WORKFORCE_PLAN_START;
            $last = $isAPlan ? $project?->plans()->latest('number')->first() : null;

            return $project === null ? null : [
                'kind' => $isAPlan ? 'plan' : 'project_result', 'id' => (int) $project->id, 'number' => (int) $one->subject_version, 'title' => $project->title, 'state' => $project->state, 'risk' => $project->risk,
                'employee' => $project->chief === null ? null : StaffAnswer::employee($project->chief), 'steps' => $one->payload['steps'] ?? null, 'cost' => $one->payload['cost'] ?? null, 'to' => '/workforce/projects/'.$project->id,
                // Each part of it and whoever it is given to. Of a result: whoever each part of it is from.
                'parts' => $this->partsOf($isAPlan ? $last : $project->plan, $office),
                'is_the_same' => $isAPlan ? $last !== null && hash_equals($last->digest, (string) ($one->payload['digest'] ?? '')) : (string) $project->result_id === (string) $one->subject_version,
            ];
        }

        return null;
    }

    /** @return list<array{title: string, title_ar: string, employee: array<string, mixed>|null}> */
    private function partsOf(?WorkforcePlan $plan, WorkforceOffice $office): array
    {
        $steps = $plan?->draft()->steps ?? [];
        $staff = WorkforceDeployment::query()->with('employee')->where('office_id', $office->id)->whereKey(array_filter(array_map(static fn (PlanStep $one): ?int => $one->deployment, $steps)))->get()->keyBy('id');

        return array_map(static fn (PlanStep $one): array => [
            'title' => $one->title['en'], 'title_ar' => $one->title['ar'], 'employee' => ($its = $staff->get($one->deployment)) === null ? null : StaffAnswer::employee($its),
        ], array_values($steps));
    }

    /** @return list<array<string, mixed>> what differs from what is in force: added and taken away, or before and after */
    private function changes(?Terms $now, Terms $next): array
    {
        $changes = [];

        if ($now?->level !== $next->level) {
            $changes[] = ['what' => 'level', 'from' => $now?->level, 'to' => $next->level];
        }

        foreach (['permissions' => [$now?->permissions ?? [], $next->permissions], 'skills' => [array_keys($now?->skills ?? []), array_keys($next->skills)], 'may_begin' => [$now?->mayBegin ?? [], $next->mayBegin], 'sources' => [$now?->sources ?? [], $next->sources]] as $what => [$before, $after]) {
            [$added, $gone] = [array_values(array_diff($after, $before)), array_values(array_diff($before, $after))];
            $named = fn (array $keys): array => match ($what) {
                'permissions' => self::permissions($keys),
                'may_begin' => self::each('acts', $keys),
                'sources' => self::each('sources', $keys),
                default => $this->skillsNamed($keys),
            };
            $added === [] && $gone === [] || $changes[] = ['what' => $what, 'added' => $named($added), 'taken_away' => $named($gone)];
        }

        if (($now?->budget ?? null) != $next->budget) {
            $changes[] = ['what' => 'budget', 'from' => $now?->budget, 'to' => $next->budget];
        }

        return $changes;
    }

    /**
     * @param  array<array-key, int|string>  $keys
     * @return list<array{key: string, name: string, name_ar: string}>
     */
    private function skillsNamed(array $keys): array
    {
        return array_values(array_map(function (int|string $key): array {
            $names = $this->skills->get((string) $key)?->definition()->names;

            return ['key' => (string) $key, 'name' => $names['en'] ?? (string) $key, 'name_ar' => $names['ar'] ?? (string) $key];
        }, $keys));
    }

    /** @return array{key: string, name: string, name_ar: string} */
    public static function activity(string $key): array
    {
        return ['key' => $key, 'name' => ActivityRegistry::get($key)->label ?? $key, 'name_ar' => ActivityRegistry::get($key)->labelAr ?? $key];
    }

    /** @return array<string, mixed> */
    public static function policy(WorkforcePolicy $one, bool $governs): array
    {
        return [
            'id' => (int) $one->id, 'act' => self::said('acts', $one->act), 'rule' => self::said('rules', $one->rule), 'data' => $one->data,
            'department' => $one->department === null ? null : StaffAnswer::named($one->department),
            // A brand this reader may not open is told as one, without its name.
            'brand' => $one->brand_id === null ? null : ['id' => $one->brand_id, 'name' => $one->brand?->name, 'name_ar' => $one->brand?->name_ar], 'activity' => $one->activity === null ? null : self::activity($one->activity), 'because' => $one->because,
            'set_by' => StaffAnswer::person($one->setter), 'set_at' => $one->set_at?->toIso8601String(),
            'ended_by' => StaffAnswer::person($one->ender), 'ended_at' => $one->ended_at?->toIso8601String(), 'ended_because' => $one->ended_because,
            'may' => $governs && $one->ended_at === null ? ['end'] : [],
        ];
    }

    /** @return array<string, mixed> */
    public static function grant(WorkforceGrant $one, WorkforceOffice $office, ?User $reader): array
    {
        $takesBack = $reader !== null && array_any([P::WORKFORCE_GOVERN, P::WORKFORCE_STOP], static fn (string $right): bool => OfficesInReach::holdsFor($reader, $right, $office));

        return [
            'id' => (int) $one->id, 'employee' => StaffAnswer::employee($one->deployment), 'order_id' => $one->order_id, 'permissions' => self::permissions($one->permissions), 'acts' => self::each('acts', $one->acts), 'fields' => self::each('fields', $one->fields),
            'purpose' => $one->purpose, 'because' => $one->because, 'state' => self::said('grants', $one->stateNow()), 'ends_at' => $one->ends_at?->toIso8601String(),
            'asked_by' => StaffAnswer::person($one->asker), 'asked_by_itself' => $one->asked_by_deployment_id !== null, 'asked_at' => $one->asked_at?->toIso8601String(),
            'given_by' => StaffAnswer::person($one->giver), 'given_at' => $one->given_at?->toIso8601String(),
            'ended_by' => StaffAnswer::person($one->ender), 'ended_at' => $one->ended_at?->toIso8601String(), 'ended_because' => $one->ended_because, 'approval_id' => $one->approval_id,
            'may' => [...($takesBack && $one->stateNow() === WorkforceGrant::IN_FORCE ? ['take_back'] : []), ...($reader !== null && $one->state === WorkforceGrant::ASKED && (int) $one->asked_by === (int) $reader->id ? ['withdraw'] : [])],
        ];
    }

    /** @var string of a hold that stands, with the offices this reader is told of: they are one list within one answer */
    private const STILL_RUNS = 'still runs under the hold ';

    /**
     * Holds as they are told one by one, with what each of them asks looked up for all of them together.
     *
     * @param  iterable<WorkforceHold>  $all
     * @return list<array<string, mixed>>
     */
    public function holds(iterable $all, ?WorkforceOffice $office, User $reader): array
    {
        $all = collect($all);

        if (ReadOnce::isGoingOn()) {
            foreach ([WorkforceHold::EMPLOYEE, WorkforceHold::DEPARTMENT, WorkforceHold::SCHEDULE] as $scope) {
                self::held($scope, $all->where('scope', $scope)->whereNotNull('office_id')->map(static fn (WorkforceHold $one): int => (int) $one->target())->all());
            }

            $standing = $all->whereNull('lifted_at');
            $running = $this->book->stillRunning($standing, $this->desk->officesTold($office, $reader));
            $standing->each(static fn (WorkforceHold $one): int => ReadOnce::of(self::STILL_RUNS.$one->id, static fn (): int => $running[(int) $one->id] ?? 0));
        }

        return $all->map(fn (WorkforceHold $one): array => $this->hold($one, $office, $reader))->values()->all();
    }

    /**
     * @param  array<array-key, int>  $ids
     * @return array<int, WorkforceDeployment|WorkforceDepartment|WorkforceSchedule|null> what is held, by its number
     */
    private static function held(string $scope, array $ids): array
    {
        return ReadOnce::among('held '.$scope.' ', $ids, static fn (array $of): array => (match ($scope) {
            WorkforceHold::EMPLOYEE => WorkforceDeployment::query()->with('employee'),
            WorkforceHold::DEPARTMENT => WorkforceDepartment::query(),
            default => WorkforceSchedule::query(),
        })->whereKey($of)->get()->keyBy('id')->all());
    }

    /** @return array<string, mixed> what stands over everything is told in an office without who did it and why, unless this reader could do it */
    public function hold(WorkforceHold $one, ?WorkforceOffice $office, User $reader): array
    {
        $isTheirs = $one->office_id !== null || $this->desk->mayPlace(null, WorkforceHold::EVERYTHING, $reader);
        // Everything is told here as far as it is of here: what stood still or still runs elsewhere is of those offices.
        $told = $this->desk->officesTold($office, $reader);
        $running = $one->lifted_at !== null ? 0 : ReadOnce::of(self::STILL_RUNS.$one->id, fn (): int => $this->book->running($one)->whereIn('office_id', $told)->count());
        $isOfAll = $one->office_id !== null || ($office === null && $isTheirs);

        return [
            'id' => (int) $one->id, 'office_id' => $one->office_id, 'scope' => self::said('scopes', $one->scope), 'kind' => self::said('kinds', $one->kind), 'about' => $this->heldOf($one),
            'why' => $isTheirs ? $one->why : null, 'asked_by' => $isTheirs ? StaffAnswer::person($one->asker) : null, 'asked_at' => $one->asked_at->toIso8601String(),
            'ran' => $this->book->ranIn($one, $told), 'still_running' => $running, 'in_flight' => $running === 0 ? null : $this->inFlight($one, $office, $reader), 'state' => match (true) {
                $one->lifted_at !== null => 'lifted',
                $running > 0 || ($isOfAll && $one->confirmed_at === null) => 'stopping',
                default => 'rests',
            },
            // When all of it had come to rest tells of other offices as well.
            'confirmed_at' => $isOfAll && $running === 0 ? $one->confirmed_at?->toIso8601String() : null, 'lifted_by' => $isTheirs ? StaffAnswer::person($one->lifter) : null, 'lifted_at' => $one->lifted_at?->toIso8601String(), 'lifted_why' => $isTheirs ? $one->lifted_why : null,
            'may' => $one->lifted_at === null && $this->desk->mayLift($one, $office, $reader) ? ['lift'] : [], 'lifting_takes_a_reason' => $one->kind === WorkforceHold::STOP,
        ];
    }

    /** @return array{id: int, name: string|null, name_ar: string|null, to: string|null}|null */
    private function heldOf(WorkforceHold $one): ?array
    {
        $id = $one->target();

        if ($id === null || $one->office_id === null) {
            return null;
        }

        $named = match ($one->scope) {
            WorkforceHold::EMPLOYEE => StaffAnswer::employee(self::held(WorkforceHold::EMPLOYEE, [$id])[$id]),
            WorkforceHold::DEPARTMENT => ($found = self::held(WorkforceHold::DEPARTMENT, [$id])[$id]) === null ? null : StaffAnswer::named($found),
            WorkforceHold::SCHEDULE => ['name' => ($names = self::held(WorkforceHold::SCHEDULE, [$id])[$id]?->names)['en'] ?? null, 'name_ar' => $names['ar'] ?? null],
            default => null,
        };

        return ['id' => $id, 'name' => $named['name'] ?? null, 'name_ar' => $named['name_ar'] ?? null, 'to' => match ($one->scope) {
            WorkforceHold::EMPLOYEE => '/workforce/employees/'.$id.'?office='.$one->office_id,
            WorkforceHold::RUN => '/workforce/work/'.$id.'?office='.$one->office_id,
            WorkforceHold::DEPARTMENT => '/workforce/organisation?department='.$id.'&office='.$one->office_id,
            WorkforceHold::SCHEDULE => '/workforce/schedules/'.$id.'?office='.$one->office_id,
            default => null,
        }];
    }

    /**
     * What is held for calls under way of work that ends, in the offices this reader is told of: it was sent and is
     * billed. Null for whoever may not see costs.
     *
     * @return array{amount: string, currency: string}|null
     */
    public function inFlight(WorkforceHold $hold, ?WorkforceOffice $here, User $reader): ?array
    {
        $held = BigDecimal::zero();

        foreach ($this->book->running($hold)->whereIn('office_id', $this->desk->officesTold($here, $reader))->get(['id', 'office_id'])->groupBy('office_id') as $officeId => $orders) {
            $office = WorkforceOffice::query()->whateverTheOffice()->with('members')->find($officeId);

            if ($office === null || ! OfficesInReach::holdsFor($reader, P::WORKFORCE_VIEW_COSTS, $office)) {
                return null;
            }

            // A call belongs to its order and to every order above it: each is counted once.
            $calls = $this->ledger->rows($office)->where(static fn ($any) => $orders->each(static fn (WorkforceOrder $order) => $any->orWhereRaw('workforce_orders @> ?::jsonb', [json_encode([(int) $order->id])])));
            $held = $held->plus($this->ledger->sum($calls)['held']);
        }

        return ['amount' => $held->toScale(6)->__toString(), 'currency' => InDollars::CURRENCY];
    }

    /** @return array<string, mixed> */
    public static function reckoning(Reckoning $told, ?array $inFlight = null): array
    {
        return [
            'in_flight' => $inFlight,
            'may' => $told->problems === [], 'problems' => self::sentences($told->problems), 'work' => $told->work,
            'warnings' => self::each('warnings', $told->warnings), 'goes_on' => self::each('goes_on', $told->goesOn), 'cannot' => self::each('cannot', $told->cannot),
        ];
    }

    /**
     * What stands in the way, in the words of whichever part of the office said it.
     *
     * @param  list<string>  $problems
     * @return list<array{code: string, en: string, ar: string}>
     */
    public static function sentences(array $problems): array
    {
        $said = [];

        foreach (array_unique($problems) as $problem) {
            $found = isset(ApprovalWords::SENTENCES[$problem]) ? ['code' => $problem, 'en' => ApprovalWords::SENTENCES[$problem][0], 'ar' => ApprovalWords::SENTENCES[$problem][1]] : null;

            foreach ([self::WORDS, StaffAnswer::WORDS, 'workforce_cost', 'workforce_board', 'workforce_base', 'workforce_chief'] as $catalogue) {
                $found ??= Refusal::sentences([$problem], $catalogue)[0] ?? null;
            }

            $said[] = $found ?? ['code' => $problem, 'en' => (string) __(self::WORDS.'.not_saved', [], 'en'), 'ar' => (string) __(self::WORDS.'.not_saved', [], 'ar')];
        }

        return $said;
    }

    private static function centerOf(Approval $one): string
    {
        return match (true) {
            ApprovalCenter::isAnsweredHere($one) => 'workforce',
            in_array($one->operation, O::OF_STRATEGY, true) => 'strategy',
            in_array($one->operation, O::OF_THE_BUSINESS, true) => 'business',
            in_array($one->operation, RequestsOfTheCenter::operations(), true) => 'enterprise',
            default => 'law',
        };
    }

    private static function pageOf(Approval $one, WorkforceOffice $office, User $reader): string
    {
        return match (self::centerOf($one)) {
            'workforce' => '/workforce/approvals/'.$one->id.'?office='.$office->id,
            'strategy' => BoardPages::request((int) $one->id, (int) $one->legal_entity_id),
            'enterprise' => RequestsOfTheCenter::page((int) $one->id, (int) $one->legal_entity_id, $reader),
            default => '/legal/approvals?request='.$one->id,
        };
    }
}
