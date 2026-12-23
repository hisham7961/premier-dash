<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Business\Profiles\BusinessActivity;
use App\Http\Controllers\Controller;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityRegistration;
use App\Models\LegalObligation;
use App\Models\LegalSourceVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What a form of the legal center offers to choose from, where the list is not a record of its own.
 */
final class LegalChoiceController extends Controller
{
    private const MOST = 30;

    /** The accepted texts a record may cite. A text nobody accepted is not offered. */
    public function acceptedTexts(Request $request): JsonResponse
    {
        $data = $request->validate(['search' => ['sometimes', 'nullable', 'string', 'max:120']]);
        $term = '%'.addcslashes(trim((string) ($data['search'] ?? '')), '%_\\').'%';

        $rows = LegalSourceVersion::query()
            ->with('source:id,name,name_ar,country_code')
            ->where('status', LegalSourceVersion::ACCEPTED)
            ->where(static fn ($query) => $query
                ->where('version_label', 'ilike', $term)
                ->orWhereHas('source', static fn ($source) => $source
                    ->where('name', 'ilike', $term)->orWhere('name_ar', 'ilike', $term)))
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->limit(self::MOST + 1)
            ->get(['id', 'legal_source_id', 'version_label', 'effective_from']);

        return response()->json([
            'data' => $rows->take(self::MOST)->map(static fn (LegalSourceVersion $version): array => [
                'id' => (int) $version->id,
                'name' => $version->source?->name,
                'name_ar' => $version->source?->name_ar,
                'country_code' => $version->source?->country_code,
                'version_label' => $version->version_label,
                'effective_from' => $version->effective_from?->toDateString(),
            ])->values()->all(),
            'meta' => ['has_more' => $rows->count() > self::MOST],
        ]);
    }

    /**
     * What every page of the center can be narrowed to: a country or a part of one, an activity, and the
     * legal form of a company.
     *
     * Where the reader's own entities have something is marked, so that a menu can begin there. A place
     * that is switched off is left out unless they have something in it: that is still theirs to read.
     * The forms are the ones their companies are recorded with, whichever company is looked at now.
     */
    public function view(Request $request, LegalEntityContext $entities): JsonResponse
    {
        $places = Jurisdiction::query()->orderBy('name')->get(['id', 'parent_id', 'level', 'name', 'name_ar'])->keyBy('id');
        $switchedOff = array_fill_keys(Jurisdiction::idsSwitchedOff(), true);
        $own = [];

        foreach ([LegalEntity::class, LegalObligation::class, LegalEntityRegistration::class, LegalEntityEstablishment::class] as $record) {
            foreach ($record::query()->whereNotNull('jurisdiction_id')->distinct()->pluck('jurisdiction_id') as $id) {
                // Something in Dubai is something in the United Arab Emirates.
                for ($id = (int) $id; $id !== 0 && ! isset($own[$id]); $id = (int) $places->get($id)?->parent_id) {
                    $own[$id] = true;
                }
            }
        }

        return response()->json(['data' => [
            'places' => $places->reject(static fn (Jurisdiction $place): bool => isset($switchedOff[(int) $place->id]) && ! isset($own[(int) $place->id]))->map(static fn (Jurisdiction $place): array => [
                'id' => (int) $place->id,
                'parent_id' => $place->parent_id === null ? null : (int) $place->parent_id,
                'level' => $place->level,
                'name' => $place->name,
                'name_ar' => $place->name_ar,
                'is_yours' => isset($own[(int) $place->id]),
            ])->values()->all(),
            'activities' => array_values(array_map(static fn (BusinessActivity $one): array => [
                'code' => $one->key, 'label' => $one->label, 'label_ar' => $one->labelAr,
            ], ActivityRegistry::all())),
            'forms' => $entities->runOverGranted($request->user(), self::formsHeld(...)),
        ]]);
    }

    /** @return list<string> each once, however it was capitalised, in the words of the register */
    private static function formsHeld(): array
    {
        return LegalEntity::query()->whereNotNull('entity_form')->orderBy('id')->pluck('entity_form')
            ->map(static fn (string $form): string => trim($form))
            ->filter(static fn (string $form): bool => $form !== '')
            ->unique(static fn (string $form): string => mb_strtolower($form))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }
}
