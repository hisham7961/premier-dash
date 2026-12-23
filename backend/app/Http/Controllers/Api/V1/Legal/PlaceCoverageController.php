<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Capabilities\PlaceSupport;
use App\Domain\Legal\Monitoring\SourceCoverage;
use App\Domain\Legal\Packs\FirstPlaces;
use App\Domain\Legal\Packs\PlaceCoverage;
use App\Domain\Legal\Rules\RuleWords;
use App\Http\Controllers\Controller;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Every place on record and what of its law is held here, which is never a claim that it is covered. */
final class PlaceCoverageController extends Controller
{
    /** The tree. A place is listed under the one it lies in, with what is in force and in preparation. */
    public function index(FirstPlaces $first, SourceCoverage $sources, PlaceSupport $support): JsonResponse
    {
        $on = BusinessTime::today()->toDateString();
        $held = PlaceCoverage::ofEveryPlace($on);
        $signed = $sources->certifications();
        $levels = $support->ofAll();
        $switchedOff = array_fill_keys(Jurisdiction::idsSwitchedOff(), true);
        $rows = Jurisdiction::query()
            ->withCount('authorities')
            ->orderBy('name')
            ->get(['id', 'parent_id', 'code', 'level', 'name', 'name_ar', 'country_code']);

        return response()->json([
            'data' => $rows->map(static fn (Jurisdiction $place): array => [
                ...$place->only(['id', 'parent_id', 'code', 'level', 'name', 'name_ar', 'country_code']),
                'level_name' => RuleWords::say('level.'.$place->level),
                'is_switched_off' => isset($switchedOff[(int) $place->id]),
                'authorities' => (int) $place->authorities_count,
                'held' => $held[(int) $place->id],
                'support' => PlaceSupport::worded($levels[(int) $place->id]['level']),
                'certified' => $signed[(int) $place->id] ?? null,
            ])->all(),
            'meta' => [
                'on' => $on,
                'with_law_in_force' => count(array_filter($held, static fn (array $place): bool => $place['in_force'] > 0)),
                // The owner's first places that are not on the list yet, so that they can be added.
                'first_places_missing' => $first->missing(),
                'levels' => RuleWords::offered('level', Jurisdiction::LEVELS),
                'authority_kinds' => RuleWords::offered('authority', LegalAuthority::KINDS),
            ],
        ]);
    }

    /** The first places the owner named, each with empty packs that say nothing about its law. */
    public function addFirst(Request $request, FirstPlaces $first, AuditLogger $audit): JsonResponse
    {
        $made = $first->add($request->user());
        $added = ['places' => count($made['places']), 'packs' => $made['packs']];

        if ($added['places'] + $added['packs'] > 0) {
            $audit->log('legal.jurisdiction.first_places_added', null, [], $added, $request->user());
        }

        return response()->json(['data' => $added], 201);
    }
}
