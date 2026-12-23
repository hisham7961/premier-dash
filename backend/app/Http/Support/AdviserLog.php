<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\Engagement;
use App\Models\AuditLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Lang;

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
                $area = is_string($entry->context['area'] ?? null) ? $entry->context['area'] : null;
                $why = is_string($entry->context['why'] ?? null) ? $entry->context['why'] : null;

                return [
                    'id' => (int) $entry->id,
                    'action' => $entry->action,
                    'by' => $entry->user?->name ?? $entry->actor_label,
                    'at' => $entry->created_at?->toIso8601String(),
                    // Which page was opened, where that is what the entry says.
                    'area' => $area,
                    'area_label' => in_array($area, Engagement::AREAS, true) ? Words::name('legal_advisers.area.'.$area) : null,
                    'why' => $why,
                    // What they were told at the door, in the same sentence.
                    'why_text' => $why !== null && Lang::has('legal_advisers.doors.'.$why, 'en') ? Words::text('legal_advisers.doors.'.$why) : null,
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
