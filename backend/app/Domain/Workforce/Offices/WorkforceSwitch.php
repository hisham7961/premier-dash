<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Offices;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Notifications\CentersThatAreOff;
use App\Domain\Support\ReadOnce;
use App\Models\AppSetting;
use App\Models\User;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;
use Illuminate\Support\Facades\DB;

/**
 * Whether the workforce is on: for the installation, and then for each office by itself. It is off until somebody
 * turns it on. Off, every record is kept and everything outside the center goes on as before.
 */
final readonly class WorkforceSwitch implements CentersThatAreOff
{
    /** The code of every refusal because of it. */
    public const OFF = 'off';

    private const SETTING = 'workforce.center';

    public function __construct(private AuditLogger $audit) {}

    public function isOn(): bool
    {
        return ($this->center()['on'] ?? false) === true;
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
        return ReadOnce::of('the switch of the center', static fn (): ?array => AppSetting::get(self::SETTING)) ?? ['on' => false, 'since' => null, 'by' => null, 'reason' => null];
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

        DB::transaction(function () use ($on, $by, $reason): void {
            // Two at once settle it one after the other, and the second one changes nothing.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', [self::SETTING]);

            if ($this->isOn() === $on) {
                return;
            }

            AppSetting::set(self::SETTING, ['on' => $on, 'since' => now()->toIso8601String(), 'by' => (int) $by->id, 'reason' => $reason], 'workforce', userId: (int) $by->id);
            $this->audit->log($on ? 'workforce.center.turned_on' : 'workforce.center.turned_off', actor: $by);
        });

        return [];
    }
}
