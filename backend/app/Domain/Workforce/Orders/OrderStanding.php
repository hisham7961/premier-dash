<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Orders;

use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;

/** Whether a piece of work may go on today, by today's rights and states and not by those it was given under. */
final readonly class OrderStanding
{
    /** The office rests. The work keeps its place and goes on with it. */
    public const OFFICE_RESTS = 'the_office_rests';

    public const PERSON_IS_GONE = 'the_person_behind_it_is_gone';

    public const NOT_AT_WORK = 'the_employee_is_not_at_work';

    public const NOBODY_HAS_IT = 'nobody_has_it';

    public function __construct(private WorkforceSwitch $switch) {}

    /** Why it may not be worked on now, or null. */
    public function whyNot(WorkforceOrder $order, WorkforceOffice $office): ?string
    {
        return match (true) {
            OfficesInReach::person($order->on_behalf_of, (int) $office->id) === null => self::PERSON_IS_GONE,
            $order->deployment_id !== null && ! $this->isAtWork($order) => self::NOT_AT_WORK,
            ! $this->switch->worksFor($office) => self::OFFICE_RESTS,
            default => null,
        };
    }

    /** Whether it has to be put down, and not only to wait until its office goes on. */
    public static function stops(string $why): bool
    {
        return $why !== self::OFFICE_RESTS;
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
