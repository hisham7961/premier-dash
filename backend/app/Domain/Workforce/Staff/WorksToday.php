<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Staff;

use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use Illuminate\Database\Eloquent\Collection as Rows;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Whether an employee may work today, whatever its state says: between its first and its last day on the clock of
 * the office, and only while a person who is still here answers for it; the assistant of one person only while that
 * person is here as well. Asked wherever work begins
 * ({@see WorkforceDeployment::isAtWork()}), before it is set to work, and by the sweep that suspends.
 */
final readonly class WorksToday
{
    /** What does not pass by itself. @var list<string> */
    public const OVER = ['its_time_is_over', 'its_person_is_not_here', 'nobody_answers_for_it'];

    public function __construct(private OfficeClock $clock, private StillHere $here) {}

    /**
     * Looks up for all of these at once who answers for them and what those people reach.
     *
     * @param  iterable<WorkforceDeployment>  $staff
     */
    public static function ahead(iterable $staff): void
    {
        if (ReadOnce::isGoingOn()) {
            $all = (new Rows([...$staff]))->loadMissing(['responsible', 'employee.assistantOf']);
            OfficesInReach::ahead([...$all->pluck('responsible'), ...$all->pluck('employee.assistantOf')]);
        }
    }

    /** @return list<string> in the keys of `workforce_staff.problems` */
    public function whyNot(WorkforceDeployment $one, ?WorkforceOffice $office = null): array
    {
        $office ??= WorkforceOffice::asItIs((int) $one->office_id) ?? throw (new ModelNotFoundException)->setModel(WorkforceOffice::class, [$one->office_id]);
        $employee = $one->loadMissing('employee.assistantOf')->employee;
        $today = $this->clock->today($office)->toDateString();

        return array_keys(array_filter([
            'begins_later' => $one->from_on !== null && $one->from_on->toDateString() > $today,
            'its_time_is_over' => $one->until_on !== null && $one->until_on->toDateString() < $today,
            'its_person_is_not_here' => $employee?->for_user_id !== null && ! $this->here->is($employee->assistantOf, $office),
            'nobody_answers_for_it' => ! $this->here->is($one->responsible, $office),
        ]));
    }
}
