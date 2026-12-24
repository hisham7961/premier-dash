<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

/**
 * A page of the audit trail as a list of acts: what, who and when.
 *
 * What an entry holds beside that is for the trail's own page. It carries numbers of records and
 * digests, which are no help to somebody reading what an adviser did.
 */
final class AdviserLog
{
    /** @param  LengthAwarePaginator<int, AuditLog>  $entries */
    public static function page(LengthAwarePaginator $entries, User $reader): JsonResponse
    {
        $about = self::about(collect($entries->items()), $reader);

        return response()->json([
            'data' => collect($entries->items())->map(static function (AuditLog $entry) use ($about): array {
                // The part of the center a page was opened in, where that is what the entry says.
                $area = is_string($entry->context['area'] ?? null) ? $entry->context['area'] : null;

                return [
                    'id' => (int) $entry->id,
                    'action' => $entry->action,
                    'by' => $entry->user?->name ?? $entry->actor_label,
                    'at' => $entry->created_at?->toIso8601String(),
                    'area' => $area,
                    'area_label' => $area === null ? null : Words::name('legal_advisers.area.'.$area),
                    // Which record or page it was, by the name this reader may see it under.
                    'about' => $about[(int) $entry->id] ?? null,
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

    /**
     * What each entry is about: the record that was opened, or the page about the whole entity.
     *
     * @param  Collection<int, AuditLog>  $entries
     * @return array<int, array{name: ?string, name_ar: ?string}> by the number of the entry
     */
    private static function about(Collection $entries, User $reader): array
    {
        $kindOf = ['obligation' => 'duty', 'filing' => 'filing', 'document' => 'document', 'correspondence' => 'letter', 'letter' => 'letter', 'case' => 'case', 'risk' => 'risk', 'registration' => 'registration'];
        $asked = $said = [];

        foreach ($entries as $entry) {
            $context = (array) $entry->context;

            foreach ((array) ($context['records'] ?? []) as $place => $id) {
                if (isset($kindOf[$place]) && is_numeric($id)) {
                    $asked[$kindOf[$place]][(int) $id][] = (int) $entry->id;
                }
            }

            if (isset($context['subject_kind'], $context['subject_id'])) {
                $kind = $context['subject_kind'] === 'obligation' ? 'duty' : (string) $context['subject_kind'];
                $asked[$kind][(int) $context['subject_id']][] = (int) $entry->id;
            }

            if (is_string($context['page'] ?? null)) {
                $said[(int) $entry->id] = app(AssignmentView::class)->pageCalled($context['page']);
            }
        }

        foreach ($asked as $kind => $records) {
            foreach (app(RecordNames::class)->of($kind, array_keys($records), $reader) as $id => $name) {
                foreach ($records[$id] as $entry) {
                    $said[$entry] = ['name' => $name['title'], 'name_ar' => $name['title_ar']];
                }
            }
        }

        return $said;
    }
}
