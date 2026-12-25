<?php

declare(strict_types=1);

namespace App\Domain\Workforce;

use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOrder;

/**
 * Somebody as every page of the center shows them: an employee is `ai` with the number `d12`, a person is `human`
 * with the number `u7`. Told inside the door of their office.
 */
final class Who
{
    /** @return array<string, mixed>|null */
    public static function employee(?WorkforceDeployment $one): ?array
    {
        $employee = $one?->employee;

        return $employee === null ? null : [
            'id' => 'd'.$one->id, 'being' => 'ai', 'name' => (string) $employee->name_en, 'name_ar' => (string) $employee->name_ar, 'title' => (string) $employee->title_en, 'title_ar' => (string) $employee->title_ar,
            'department' => $one->department?->name_en, 'department_ar' => $one->department?->name_ar, 'look' => ['cast' => $employee->look['cast'] ?? null], 'state' => $one->state, 'to' => self::pageOfEmployee($one),
        ];
    }

    /** @return array<string, mixed>|null */
    public static function person(?User $one): ?array
    {
        return $one === null ? null : [
            'id' => 'u'.$one->id, 'being' => 'human', 'name' => (string) $one->name, 'name_ar' => null, 'title' => null, 'title_ar' => null,
            'department' => null, 'department_ar' => null, 'look' => ['cast' => null], 'state' => null, 'to' => self::pageOfPerson((int) $one->id),
        ];
    }

    /** @return array{0: 'employee'|'person', 1: int}|null who is meant by `d12` or `u7` */
    public static function read(?string $id): ?array
    {
        return preg_match('/^([du])([1-9]\d{0,14})$/D', (string) $id, $of) === 1 ? [$of[1] === 'd' ? 'employee' : 'person', (int) $of[2]] : null;
    }

    public static function pageOfOrder(WorkforceOrder $order): string
    {
        return '/workforce/work/'.$order->id.'?office='.$order->office_id;
    }

    public static function pageOfEmployee(WorkforceDeployment $one): string
    {
        return '/workforce/employees/'.$one->id.'?office='.$one->office_id;
    }

    public static function pageOfPerson(int $user): string
    {
        return '/workforce/people/'.$user;
    }
}
