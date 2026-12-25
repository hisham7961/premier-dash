<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Orders;

use App\Domain\Legal\Work\Assignee;
use App\Domain\Workforce\Who;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;

/** Somebody of an office by the number a page has for them: `d12` for an employee, `u7` for a person. */
final class WhoIsMeant
{
    public static function by(?string $id, WorkforceOffice $office): ?Assignee
    {
        $meant = Who::read($id);

        if ($meant === null) {
            return null;
        }

        if ($meant[0] === 'employee') {
            $employee = WorkforceDeployment::query()->where('office_id', $office->id)->find($meant[1]);

            return $employee === null ? null : Assignee::employee($employee);
        }

        $person = OrderStanding::person($meant[1], $office);

        return $person === null ? null : Assignee::person($person);
    }
}
