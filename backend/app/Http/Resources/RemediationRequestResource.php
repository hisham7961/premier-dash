<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Access\Permissions;
use App\Models\LegalAuditRemediationRequest;
use App\Models\Task;
use App\Models\User;

/**
 * Something somebody asked for about a finding, and where the work it opened stands.
 *
 * The same answer for a finding in the books and for one about a past tax period.
 */
final class RemediationRequestResource
{
    /** @return array<string, mixed> */
    public static function one(LegalAuditRemediationRequest $row, User $reader): array
    {
        $task = $row->loadMissing(['requester', 'task.assignee'])->task;
        $readable = self::mayReadWordsOf($row->requested_by, $reader);

        return [
            'id' => (int) $row->id,
            'state' => (string) $row->state,
            'note' => $readable ? (string) $row->note : null,
            'withheld' => ! $readable,
            'requested_by' => $row->requester?->name,
            'requested_at' => $row->requested_at?->toIso8601String(),
            'task' => $task instanceof Task ? [
                'id' => (int) $task->id,
                'state' => (string) $task->state,
                'assigned_to' => $task->assignee?->name,
                'target_on' => $task->target_on?->toDateString(),
            ] : null,
        ];
    }

    /** What a person wrote may name people: for a reader who may see those, or for whoever wrote it. */
    public static function mayReadWordsOf(?int $authorId, User $reader): bool
    {
        return $authorId === (int) $reader->id
            || $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES);
    }
}
