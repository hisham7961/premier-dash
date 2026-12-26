<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Offices;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Access\SwitchOfACenter;
use App\Domain\Notifications\CentersThatAreOff;
use App\Domain\Support\ReadOnce;
use App\Models\User;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;

/**
 * Whether the workforce is on: for the installation, and then for each office by itself. It is off until somebody
 * turns it on. Off, every record is kept and everything outside the center goes on as before.
 */
final readonly class WorkforceSwitch implements CentersThatAreOff
{
    /** The code of every refusal because of it. */
    public const OFF = 'off';

    private SwitchOfACenter $center;

    public function __construct(AuditLogger $audit)
    {
        $this->center = new SwitchOfACenter('workforce', $audit);
    }

    public function isOn(): bool
    {
        return $this->center->isOn();
    }

    public function isOff(string $permission): bool
    {
        return str_starts_with($permission, 'workforce.') && ! $this->isOn();
    }

    /** Whether it can be opened: a paused or stopped office is on, and what stands in it is read. */
    public function isOnFor(WorkforceOffice $office): bool
    {
        return $office->state !== WorkforceOffice::OFF && $this->isOn();
    }

    /** Whether work may begin or go on in it: it is on, and nobody has paused or stopped it. */
    public function worksFor(WorkforceOffice $office): bool
    {
        return $office->state === WorkforceOffice::ON && $this->isOn() && ! $this->isStoppedEverywhere();
    }

    /** Somebody stopped everything. What is on record is read as before, and no work goes on. */
    public function isStoppedEverywhere(): bool
    {
        return ReadOnce::of('everything is stopped', static fn (): bool => WorkforceHold::query()->whateverTheOffice()->standing()->where('scope', WorkforceHold::EVERYTHING)->exists());
    }

    /** @return array{on: bool, since: string|null, by: int|null, reason: string|null} */
    public function center(): array
    {
        return $this->center->told();
    }

    /** Whether there is no office this reader could open now. */
    public function isOffFor(User $reader): bool
    {
        return ! $this->isOn() || OfficesInReach::of($reader) === [];
    }

    /** @return list<string> what stands in the way, in the keys of `workforce_base.problems` */
    public function turn(bool $on, User $by, ?string $reason = null): array
    {
        if (! $by->hasPermission(Permissions::WORKFORCE_ADMINISTER)) {
            return ['not_permitted'];
        }

        $this->center->turn($on, $by, $reason);

        return [];
    }
}
