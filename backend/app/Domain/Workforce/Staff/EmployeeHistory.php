<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Staff;

use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Events\EventType;
use App\Domain\Workforce\Quality\AdviceTaken;
use App\Models\User;
use App\Models\WorkforceAdviceTaken;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceEvent;
use App\Models\WorkforceEventReason;
use App\Models\WorkforceHold;

/**
 * What happened to an employee in its office: begun, promoted, moved, paused, retired and brought back, each with who
 * did it and why. It is read from the events of the office, which are kept as they were written.
 */
final class EmployeeHistory
{
    private const TOLD = [
        EventType::DeploymentStage, EventType::DeploymentPlaced, EventType::DeploymentRenamed, EventType::VersionStage, EventType::HoldPlaced, EventType::HoldLifted, EventType::SeatChanged,
    ];

    /**
     * @param  int|null  $before  the number of the event the last answer ended with
     * @return array{rows: list<array{event: WorkforceEvent, by: WorkforceDeployment|User|null, said: string|null, advice: WorkforceAdviceTaken|null, level: int|null, department: WorkforceDepartment|null, department_from: WorkforceDepartment|null}>, more: bool} the latest first
     */
    public static function of(WorkforceDeployment $deployment, ?int $before, int $most): array
    {
        $found = WorkforceEvent::query()->where('deployment_id', $deployment->id)->whereIn('type', array_column(self::TOLD, 'value'))
            // A desk that was left because of a move is told with the move.
            ->where(static fn ($any) => $any->where('type', '<>', EventType::SeatChanged->value)->orWhere('actor_kind', Actor::PERSON))
            ->when($before !== null, static fn ($events) => $events->where('seq', '<', $before))->orderByDesc('seq')->limit($most + 1)->get();
        $events = $found->take($most);
        $said = WorkforceEventReason::query()->where('deployment_id', $deployment->id)->whereIn('seq', $events->pluck('seq'))->pluck('said', 'seq');
        $people = User::query()->withTrashed()->whereKey($events->where('actor_kind', Actor::PERSON)->pluck('actor_id')->unique()->all())->get()->keyBy('id');
        $employees = WorkforceDeployment::query()->with('employee')->whereKey($events->where('actor_kind', Actor::EMPLOYEE)->pluck('actor_id')->unique()->all())->get()->keyBy('id');
        $departments = WorkforceDepartment::query()->whereKey($events->flatMap(static fn (WorkforceEvent $one): array => [$one->department_id, $one->facts['department_from'] ?? null])->filter()->unique()->all())->get()->keyBy('id');
        $levels = WorkforceDeploymentVersion::query()->where('deployment_id', $deployment->id)->get(['number', 'terms'])->mapWithKeys(static fn (WorkforceDeploymentVersion $one): array => [$one->number => Terms::read($one->terms)->level]);
        $holds = WorkforceHold::query()->whereKey($events->pluck('facts.hold')->filter()->all())->get()->keyBy('id');

        $advice = AdviceTaken::behind($deployment, $events->pluck('seq'));

        return ['more' => $found->count() > $most, 'rows' => $events->map(static fn (WorkforceEvent $one): array => [
            'event' => $one, 'by' => $one->actor_kind === Actor::EMPLOYEE ? $employees->get($one->actor_id) : $people->get($one->actor_id),
            'said' => $said[$one->seq] ?? ($one->type === EventType::HoldPlaced ? $holds->get($one->facts['hold'] ?? 0)?->why : null),
            // The advice it was carried out about.
            'advice' => $advice->get($one->seq),
            'level' => $levels[$one->facts['number'] ?? $one->facts['version'] ?? 0] ?? null,
            // Where it stood and stands, only of one that went elsewhere; and which department it leads or leads no longer.
            'department' => $one->type === EventType::DeploymentPlaced && (self::isElsewhere($one) || ($one->facts['leads'] ?? null) !== null) ? $departments->get($one->department_id) : null,
            'department_from' => self::isElsewhere($one) ? $departments->get($one->facts['department_from'] ?? 0) : null,
        ])->values()->all()];
    }

    private static function isElsewhere(WorkforceEvent $one): bool
    {
        return (int) ($one->facts['department_from'] ?? 0) !== (int) $one->department_id;
    }
}
