<?php

declare(strict_types=1);

namespace App\Domain\Legal\Audit;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\Work\TaskBoard;
use App\Models\BooksAuditFinding;
use App\Models\LegalAuditFinding;
use App\Models\LegalAuditRemediationRequest;
use App\Models\LegalEntity;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Asking for what an audit found to be put right in the system it was found in.
 *
 * A request is a finding, somebody's words and a task. It always begins as `requested`: whether it
 * is done is said on the task by whoever did it, and never by the person asking. Nothing is sent
 * anywhere and there is no field for a correction.
 */
final class RemediationRequests
{
    public function __construct(
        private readonly TaskBoard $tasks = new TaskBoard,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    /**
     * @return array{0: ?LegalAuditRemediationRequest, 1: list<string>}
     */
    public function open(
        LegalEntity $entity,
        LegalAuditFinding|BooksAuditFinding $finding,
        string $note,
        User $by,
        ?User $assignTo = null,
        ?string $targetOn = null,
    ): array {
        $note = trim($note);

        if ($note === '') {
            return [null, ['note_is_blank']];
        }

        DB::beginTransaction();

        try {
            [$request, $task, $problems] = $this->write($entity, $finding, $note, $by, $assignTo, $targetOn);
        } catch (Throwable $failure) {
            DB::rollBack();

            throw $failure;
        }

        if (! $task instanceof Task) {
            // A request nobody can work on is not kept.
            DB::rollBack();

            return [null, $problems];
        }

        DB::commit();

        return [$request, []];
    }

    /** @return array{0: LegalAuditRemediationRequest, 1: ?Task, 2: list<string>} */
    private function write(
        LegalEntity $entity,
        LegalAuditFinding|BooksAuditFinding $finding,
        string $note,
        User $by,
        ?User $assignTo,
        ?string $targetOn,
    ): array {
        $ofTheBooks = $finding instanceof BooksAuditFinding;

        /** @var LegalAuditRemediationRequest $request */
        $request = LegalAuditRemediationRequest::query()->create([
            'legal_audit_finding_id' => $ofTheBooks ? null : $finding->id,
            'books_audit_finding_id' => $ofTheBooks ? $finding->id : null,
            'legal_entity_id' => $entity->id,
            'note' => $note,
            'state' => LegalAuditRemediationRequest::REQUESTED,
            'requested_by' => $by->id,
            'requested_at' => now(),
        ]);

        // The words are the person's own and are not translated or added to: a title put together
        // here would be in one language for everybody who opens the board.
        [$task, $problems] = $this->tasks->openFor($request, Task::AUDIT_REMEDIATION, [
            'title' => mb_strimwidth(strtok($note, "\n") ?: $note, 0, 120, '…'),
            'detail' => $note,
            'target_on' => $targetOn,
        ], $by, $assignTo);

        if ($task instanceof Task) {
            // Which finding and which task, and never what was written: a note may name people, and
            // the audit log is read by those who may not see them.
            $this->audit->log('legal.audit.remediation_requested', $request, [], [
                $ofTheBooks ? 'books_audit_finding_id' : 'legal_audit_finding_id' => (int) $finding->id,
                'task_id' => (int) $task->id,
                'assigned_to' => $assignTo?->id,
            ], $by, $ofTheBooks ? (int) $finding->company_id : null);
        }

        return [$request, $task, $problems];
    }
}
