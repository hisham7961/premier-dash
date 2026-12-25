<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Work\WhoHasIt;
use App\Domain\Legal\Work\WorkHolder;
use App\Http\Support\LegalDocumentView;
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
    /** What each of them is answered from, for a list to load once. */
    public const RELATIONS = ['requester', 'task.assignee', 'task.completer', 'task.completionDocument.attachment'];

    /** @return array<string, mixed> */
    public static function one(LegalAuditRemediationRequest $row, User $reader): array
    {
        $task = $row->loadMissing(self::RELATIONS)->task;
        $readable = self::mayReadWordsOf($row->requested_by, $reader);

        return [
            'id' => (int) $row->id,
            'state' => (string) $row->state,
            'note' => $readable ? (string) $row->note : null,
            'withheld' => ! $readable,
            'requested_by' => $row->requester?->name,
            'requested_at' => $row->requested_at?->toIso8601String(),
            'task' => $task instanceof Task ? self::work($task, $readable, $reader) : null,
        ];
    }

    /**
     * The work it opened: who has it and by when, and once it is done what was done and the paper that
     * shows it.
     *
     * @return array<string, mixed>
     */
    private static function work(Task $task, bool $readable, User $reader): array
    {
        $said = $task->completion_note !== null;
        $mayRead = self::mayReadWordsOf($task->completed_by, $reader);
        $paper = $task->completionDocument;

        return [
            'id' => (int) $task->id,
            'state' => (string) $task->state,
            'assigned_to' => WhoHasIt::named($task, $reader),
            'who_has_it' => WhoHasIt::of($task, $reader),
            'target_on' => $task->target_on?->toDateString(),
            'completed_by' => WhoHasIt::finishedBy($task, $reader),
            'completed_at' => $task->completed_at?->toIso8601String(),
            'completion_note' => $said && $mayRead ? (string) $task->completion_note : null,
            'completion_note_withheld' => $said && ! $mayRead,
            // Null as well for a paper this reader may not know of.
            'completion_document' => $paper === null ? null : (app(LegalDocumentView::class)->mentions([$paper], $reader)[0] ?? null),
            // Whoever was given it says of their own that it is done. Whoever runs the board says it of
            // any, once they can read what was asked for.
            'hand_on' => WorkHolder::handOn($task, $reader),
            'may_finish' => ! $task->isSettled() && ((int) $task->assigned_to === (int) $reader->id
                || ($readable && $reader->hasPermission(Permissions::LEGAL_MANAGE_OBLIGATIONS))),
        ];
    }

    /** What a person wrote may name people: for a reader who may see those, or for whoever wrote it. */
    public static function mayReadWordsOf(?int $authorId, User $reader): bool
    {
        return $authorId === (int) $reader->id
            || $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES);
    }
}
