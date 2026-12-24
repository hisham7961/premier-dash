<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Console\Commands\CheckAuditTrail;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\TrailReaders;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Registry\LegalRecords;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * The audit trail, read-only.
 *
 * There is deliberately no endpoint that edits or deletes an entry. A trail someone can tidy
 * up is not a trail. Entries were already passed through the redactor on the way in, so what
 * is stored — and therefore what is served here — holds no secrets to leak.
 *
 * The permission opens the trail and not other people's records: {@see TrailReaders} says whose an
 * entry is.
 */
final class AuditLogController extends Controller
{
    /** Where an act on somebody's account says which companies it opens to them. */
    private const COMPANIES_OF_AN_ACCOUNT = ['admin.user_created' => ['company_ids'], 'admin.company_access_changed' => ['before', 'after']];

    public function __construct(private readonly CompanyContext $companies) {}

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

        $logs = $this->readableBy($request->user())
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
                    'called' => self::called((string) $log->subject_type),
                ],
                'company_id' => $log->company_id,
                'legal_entity_id' => $log->legal_entity_id,
                'ip' => $log->ip,
                'user_agent' => $log->user_agent,
                'changes' => $log->changes,
                'context' => self::saidTo($request->user(), $log),
                'created_at' => $log->created_at->toIso8601String(),
            ])->all(),
            'meta' => [
                'total' => $logs->total(),
                'per_page' => $logs->perPage(),
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                // From the same entries: that a kind of act was ever recorded is itself an answer.
                'actions' => $this->readableBy($request->user())
                    ->distinct()
                    ->orderBy('action')
                    ->pluck('action')
                    ->all(),
                'last_check' => $this->lastCheck(),
            ],
        ]);
    }

    /** @return Builder<AuditLog> */
    private function readableBy(User $reader): Builder
    {
        return TrailReaders::readableBy($reader, $this->companies->grantedIds());
    }

    /**
     * What an entry adds to the act, less the numbers of companies this reader does not hold. An act on
     * an account is told to everybody who reads the trail; which other companies it opens is not.
     *
     * @return array<string, mixed>|null
     */
    private static function saidTo(User $reader, AuditLog $log): ?array
    {
        $said = $log->context;

        foreach (self::COMPANIES_OF_AN_ACCOUNT[$log->action] ?? [] as $field) {
            if (is_array($said[$field] ?? null)) {
                $named = CompanyContext::heldBy($reader, array_map(intval(...), $said[$field]));
                $left = count($said[$field]) - count($named);
                $said[$field] = $named;
                $said = $left === 0 ? $said : ['other_companies' => max($left, $said['other_companies'] ?? 0)] + $said;
            }
        }

        return $said;
    }

    /**
     * What `premier:check-audit-trail` found the last time it read the whole trail, or null where
     * it has not run. Null is not good news and the page does not present it as any.
     *
     * @return array<string, mixed>|null
     */
    private function lastCheck(): ?array
    {
        $check = AuditLog::query()
            ->whereIn('action', [CheckAuditTrail::FOUND_WHOLE, CheckAuditTrail::FOUND_CHANGED])
            ->orderByDesc('id')
            ->first(['context', 'created_at']);

        return $check === null ? null : [
            'at' => $check->created_at->toIso8601String(),
            ...Arr::only($check->context ?? [], ['verdict', 'entries', 'altered', 'missing', 'foreign', 'broken_seals', 'unreadable', 'cut_short']),
        ];
    }

    /**
     * What a reader calls the kind of record an entry is about. Null where it is known by its class alone.
     *
     * @return array{en: string, ar: string}|null
     */
    private static function called(string $class): ?array
    {
        $kind = LegalRecords::keyOf($class);

        return $kind === null ? null : ['en' => LegalRecords::get($kind)->label, 'ar' => LegalRecords::get($kind)->labelAr];
    }
}
