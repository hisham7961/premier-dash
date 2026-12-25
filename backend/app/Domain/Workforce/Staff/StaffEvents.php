<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Staff;

use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Events\EventType;
use App\Domain\Workforce\Events\OfficeEvent;
use App\Domain\Workforce\Events\OfficeEvents;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceEventReason;
use App\Models\WorkforceOffice;
use Illuminate\Support\Facades\Lang;

/**
 * What is told of an employee, whoever's desk it happened at, so that its history has it whichever way it came: what
 * happened, and beside it why, where a person said so.
 */
final readonly class StaffEvents
{
    public function __construct(private OfficeEvents $events) {}

    public function tell(WorkforceOffice $office, OfficeEvent $event, ?string $why = null): void
    {
        $told = $this->events->tell($office, $event);

        // A key of the platform is no word of a person, and stands in the facts.
        if (trim((string) $why) !== '' && $told->actor_kind === Actor::PERSON && ! self::isAKey($why)) {
            WorkforceEventReason::query()->create(['office_id' => $office->id, 'seq' => $told->seq, 'deployment_id' => $told->deployment_id, 'said' => mb_substr(trim((string) $why), 0, 1000)]);
        }
    }

    /** Whether a reason is one of the platform, which is told in both languages. */
    public static function isAKey(?string $why): bool
    {
        return $why !== null && preg_match('/^[a-z_]+$/D', $why) === 1 && Lang::has('workforce_staff.reasons.'.$why, 'en', false);
    }

    /**
     * Another place: what of it changed, and nothing of what stayed.
     *
     * @param  array<string, mixed>  $was  the place before, by {@see StaffPlaces::KEYS}
     * @param  bool|null  $leads  that it leads a department from now on, or no longer, where that changed
     * @param  string|null  $because  a key of the platform, where it came of something that happened to somebody else
     */
    public static function placed(WorkforceDeployment $row, array $was, User $by, ?bool $leads = null, ?string $because = null): OfficeEvent
    {
        $is = StaffPlaces::of($row);
        $changed = static fn (string ...$keys): bool => array_any($keys, static fn (string $key): bool => (string) ($was[$key] ?? null) !== (string) $is[$key]);

        return self::place((int) $row->id, $was['department_id'] ?? null, $is['department_id'], $by, [
            'manager_changed' => $changed('manager_user_id', 'manager_deployment_id'), 'reviewer_changed' => $changed('reviewer_user_id', 'reviewer_deployment_id'),
            'responsible_changed' => $changed('responsible_user_id'), 'days_changed' => $changed('from_on', 'until_on'), 'leads' => $leads, 'why' => $because,
        ]);
    }

    /** Somebody leads a department from now on, or no longer. */
    public static function leads(int $employee, int $department, bool $leads, User $by, ?string $because = null): OfficeEvent
    {
        return self::place($employee, $department, $department, $by, ['leads' => $leads, 'why' => $because]);
    }

    /** @param  array<string, bool|string|null>  $facts */
    public static function place(int $employee, mixed $from, mixed $to, User $by, array $facts = []): OfficeEvent
    {
        return new OfficeEvent(EventType::DeploymentPlaced, Actor::person($by), deployment: $employee, department: $to === null ? null : (int) $to, facts: [
            ...['department_from' => $from === null ? null : (int) $from, 'manager_changed' => false, 'reviewer_changed' => false, 'responsible_changed' => false, 'days_changed' => false], ...array_filter($facts, static fn (mixed $one): bool => $one !== null),
        ]);
    }
}
