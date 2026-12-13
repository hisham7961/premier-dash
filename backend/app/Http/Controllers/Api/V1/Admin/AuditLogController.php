<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Analytics\Support\BusinessTime;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The audit trail, read-only.
 *
 * There is deliberately no endpoint that edits or deletes an entry. A trail someone can tidy
 * up is not a trail. Entries were already passed through the redactor on the way in, so what
 * is stored — and therefore what is served here — holds no secrets to leak.
 */
final class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'action' => ['sometimes', 'string', 'max:80'],
            'user_id' => ['sometimes', 'integer'],
            'company_id' => ['sometimes', 'integer'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after_or_equal:from'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:200'],
        ]);

        $logs = AuditLog::query()
            ->with('user:id,name,email')
            ->when($request->filled('action'), function ($q) use ($request): void {
                $action = $request->string('action')->value();
                // "auth." matches everything in that family; an exact key matches only itself.
                str_ends_with($action, '.')
                    ? $q->where('action', 'like', $action.'%')
                    : $q->where('action', $action);
            })
            ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', $request->integer('user_id')))
            ->when($request->filled('company_id'), fn ($q) => $q->where('company_id', $request->integer('company_id')))
            // created_at is a UTC timestamp; from/to are the reader's own calendar dates.
            ->when($request->filled('from'), fn ($q) => $q->where('created_at', '>=', BusinessTime::dayStart($request->string('from')->value())))
            ->when($request->filled('to'), fn ($q) => $q->where('created_at', '<', BusinessTime::dayStart($request->string('to')->value())->addDay()))
            ->orderByDesc('id')
            ->paginate(perPage: $request->integer('per_page', 50));

        return response()->json([
            'data' => collect($logs->items())->map(fn (AuditLog $log): array => [
                'id' => $log->id,
                'action' => $log->action,
                'actor' => [
                    'type' => $log->actor_type,
                    'label' => $log->actor_label,
                    'user_id' => $log->user_id,
                    'name' => $log->user?->name,
                ],
                'subject' => $log->subject_type === null ? null : [
                    'type' => class_basename($log->subject_type),
                    'id' => $log->subject_id,
                ],
                'company_id' => $log->company_id,
                'ip' => $log->ip,
                'user_agent' => $log->user_agent,
                'changes' => $log->changes,
                'context' => $log->context,
                'created_at' => $log->created_at->toIso8601String(),
            ])->all(),
            'meta' => [
                'total' => $logs->total(),
                'per_page' => $logs->perPage(),
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'actions' => AuditLog::query()
                    ->distinct()
                    ->orderBy('action')
                    ->pluck('action')
                    ->all(),
            ],
        ]);
    }
}
