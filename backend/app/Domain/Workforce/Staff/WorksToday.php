<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Staff;

use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;

/**
 * Whether an employee may work today, whatever its state says: between its first and its last day on the clock of
 * the office, and only while a person who reaches the office answers for it. Asked wherever work begins
 * ({@see WorkforceDeployment::isAtWork()}), before it is set to work, and by the sweep that suspends.
 */
final readonly class WorksToday
{
    /** What does not pass by itself. @var list<string> */
    public const OVER = ['its_time_is_over', 'nobody_answers_for_it'];

    public function __construct(private OfficeClock $clock) {}

    /** @return list<string> in the keys of `workforce_staff.problems` */
    public function whyNot(WorkforceDeployment $one, ?WorkforceOffice $office = null): array
    {
        $office ??= WorkforceOffice::query()->whateverTheOffice()->with('members')->findOrFail($one->office_id);
        $today = $this->clock->today($office)->toDateString();

        return array_keys(array_filter([
            'begins_later' => $one->from_on !== null && $one->from_on->toDateString() > $today,
            'its_time_is_over' => $one->until_on !== null && $one->until_on->toDateString() < $today,
            'nobody_answers_for_it' => ! OfficesInReach::reaches($one->responsible, $office),
        ]));
    }
}
