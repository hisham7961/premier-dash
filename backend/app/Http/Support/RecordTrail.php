<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

/**
 * What has happened to one record, read out of the audit log.
 *
 * The caller has already resolved the record through its own scope, and that is the whole of what
 * keeps one company's trail from another: `audit_logs` holds no entity of its own to filter by.
 */
final class RecordTrail
{
    /**
     * @param  list<string>  $actions
     * @return list<array<string, mixed>> the latest first
     */
    public static function of(Model $record, array $actions): array
    {
        return AuditLog::query()
            ->with('user:id,name')
            ->where('subject_type', $record::class)
            ->where('subject_id', (string) $record->getKey())
            ->whereIn('action', $actions)
            ->orderByDesc('id')
            ->get(['id', 'action', 'user_id', 'actor_label', 'changes', 'context', 'created_at'])
            ->map(static fn (AuditLog $entry): array => [
                'id' => (int) $entry->id,
                'action' => (string) $entry->action,

                // The label kept at the time, because a history asks who did this then. The name beside
                // it is today's, for a reader who knows people by name.
                'actor' => $entry->actor_label,
                'actor_name' => $entry->user?->name,
                'actor_id' => $entry->user_id === null ? null : (int) $entry->user_id,
                'changes' => $entry->changes ?? [],
                'context' => $entry->context ?? [],
                'at' => $entry->created_at?->toJSON(),
            ])->all();
    }
}
