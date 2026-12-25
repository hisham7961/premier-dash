<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Missing;

use App\Domain\Workforce\Contracts\Projection;
use App\Domain\Workforce\Contracts\Seats;
use App\Domain\Workforce\Contracts\StateMapping;
use App\Domain\Workforce\Office\Stands;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePerson;

/** While nobody draws the office, nobody is in the picture, nobody has a desk and no state is told. */
final readonly class NothingDrawn implements Projection, Seats, StateMapping
{
    private const WHY = 'office_is_not_drawn';

    public function now(WorkforceOffice $office, User $reader): array
    {
        return ['seq' => $office->last_seq, 'as_of' => now()->utc()->toIso8601String(), 'poll_after' => 20,
            'office' => ['id' => (int) $office->id, 'kind' => $office->kind, 'state' => $office->state, 'holds' => []],
            'layout' => null, 'figures' => [], 'gatherings' => [], 'counts' => null, 'why' => self::WHY];
    }

    public function after(WorkforceOffice $office, User $reader, int $seq, ?string $known = null): array
    {
        return ['seq' => $office->last_seq, 'resync' => $seq !== $office->last_seq, 'poll_after' => 20, 'events' => [], 'figures' => [], 'gone' => [], 'gatherings' => [], 'counts' => null, 'why' => self::WHY];
    }

    public function ofAnEmployee(WorkforceDeployment $deployment, User $reader): Stands
    {
        return Stands::unknown(self::WHY);
    }

    public function ofAPerson(WorkforcePerson $person, User $reader): Stands
    {
        return Stands::unknown(self::WHY);
    }

    public function settle(WorkforceOffice $office, string $why): void {}

    public function of(WorkforceOffice $office): ?array
    {
        return null;
    }
}
