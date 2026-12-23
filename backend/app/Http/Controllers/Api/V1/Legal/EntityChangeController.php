<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Http\Support\Words;
use App\Models\LegalEntityChange;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Everything that changed in one entity's records: when it took effect, who said so and on what.
 *
 * Two dates and one order. A change is listed by the day it took effect, because that is the order a
 * company's history is read in, and it carries the day it was entered beside it.
 */
class EntityChangeController extends EntityRecordController
{
    public function index(Request $request, int $entity): JsonResponse
    {
        if ($this->reach($entity) === null) {
            return $this->notFound();
        }

        $subject = $request->string('subject')->trim()->value();

        if ($subject !== '' && ! in_array($subject, LegalEntityChange::SUBJECTS, true)) {
            return $this->refused(['unknown:subject']);
        }

        $counts = LegalEntityChange::query()
            ->where('legal_entity_id', $entity)
            ->groupBy('subject')->selectRaw('subject, count(*) as changes')->pluck('changes', 'subject');

        $changes = LegalEntityChange::query()
            ->where('legal_entity_id', $entity)
            ->when($subject !== '', static fn ($query) => $query->where('subject', $subject))
            ->orderByDesc('effective_on')->orderByDesc('id')
            ->paginate(min(200, max(1, (int) $request->integer('per_page', 50))));

        return response()->json([
            'data' => $this->records($request)->changes($changes->items()),
            'meta' => [
                'total' => $changes->total(),
                'current_page' => $changes->currentPage(),
                'per_page' => $changes->perPage(),
                'last_page' => $changes->lastPage(),
                // What there is a change of, so that a reader is offered no part that would be empty.
                'subjects' => array_values(array_map(
                    static fn (string $one): array => ['key' => $one, ...Words::name('legal_entities.change_parts.'.$one), 'count' => (int) $counts[$one]],
                    array_filter(LegalEntityChange::SUBJECTS, static fn (string $one): bool => isset($counts[$one])),
                )),
            ],
        ]);
    }
}
