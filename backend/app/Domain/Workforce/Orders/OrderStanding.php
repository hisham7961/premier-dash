<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Orders;

use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Workforce\Governance\HoldsInForce;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use DateTimeInterface;

/** Whether a piece of work may go on today, by today's rights and states and not by those it was given under. */
final readonly class OrderStanding
{
    /** The office rests. The work keeps its place and goes on with it. */
    public const OFFICE_RESTS = 'the_office_rests';

    /** It, its employee, its department or its schedule was put to rest. It keeps its place as well. */
    public const HELD = 'it_is_held';

    public const PERSON_IS_GONE = 'the_person_behind_it_is_gone';

    public const NOT_AT_WORK = 'the_employee_is_not_at_work';

    /** Whoever has it with their own hands no longer reaches it. */
    public const HOLDER_IS_GONE = 'the_person_who_has_it_is_gone';

    public const NOBODY_HAS_IT = 'nobody_has_it';

    /** What puts work down for as long as it holds: once somebody is there again, it goes on. */
    public const ENDS_WITH_WHO_IS_THERE = [self::PERSON_IS_GONE, self::NOT_AT_WORK, self::HOLDER_IS_GONE];

    public function __construct(private WorkforceSwitch $switch, private HoldsInForce $holds) {}

    /** Why it may not be worked on now, or null. */
    public function whyNot(WorkforceOrder $order, WorkforceOffice $office): ?string
    {
        return match (true) {
            OfficesInReach::person($order->on_behalf_of, (int) $office->id) === null => self::PERSON_IS_GONE,
            // An employee whom somebody paused rests like the rest of what is held, and goes on with it.
            $order->deployment_id !== null && ! $this->isAtWork($order) && $this->holds->onTheWork($order) === null => self::NOT_AT_WORK,
            $order->deployment_id === null && $this->isWithSomebodyGone($order, $office) => self::HOLDER_IS_GONE,
            default => $this->whyItRests($order, $office),
        };
    }

    public function whyItRests(WorkforceOrder $order, WorkforceOffice $office): ?string
    {
        return match (true) {
            $this->rests($office) => self::OFFICE_RESTS,
            $this->holds->onTheWork($order) !== null => self::HELD,
            default => null,
        };
    }

    /** @param  DateTimeInterface|null  $began  when it was begun, where it lay by since then */
    public function wasStoppedSince(WorkforceOrder $order, ?DateTimeInterface $began = null): bool
    {
        return $this->holds->stoppedSince($order, $began ?? $order->stage_at ?? $order->created_at) !== null;
    }

    /** Whether it has to be put down, and not only to wait until its office goes on. */
    public static function stops(string $why): bool
    {
        return ! self::waits($why);
    }

    /** It goes on in its place once what rests goes on. */
    public static function waits(?string $why): bool
    {
        return in_array($why, [self::OFFICE_RESTS, self::HELD], true);
    }

    public function rests(WorkforceOffice $office): bool
    {
        return ! $this->switch->worksFor($office);
    }

    /** Work of an older center stays with whoever that center lets have it, whether they reach the office or not. */
    private function isWithSomebodyGone(WorkforceOrder $order, WorkforceOffice $office): bool
    {
        $task = Task::query()->withoutGlobalScopes()->find($order->task_id);

        if ($task?->assigned_to === null) {
            return false;
        }

        if ($task->kind === OrderWork::KIND) {
            return self::person((int) $task->assigned_to, $office) === null;
        }

        $person = User::query()->where('is_active', true)->find($task->assigned_to);

        return $person === null || TaskBoard::keepsFrom($task, $person) !== [];
    }

    private function isAtWork(WorkforceOrder $order): bool
    {
        return WorkforceDeployment::query()->find($order->deployment_id)?->isAtWork() === true;
    }

    /** Somebody in this office by a number, or null where they do not reach it now. */
    public static function person(?int $number, WorkforceOffice $office): ?User
    {
        return OfficesInReach::person($number, (int) $office->id);
    }
}
