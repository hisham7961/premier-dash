<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Contracts;

use App\Models\WorkforceOffice;

/**
 * Where everybody who belongs to an office has their desk. Answered by `provision`; until then nobody has one, the
 * office goes on in lists, and no act of the registry waits for it.
 */
interface Seats
{
    /**
     * Brings the desks in line with who belongs to the office now. Called in the transaction that changed that, after
     * the change. It never throws and never undoes the change: what fails is made up later. Twice changes nothing.
     *
     * @param  string  $why  a code: what changed, such as `deployment_active` or `department_closed`
     */
    public function settle(WorkforceOffice $office, string $why): void;

    /**
     * The layout as it stands, as the engine of the web takes it, and who sits where in it. Null where none was drawn.
     *
     * @return array{layout: array<string, mixed>, seats: list<array{deployment: int|null, person: int|null, room: string, seat: string}>}|null
     */
    public function of(WorkforceOffice $office): ?array;
}
