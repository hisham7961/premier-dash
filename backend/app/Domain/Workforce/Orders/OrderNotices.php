<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Orders;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;

/**
 * Tells one person of a piece of work: that it was given to them, that it waits for them, that it is done. Only
 * somebody the office is open to is told, and nobody is told what they did themselves.
 */
final readonly class OrderNotices
{
    /** The stages in which it waits for somebody, with the sentence for each. */
    private const WAITS = ['needs_answer', 'needs_approval', 'blocked', 'failed'];

    public function __construct(private NotificationDispatcher $dispatcher) {}

    public function given(WorkforceOrder $order, Task $task, WorkforceOffice $office, ?User $by): void
    {
        // Work that began in an older center is told of by that center, as it always was.
        $task->kind === OrderWork::KIND && $this->tell($order, $task, $office, NotificationTypes::WORKFORCE_GIVEN, 'given', $task->assigned_to === null ? null : (int) $task->assigned_to, $by, (string) $task->assigned_at?->getTimestamp());
    }

    public function moved(WorkforceOrder $order, Task $task, WorkforceOffice $office, ?User $by): void
    {
        $stage = $order->stage;

        if (in_array($stage->value, self::WAITS, true)) {
            $this->tell($order, $task, $office, NotificationTypes::WORKFORCE_WAITS, $stage->value, $order->responsible_user_id ?? $order->on_behalf_of, $by, (string) $order->lock_version, $stage === Stage::Failed ? 'warning' : 'info');
        }

        if ($stage === Stage::InReview && $order->reviewer_user_id !== null) {
            $this->tell($order, $task, $office, NotificationTypes::WORKFORCE_WAITS, 'in_review', $order->reviewer_user_id, $by, (string) $order->lock_version);
        }

        if (in_array($stage, [Stage::Completed, Stage::Closed], true) && $order->parent_id === null) {
            $this->tell($order, $task, $office, NotificationTypes::WORKFORCE_GIVEN, 'done', $order->asked_by_user_id ?? $order->on_behalf_of, $by, (string) $order->lock_version);
        }
    }

    /** That the day it was promised for is over. Once for each day it is promised for. */
    public function overdue(WorkforceOrder $order, Task $task, WorkforceOffice $office): void
    {
        $this->tell($order, $task, $office, NotificationTypes::WORKFORCE_WAITS, 'overdue', $order->responsible_user_id ?? $order->on_behalf_of, null, (string) $order->due_on?->toDateString(), 'warning');
    }

    private function tell(WorkforceOrder $order, Task $task, WorkforceOffice $office, string $type, string $what, ?int $to, ?User $by, string $mark, string $severity = 'info'): void
    {
        if ($to === null || $to === (int) $by?->id || ($person = OfficesInReach::person($to, (int) $office->id)) === null || OfficesInReach::whyNot($person, (int) $office->id) !== null) {
            return;
        }

        $companies = $office->companyIds();

        $this->dispatcher->dispatch(new Candidate(
            type: $type, companyId: null, dedupeKey: "workforce_order:{$order->id}:{$what}:{$mark}", severity: $severity,
            title: (string) __('workforce_board.notices.'.$what, locale: 'en'), titleAr: (string) __('workforce_board.notices.'.$what, locale: 'ar'),
            body: (string) $task->title, bodyAr: (string) $task->title,
            data: ['order_id' => (int) $order->id, 'office_id' => (int) $office->id], deepLink: '/workforce/work/'.$order->id.'?office='.$office->id,
            onlyForUserId: $to, ageExempt: true, announceOnFirstRun: true, legalEntityId: $companies[0],
            alsoRequires: $order->needs, needsCompanies: array_values(array_unique(array_merge(...array_map(CompanyAuthority::companiesBehind(...), $companies)))),
        ), new DetectionWindow(null, now()->toImmutable()));
    }
}
