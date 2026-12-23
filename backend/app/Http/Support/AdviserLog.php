<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Models\AuditLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;

/**
 * A page of the audit trail as a list of acts: what, who and when.
 *
 * What an entry holds beside that is for the trail's own page. It carries numbers of records and
 * digests, which are no help to somebody reading what an adviser did.
 */
final class AdviserLog
{
    /** @param  LengthAwarePaginator<int, AuditLog>  $entries */
    public static function page(LengthAwarePaginator $entries): JsonResponse
    {
        return response()->json([
            'data' => collect($entries->items())->map(static function (AuditLog $entry): array {
                // The part of the center a page was opened in, where that is what the entry says.
                $area = is_string($entry->context['area'] ?? null) ? $entry->context['area'] : null;

                return [
                    'id' => (int) $entry->id,
                    'action' => $entry->action,
                    'by' => $entry->user?->name ?? $entry->actor_label,
                    'at' => $entry->created_at?->toIso8601String(),
                    'area' => $area,
                    'area_label' => $area === null ? null : Words::name('legal_advisers.area.'.$area),
                    'why' => is_string($entry->context['why'] ?? null) ? $entry->context['why'] : null,
                ];
            })->all(),
            'meta' => [
                'total' => $entries->total(),
                'per_page' => $entries->perPage(),
                'current_page' => $entries->currentPage(),
                'last_page' => $entries->lastPage(),
            ],
        ]);
    }
}
