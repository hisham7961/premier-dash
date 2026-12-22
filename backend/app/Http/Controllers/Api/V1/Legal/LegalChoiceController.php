<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Business\Profiles\BusinessActivity;
use App\Http\Controllers\Controller;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityRegistration;
use App\Models\LegalObligation;
use App\Models\LegalSourceVersion;
use App\Models\User;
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
     * What every page of the center can be narrowed to: a country or a part of one, and an activity.
     *
     * Where the reader's own entities have something is marked, so that a menu can begin there.
     */
    public function view(): JsonResponse
    {
        $places = Jurisdiction::query()->where('is_active', true)->orderBy('name')->get(['id', 'parent_id', 'level', 'name', 'name_ar'])->keyBy('id');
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
            'places' => $places->map(static fn (Jurisdiction $place): array => [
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
        ]]);
    }

    /** The people who can open what a task about this company points at. */
    public function people(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'integer']]);
        $company = (int) $data['company_id'];

        abort_unless($request->user()->canAccessCompany($company), 404);

        return response()->json([
            'data' => User::query()
                ->where('is_active', true)
                ->with(['role.permissions', 'permissionOverrides'])
                ->orderBy('name')
                ->get()
                ->filter(static fn (User $user): bool => $user->canAccessCompany($company) && $user->hasPermission(Permissions::LEGAL_VIEW))
                ->map(static fn (User $user): array => ['id' => (int) $user->id, 'name' => $user->name])
                ->values()
                ->all(),
        ]);
    }
}
