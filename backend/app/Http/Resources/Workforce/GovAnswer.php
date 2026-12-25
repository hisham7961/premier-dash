<?php

declare(strict_types=1);

namespace App\Http\Resources\Workforce;

use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation as O;
use App\Domain\Approvals\ApprovalWords;
use App\Domain\Strategy\Board\BoardPages;
use App\Domain\Workforce\Governance\ApprovalCenter;
use App\Domain\Workforce\Governance\HoldBook;
use App\Domain\Workforce\Governance\HoldDesk;
use App\Domain\Workforce\Governance\Reckoning;
use App\Domain\Workforce\Governance\WhatIsAsked;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Staff\StaffDesk;
use App\Domain\Workforce\Staff\Terms;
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
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePolicy;
use App\Models\WorkforceProject;

/** How the governing of an office is told: every key with its words in both languages. */
final readonly class GovAnswer
{
    public const WORDS = 'workforce_gov';

    public function __construct(private ApprovalGate $gate, private RequestInWords $words, private HoldDesk $desk, private HoldBook $book, private StaffDesk $staff) {}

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

    /** @return array<string, mixed> a line of the list */
    public function request(Approval $one, WorkforceOffice $office, User $reader): array
    {
        $here = ApprovalCenter::isAnsweredHere($one);
        $mayAnswer = $this->gate->mayAnswer($reader, $one);
        $why = $one->isPending() && ! $mayAnswer ? $this->gate->whyNotTheirs($reader, $one) : null;
        $title = $here ? WhatIsAsked::title($one) : null;

        return [
            'id' => (int) $one->id, 'office_id' => (int) $office->id,
            'operation' => ['key' => $one->operation, 'name' => (string) (__('legal.approval_operation', [], 'en')[$one->operation] ?? $one->operation), 'name_ar' => (string) (__('legal.approval_operation', [], 'ar')[$one->operation] ?? $one->operation)],
            'of' => self::centerOf($one), 'answered_here' => $here, 'to' => self::pageOf($one, $office),
            'status' => $one->status, 'title' => $title['en'] ?? null, 'title_ar' => $title['ar'] ?? null, 'version' => $one->subject_version, 'digest' => $here ? $one->payload_digest : null,
            'asked_by' => StaffAnswer::person($one->requester), 'asked_at' => $one->requested_at?->toIso8601String(), 'note' => $here ? $one->request_note : null,
            'decided_by' => StaffAnswer::person($one->decider), 'decided_at' => $one->decided_at?->toIso8601String(), 'answer' => $here ? $one->decision_note : null, 'expires_at' => $one->expires_at?->toIso8601String(),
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

        return [
            ...$this->request($one, $office, $reader),
            'asked' => $here ? $this->words->of($one, (array) $one->payload, $reader) : [],
            'about' => $here ? $this->aboutOf($one, $office) : null,
            'steps' => ApprovalEvent::query()->where('approval_id', $one->id)->with('actor')->orderBy('id')->get()->map(static fn (ApprovalEvent $step): array => [
                'action' => $step->action, 'from' => $step->from_status, 'to' => $step->to_status, 'by' => StaffAnswer::person($step->actor), 'at' => $step->occurred_at?->toIso8601String(),
                'note' => $here && $step->action !== ApprovalEvent::REFUSED ? $step->note : null,
                'because' => $here && $step->action === ApprovalEvent::REFUSED ? self::sentences(array_values(array_filter(explode(' ', (string) $step->note)))) : [],
            ])->all(),
        ];
    }

    /** @return array<string, mixed>|null the record behind it: what changes, what it was tested with, what it may cost */
    private function aboutOf(Approval $one, WorkforceOffice $office): ?array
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
                'changes' => self::changes($now, $next), 'budget' => $next->budget, 'missing' => $this->staff->missing($version),
                'test' => ['passed' => $trial->passed, 'covers' => $trial->covers],
            ];
        }

        if ($one->operation === O::WORKFORCE_GRANT_GIVE) {
            $grant = WorkforceGrant::query()->with(['deployment.employee', 'asker', 'giver', 'ender', 'order.task'])->find($one->subject_id);

            return $grant === null ? null : ['kind' => 'grant'] + self::grant($grant, $office, null);
        }

        if ($one->operation === O::WORKFORCE_WORK_APPROVE) {
            $order = WorkforceOrder::query()->with('deployment.employee')->find($one->subject_id);

            return $order === null ? null : [
                'kind' => 'work', 'id' => (int) $order->id, 'employee' => StaffAnswer::employee($order->deployment), 'state' => $order->stage->value,
                'acts' => self::each('acts', (array) ($one->payload['acts'] ?? [])), 'questions' => array_values((array) ($one->payload['questions'] ?? [])), 'limits' => $order->limits, 'risk' => $order->risk,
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
                'is_the_same' => $isAPlan ? $last !== null && hash_equals($last->digest, (string) ($one->payload['digest'] ?? '')) : (string) $project->result_id === (string) $one->subject_version,
            ];
        }

        return null;
    }

    /** @return list<array<string, mixed>> what differs from what is in force: added and taken away, or before and after */
    private static function changes(?Terms $now, Terms $next): array
    {
        $changes = [];

        if ($now?->level !== $next->level) {
            $changes[] = ['what' => 'level', 'from' => $now?->level, 'to' => $next->level];
        }

        foreach (['permissions' => [$now?->permissions ?? [], $next->permissions], 'skills' => [array_keys($now?->skills ?? []), array_keys($next->skills)], 'may_begin' => [$now?->mayBegin ?? [], $next->mayBegin], 'sources' => [$now?->sources ?? [], $next->sources]] as $what => [$before, $after]) {
            [$added, $gone] = [array_values(array_diff($after, $before)), array_values(array_diff($before, $after))];
            $named = static fn (array $keys): array => match ($what) {
                'permissions' => self::permissions($keys),
                'may_begin' => self::each('acts', $keys),
                default => $keys,
            };
            $added === [] && $gone === [] || $changes[] = ['what' => $what, 'added' => $named($added), 'taken_away' => $named($gone)];
        }

        if (($now?->budget ?? null) != $next->budget) {
            $changes[] = ['what' => 'budget', 'from' => $now?->budget, 'to' => $next->budget];
        }

        return $changes;
    }

    /** @return array<string, mixed> */
    public static function policy(WorkforcePolicy $one, bool $governs): array
    {
        return [
            'id' => (int) $one->id, 'act' => self::said('acts', $one->act), 'rule' => self::said('rules', $one->rule), 'data' => $one->data,
            'department' => $one->department === null ? null : StaffAnswer::named($one->department), 'because' => $one->because,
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
            'id' => (int) $one->id, 'employee' => StaffAnswer::employee($one->deployment), 'order_id' => $one->order_id, 'permissions' => self::permissions($one->permissions), 'acts' => self::each('acts', $one->acts),
            'purpose' => $one->purpose, 'because' => $one->because, 'state' => self::said('grants', $one->stateNow()), 'ends_at' => $one->ends_at?->toIso8601String(),
            'asked_by' => StaffAnswer::person($one->asker), 'asked_by_itself' => $one->asked_by_deployment_id !== null, 'asked_at' => $one->asked_at?->toIso8601String(),
            'given_by' => StaffAnswer::person($one->giver), 'given_at' => $one->given_at?->toIso8601String(),
            'ended_by' => StaffAnswer::person($one->ender), 'ended_at' => $one->ended_at?->toIso8601String(), 'ended_because' => $one->ended_because, 'approval_id' => $one->approval_id,
            'may' => [...($takesBack && $one->stateNow() === WorkforceGrant::IN_FORCE ? ['take_back'] : []), ...($reader !== null && $one->state === WorkforceGrant::ASKED && (int) $one->asked_by === (int) $reader->id ? ['withdraw'] : [])],
        ];
    }

    /** @return array<string, mixed> what stands over everything is told in an office without who did it and why, unless this reader could do it */
    public function hold(WorkforceHold $one, ?WorkforceOffice $office, User $reader): array
    {
        $isTheirs = $one->office_id !== null || $this->desk->mayPlace(null, WorkforceHold::EVERYTHING, $reader);
        $running = $one->lifted_at !== null || $one->confirmed_at !== null ? 0 : $this->book->running($one)->count();

        return [
            'id' => (int) $one->id, 'office_id' => $one->office_id, 'scope' => self::said('scopes', $one->scope), 'kind' => self::said('kinds', $one->kind), 'about' => $this->heldOf($one),
            'why' => $isTheirs ? $one->why : null, 'asked_by' => $isTheirs ? StaffAnswer::person($one->asker) : null, 'asked_at' => $one->asked_at->toIso8601String(),
            'ran' => count($one->ran), 'still_running' => $running, 'state' => match (true) {
                $one->lifted_at !== null => 'lifted',
                $one->confirmed_at !== null => 'rests',
                default => 'stopping',
            },
            'confirmed_at' => $one->confirmed_at?->toIso8601String(), 'lifted_by' => $isTheirs ? StaffAnswer::person($one->lifter) : null, 'lifted_at' => $one->lifted_at?->toIso8601String(), 'lifted_why' => $isTheirs ? $one->lifted_why : null,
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
            WorkforceHold::EMPLOYEE => StaffAnswer::employee(WorkforceDeployment::query()->with('employee')->find($id)),
            WorkforceHold::DEPARTMENT => ($found = WorkforceDepartment::query()->find($id)) === null ? null : StaffAnswer::named($found),
            default => null,
        };

        return ['id' => $id, 'name' => $named['name'] ?? null, 'name_ar' => $named['name_ar'] ?? null, 'to' => match ($one->scope) {
            WorkforceHold::EMPLOYEE => '/workforce/employees/'.$id.'?office='.$one->office_id,
            WorkforceHold::RUN => '/workforce/work/'.$id.'?office='.$one->office_id,
            WorkforceHold::DEPARTMENT => '/workforce/organisation?department='.$id.'&office='.$one->office_id,
            default => null,
        }];
    }

    /** @return array<string, mixed> */
    public static function reckoning(Reckoning $told): array
    {
        return [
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

            foreach ([self::WORDS, StaffAnswer::WORDS, 'workforce_cost', 'workforce_board', 'workforce_base'] as $catalogue) {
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
            default => 'law',
        };
    }

    private static function pageOf(Approval $one, WorkforceOffice $office): string
    {
        return match (self::centerOf($one)) {
            'workforce' => '/workforce/approvals/'.$one->id.'?office='.$office->id,
            'strategy' => BoardPages::request((int) $one->id, (int) $one->legal_entity_id),
            default => '/legal/approvals?request='.$one->id,
        };
    }
}
