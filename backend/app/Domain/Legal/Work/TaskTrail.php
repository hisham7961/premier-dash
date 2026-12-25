<?php

declare(strict_types=1);

namespace App\Domain\Legal\Work;

use App\Domain\Access\AuditLogger;
use App\Models\Task;
use App\Models\User;

/**
 * What the audit trail keeps about a piece of work: what it said before, what it says now, and whose
 * company it was for.
 */
final class TaskTrail
{
    /** What somebody would ask about later. A title can name a person, so it is never copied out. */
    private const KEPT = ['state', 'assigned_to', 'assigned_deployment_id', 'target_on', 'progress_percent'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array<string, mixed> */
    public function of(Task $task): array
    {
        $kept = [];

        foreach (self::KEPT as $field) {
            $value = $task->getAttribute($field);
            $kept[$field] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value;
        }

        return $kept;
    }

    /** @param  array<string, mixed>  $about */
    public function opened(Task $task, ?User $by, array $about = []): void
    {
        $changes = [];

        foreach ($this->of($task) as $field => $value) {
            if ($value !== null) {
                $changes[$field] = ['before' => null, 'after' => $value];
            }
        }

        $this->write('legal.task.opened', $task, $changes, $by, $about);
    }

    /** @param  array<string, mixed>  $before  what {@see of()} answered first */
    public function changed(Task $task, array $before, ?User $by, string $action = 'legal.task.updated'): void
    {
        $changes = [];

        foreach ($this->of($task) as $field => $value) {
            if ($value !== ($before[$field] ?? null)) {
                $changes[$field] = ['before' => $before[$field] ?? null, 'after' => $value];
            }
        }

        $this->write($action, $task, $changes, $by);
    }

    /**
     * @param  array<string, array{before: mixed, after: mixed}>  $changes
     * @param  array<string, mixed>  $about
     */
    private function write(string $action, Task $task, array $changes, ?User $by, array $about = []): void
    {
        $companies = $task->company_id === null
            ? ($task->legalEntity?->linkedCompanyIds() ?? [])
            : [(int) $task->company_id];

        $this->audit->log($action, $task, $changes, [
            'kind' => (string) $task->kind,
            'legal_entity_id' => $task->legal_entity_id === null ? null : (int) $task->legal_entity_id,
            ...$about,
        ], $by, companyId: count($companies) === 1 ? $companies[0] : null);
    }
}
