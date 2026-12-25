<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceMeeting as M;
use App\Models\WorkforceMeetingPerson;
use App\Models\WorkforceOffice;
use Illuminate\Database\Eloquent\Builder;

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
        $leads = $meeting->called_by === (int) $reader->id || ($mine !== null && $holds(Permissions::WORKFORCE_PLAN));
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
            // A decision counts once somebody who may review said so, also after the meeting.
            'decide' => [($mine !== null || $leads) && $holds(Permissions::WORKFORCE_REVIEW), in_array($meeting->state, [M::OPEN, M::ENDED], true)],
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

    /** @return Builder<M> the meetings this reader may open, in the offices in scope */
    public static function openTo(User $reader): Builder
    {
        $context = app(OfficeContext::class);
        $office = $context->office();

        return M::query()->when($office === null || ! OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_VIEW_AUDIT, $office), static fn (Builder $any): Builder => $any->where(static fn (Builder $one): Builder => $one
            ->where('called_by', $reader->id)->orWhereIn('id', WorkforceMeetingPerson::query()->where('user_id', $reader->id)->select('meeting_id'))));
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

        return ['kind' => $kind, 'id' => (int) $id, 'title' => $order['title'] ?? $department?->name_en, 'title_ar' => $department?->name_ar, 'to' => $order['to'] ?? null];
    }

    public static function page(M $meeting): string
    {
        return '/workforce/meetings/'.$meeting->id.'?office='.$meeting->office_id;
    }
}
