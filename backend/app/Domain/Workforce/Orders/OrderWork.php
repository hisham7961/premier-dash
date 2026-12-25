<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Orders;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\TaskKind;
use App\Domain\Legal\Work\TaskSubject;
use App\Models\Task;
use App\Models\WorkforceOrder;
use Illuminate\Database\Eloquent\Model;

/** Work that began in the workforce center, on the board every other piece of work stands on. */
final readonly class OrderWork implements TaskSubject
{
    public const KIND = 'workforce.order';

    /**
     * Older work that is done by something that happens outside: a filing, a renewal, a step at an authority, a change in
     * the books. The result of an employee prepares it. That it happened is said by a person, where the task stands.
     */
    private const HAPPENS_OUTSIDE = [
        Task::OBLIGATION_FILING, Task::REGISTRATION_RENEWAL, Task::LIFECYCLE_STAGE, Task::RISK_CORRECTIVE_ACTION, Task::RECALL_ACTION, Task::REPORT_ACTION,
        Task::PRODUCT_FILE_ACTION, Task::AUDIT_REMEDIATION, Task::OUTWARD_ANSWER, Task::GUARDRAIL_ESCALATION,
    ];

    public static function happensOutside(Task $task): bool
    {
        return in_array($task->kind, self::HAPPENS_OUTSIDE, true) || TaskBoard::closesOnEvidence($task);
    }

    public static function kind(): TaskKind
    {
        return new TaskKind(self::KIND, 'Work of the workforce center', 'عمل في مركز القوى العاملة', permission: Permissions::WORKFORCE_VIEW, givenWith: Permissions::WORKFORCE_ASSIGN, opensAgain: true);
    }

    public function scope(Model $record): array
    {
        /** @var WorkforceOrder $record */
        $office = $record->office;

        // Work of one company is filed under it. Work of a group is of its office, and of none of the companies.
        return ['workforce_office_id' => (int) $office->id] + ($office->isOfAGroup() ? [] : ['legal_entity_id' => (int) $office->legal_entity_id]);
    }

    public function title(Model $record): array
    {
        /** @var WorkforceOrder $record */
        $purpose = mb_substr((string) $record->purpose, 0, 255);

        return ['en' => $purpose, 'ar' => $purpose];
    }
}
