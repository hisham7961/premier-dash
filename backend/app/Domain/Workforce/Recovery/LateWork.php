<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Recovery;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Work\WorkIsAbout;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Workforce\Offices\OfficeNotice;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\OrderList;
use App\Domain\Workforce\Orders\OrderWork;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Orders\WhyItStands;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;

/**
 * Whoever answers for work hears on the day it is late. When it still is a day later, or has stood that long because
 * something it waits for does not come, whoever manages the department hears of it as well, once for each promised day.
 */
final readonly class LateWork
{
    public function __construct(private OfficeNotice $notice) {}

    /** @return int how many were told of */
    public function tell(WorkforceOffice $office): int
    {
        $late = OrderList::overdue(WorkforceOrder::query()->where('office_id', $office->id))->where('due_at', '<=', now()->subDay()->utc())->where('due_at', '>=', now()->subDays(7)->utc());
        $waits = WorkforceOrder::query()->where('office_id', $office->id)->whereIn('stage', [Stage::Waiting->value, Stage::Blocked->value])->whereIn('stage_reason', ['after_another', 'what_it_needs_failed', 'what_it_needs_was_called_off', 'what_it_needs_has_no_result'])
            ->where('stage_at', '<=', now()->subDay()->utc())->where('stage_at', '>=', now()->subDays(7)->utc());
        $told = 0;

        foreach (['late' => $late, 'waits_long' => $waits] as $what => $orders) {
            foreach ($orders->with(['deployment', 'task' => static fn ($task) => $task->withoutGlobalScopes()])->orderBy('id')->limit(200)->get() as $order) {
                foreach ($this->managers($office, $order) as $manager) {
                    $told += (int) $this->tellOf($order, $office, $manager, $what);
                }
            }
        }

        return $told;
    }

    private function tellOf(WorkforceOrder $order, WorkforceOffice $office, User $manager, string $what): bool
    {
        $title = $body = [];

        foreach (['en', 'ar'] as $locale) {
            $title[$locale] = (string) __('workforce_ops.notices.'.$what, [], $locale);
            // A manager who may not read the work is told that it is late, and not what it is.
            $isOpen = array_all($order->needs, static fn (string $one): bool => $manager->hasPermission($one)) && ($order->task === null || $order->task->kind === OrderWork::KIND || ! WorkIsAbout::to($manager)->isClosed($order->task));
            $body[$locale] = trim(($isOpen ? (string) $order->task?->title : (string) __('workforce_ops.notices.a_piece_of_work', [], $locale)).'. '.(WhyItStands::said((string) $order->stage_reason, $locale) ?? ''));
        }

        return $this->notice->tell($office, $manager, NotificationTypes::WORKFORCE_TROUBLE, "workforce_order:{$order->id}:{$what}:".($what === 'late' ? $order->due_at->toDateString() : $order->stage_at->toDateString()).':'.$manager->id, $title, $body, '/workforce/work/'.$order->id, ['order_id' => (int) $order->id], 'warning');
    }

    /** @return list<User> of the department and those above it, or whoever may stop the office; not those who heard already */
    private function managers(WorkforceOffice $office, WorkforceOrder $order): array
    {
        $department = $order->department_id ?? $order->deployment?->department_id;
        $heard = $order->responsible_user_id ?? $order->on_behalf_of;

        for ($i = 0; $department !== null && $i < 5; $i++) {
            $one = WorkforceDepartment::query()->find($department, ['id', 'manager_user_id', 'parent_id']);
            $manager = $one?->manager_user_id === null || $one->manager_user_id === $heard ? null : OfficesInReach::person($one->manager_user_id, (int) $office->id);

            if ($manager !== null) {
                return [$manager];
            }

            $department = $one?->parent_id;
        }

        return array_values(array_filter(OfficeNotice::whoHolds($office, [Permissions::WORKFORCE_STOP]), static fn (User $one): bool => $one->id !== $heard));
    }
}
