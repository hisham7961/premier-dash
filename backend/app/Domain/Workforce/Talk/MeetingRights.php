<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Domain\Access\Permissions;
use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\OrderMoves;
use App\Domain\Workforce\Staff\StillHere;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceMeeting as M;
use App\Models\WorkforceMeetingPerson;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceProject;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as Query;

/**
 * What one person may do with one meeting, and what of it can be done as it stands. Whoever is asked into it, leads it
 * or reads the trail of the office may open it. Everybody else in the office learns that a room is taken, and no more.
 */
final readonly class MeetingRights
{
    /** @param  array<string, array{0: bool, 1: bool}>  $acts  whether it is theirs to do, and whether it can happen now */
    private function __construct(private array $acts, public bool $isInIt, public bool $leads) {}

    public static function of(M $meeting, User $reader, WorkforceOffice $office): self
    {
        $mine = WorkforceMeetingPerson::query()->where('meeting_id', $meeting->id)->where('user_id', $reader->id)->first();
        $holds = static fn (string $right): bool => OfficesInReach::holdsFor($reader, $right, $office);
        // Whoever called it may be gone. Then whoever governs the office leads it, so that it does not stand for ever.
        $leads = $meeting->called_by === (int) $reader->id || ($mine !== null && $holds(Permissions::WORKFORCE_PLAN))
            || ($holds(Permissions::WORKFORCE_GOVERN) && ! app(StillHere::class)->is(User::query()->find($meeting->called_by), $office));
        $isOpen = $meeting->state === M::OPEN;
        $isThere = $mine?->did() === 'joined';
        $isComing = in_array($meeting->state, [M::PLANNED, M::OPEN], true);
        $assigns = $holds(Permissions::WORKFORCE_ASSIGN);

        return new self([
            'agree' => [$leads && $assigns, $meeting->state === M::ASKED],
            'decline' => [$leads, $meeting->state === M::ASKED],
            'open' => [$leads && $assigns, $meeting->state === M::PLANNED],
            'move' => [$leads, $meeting->state === M::PLANNED],
            'join' => [$mine !== null, $isOpen && ! $isThere],
            'leave' => [$mine !== null, $isOpen && $isThere],
            'write' => [$mine !== null, $isOpen && $isThere],
            'invite' => [$leads, $isComing],
            'ask_an_employee' => [$leads && $assigns, $isOpen],
            // A point nobody acted on is taken back by whoever laid it before the meeting, also after its end. Where they
            // are gone, or an employee laid it, whoever leads the meeting does.
            'take_back' => [$mine !== null || $leads, ($isOpen && ($isThere || $leads)) || $meeting->state === M::ENDED],
            'take_back_for_another' => [$leads, $isOpen || $meeting->state === M::ENDED],
            // A decision counts once somebody who may review said so, also after the meeting. The owner stands over all of it.
            'decide' => [($mine !== null || $leads || $reader->actsAsOwner()) && $holds(Permissions::WORKFORCE_REVIEW), in_array($meeting->state, [M::OPEN, M::ENDED], true)],
            'give' => [($mine !== null || $leads) && $assigns, in_array($meeting->state, [M::OPEN, M::ENDED], true)],
            'end' => [$leads || $holds(Permissions::WORKFORCE_STOP), $isOpen],
            'call_off' => [$leads, $meeting->state === M::PLANNED],
            // Said again where something was decided or given since.
            'confirm' => [$leads, $meeting->state === M::ENDED && ($meeting->confirmed_at === null || $meeting->confirmed_digest !== Minutes::digest($meeting))],
        ], $mine !== null, $leads);
    }

    /** @return list<string> */
    public function acts(): array
    {
        return array_keys(array_filter($this->acts, static fn (array $one): bool => $one[0] && $one[1]));
    }

    public function whyNot(string $act): ?string
    {
        return match (true) {
            ! $this->acts[$act][0] => 'not_yours_to_do',
            ! $this->acts[$act][1] => $act === 'write' && $this->acts['join'][1] ? 'join_first' : 'this_cannot_happen_now',
            default => null,
        };
    }

    /** Rights that open work and meetings to somebody who has no part in them: whoever approves, and whoever reads the trail. */
    private const array THAT_OPEN = [Permissions::WORKFORCE_GOVERN, Permissions::WORKFORCE_VIEW_AUDIT];

    /**
     * Which of these rights a reader needed to be told of this work, so that an answer that names it closes with them.
     *
     * @param  Collection<int, WorkforceOrder>|list<int>  $orders
     * @return list<string>
     */
    public static function behindWork(Collection|array $orders, User $reader): array
    {
        $ids = $orders instanceof Collection ? $orders->modelKeys() : $orders;

        return self::behind($ids, static fn (array $rights): int => WorkforceOrder::query()->whateverItNeeds()->whereKey($ids)->where(static fn (Builder $any): Builder => self::amongWork($any, $reader, $rights))->count());
    }

    /**
     * @param  list<int>  $meetings
     * @return list<string>
     */
    public static function behindMeetings(array $meetings, User $reader): array
    {
        return self::behind($meetings, static fn (array $rights): int => self::among(M::query()->whereKey($meetings), $reader, $rights)->count());
    }

    /**
     * @param  array<int, int>  $ids
     * @param  Closure(list<string>): int  $open  how many of them are open with these rights alone
     * @return list<string>
     */
    private static function behind(array $ids, Closure $open): array
    {
        $all = count($ids);

        if ($all === 0 || $open([]) === $all) {
            return [];
        }

        $needed = array_values(array_filter(self::THAT_OPEN, static fn (string $right): bool => $open(array_values(array_diff(self::THAT_OPEN, [$right]))) < $all));

        // Each would do without the other: nobody can say later which of them it was, so both are kept.
        return $needed === [] ? self::THAT_OPEN : $needed;
    }

    /** @return Builder<M> the meetings this reader may open, in the offices in scope */
    public static function openTo(User $reader): Builder
    {
        return self::among(M::query(), $reader);
    }

    /**
     * Narrows work to what this reader may be told of where a meeting gave it: its title and its question say what the
     * meeting is about. Besides whoever may open the meeting it is told to whoever has a part in that work: who asked for
     * it, does it, answers for it, looks at it or has to approve it now.
     *
     * @param  Builder<WorkforceOrder>  $any  a condition of its own on orders
     * @param  list<string>  $rights  of whoever has no part in it, as far as they are asked about
     * @return Builder<WorkforceOrder>
     */
    public static function amongWork(Builder $any, User $reader, array $rights = self::THAT_OPEN): Builder
    {
        $of = $any->qualifyColumn(...);
        $any->whereNull($of('meeting_id'));

        foreach (['asked_by_user_id', 'on_behalf_of', 'responsible_user_id', 'reviewer_user_id'] as $part) {
            $any->orWhere($of($part), $reader->id);
        }

        return $any
            ->orWhereIn($of('task_id'), Task::query()->withoutGlobalScopes()->where('assigned_to', $reader->id)->select('id'))
            ->orWhereExists(static fn (Query $its): Query => $its->selectRaw('1')->from('workforce_reviews as look')->whereColumn('look.order_id', $of('id'))->where('look.reviewer_user_id', $reader->id))
            ->when(in_array(Permissions::WORKFORCE_GOVERN, $rights, true), static fn (Builder $its): Builder => $its->orWhere(static fn (Builder $asked): Builder => $asked->where($of('awaits'), OrderMoves::APPROVAL)->whereIn($of('office_id'), self::officesWith(Permissions::WORKFORCE_GOVERN, $reader))))
            ->orWhereIn($of('meeting_id'), self::among(M::query()->withoutGlobalScopes(), $reader, $rights)->select('id'));
    }

    /**
     * @param  Builder<M>  $meetings
     * @param  list<string>  $rights
     * @return Builder<M>
     */
    private static function among(Builder $meetings, User $reader, array $rights = self::THAT_OPEN): Builder
    {
        return $meetings->where(static fn (Builder $any): Builder => $any->where('called_by', $reader->id)
            ->orWhereIn('id', WorkforceMeetingPerson::query()->withoutGlobalScopes()->where('user_id', $reader->id)->select('meeting_id'))
            ->when(in_array(Permissions::WORKFORCE_VIEW_AUDIT, $rights, true), static fn (Builder $its): Builder => $its->orWhereIn('office_id', self::officesWith(Permissions::WORKFORCE_VIEW_AUDIT, $reader))));
    }

    /** @return list<int> of the office in scope, or of all that are open to them where none is */
    private static function officesWith(string $permission, User $reader): array
    {
        $here = app(OfficeContext::class)->office();
        $holds = static fn (WorkforceOffice $one): bool => OfficesInReach::holdsFor($reader, $permission, $one);
        $open = $here !== null ? [] : OfficesInReach::of($reader);

        if ($here !== null || $open === []) {
            return $here !== null && $holds($here) ? [(int) $here->id] : [];
        }

        return ReadOnce::of("offices where {$reader->id} holds {$permission}", static fn (): array => WorkforceOffice::query()->whateverTheOffice()->with('members')
            ->whereKey($open)->get()->filter($holds)->map(static fn (WorkforceOffice $one): int => (int) $one->id)->values()->all());
    }

    /**
     * What a meeting is about, by its name where this reader may open it.
     *
     * @return array{kind: string, id: int, title: string|null, title_ar: string|null, to: string|null}|null
     */
    public static function about(M $meeting, User $reader): ?array
    {
        [$kind, $id] = match (true) {
            $meeting->order_id !== null => ['order', $meeting->order_id],
            $meeting->project_id !== null => ['project', $meeting->project_id],
            $meeting->department_id !== null => ['department', $meeting->department_id],
            default => [null, 0],
        };

        if ($kind === null) {
            return null;
        }

        $order = $kind === 'order' ? app(WhatItPointsTo::class)->shown([['kind' => 'order', 'id' => (int) $id]], $reader)[0] : null;
        $department = $kind === 'department' ? WorkforceDepartment::query()->find($id) : null;
        // Whoever may look into the office may open its projects, and is here by that right already.
        $project = $kind === 'project' ? WorkforceProject::query()->where('office_id', $meeting->office_id)->find($id, ['id', 'title', 'office_id']) : null;

        return ['kind' => $kind, 'id' => (int) $id, 'title' => $order['title'] ?? $department->name_en ?? $project?->title, 'title_ar' => $department?->name_ar, 'to' => $order['to'] ?? ($project === null ? null : '/workforce/projects/'.$project->id.'?office='.$meeting->office_id)];
    }

    public static function page(M $meeting): string
    {
        return '/workforce/meetings/'.$meeting->id.'?office='.$meeting->office_id;
    }
}
