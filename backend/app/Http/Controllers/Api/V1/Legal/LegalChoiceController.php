<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Permissions;
use App\Http\Controllers\Controller;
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
