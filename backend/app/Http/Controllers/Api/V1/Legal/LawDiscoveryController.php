<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Discovery\Discoveries;
use App\Domain\Legal\Discovery\LawResearchShown;
use App\Domain\Legal\Discovery\OfficialHosts;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\LegalDiscovery;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Walks through the sites of the public bodies of one place, and what they came upon. */
final class LawDiscoveryController extends Controller
{
    public function index(Request $request, Jurisdiction $jurisdiction, OfficialHosts $hosts): JsonResponse
    {
        $asked = $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'between:1,100']]);
        $page = LegalDiscovery::query()->with(['finds:id,legal_discovery_id,state', 'asker:id,name', 'jurisdiction:id,name,name_ar'])
            ->where('jurisdiction_id', $jurisdiction->id)->latest('id')->paginate((int) ($asked['per_page'] ?? 10), page: (int) ($asked['page'] ?? 1));

        return response()->json([
            'data' => $page->getCollection()->map(LawResearchShown::walk(...))->values(),
            'meta' => [
                'total' => $page->total(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage(),
                'may_ask' => $request->user()?->hasPermission(Permissions::LEGAL_MANAGE_JURISDICTIONS) === true,
                'subjects' => LawResearchShown::subjects(),
                'sites' => array_map(LawResearchShown::site(...), $hosts->ofPlace((int) $jurisdiction->id)),
            ],
        ]);
    }

    public function store(Request $request, Jurisdiction $jurisdiction, Discoveries $discoveries): JsonResponse
    {
        // Left out, whatever speaks of the law is kept, whichever subject it is on.
        $said = $request->validate(['topic' => ['sometimes', 'nullable', 'string', Rule::in(CountryPack::TOPICS)]]);
        /** @var User $by */
        $by = $request->user();
        [$walk, $problems] = $discoveries->ask($jurisdiction, $said['topic'] ?? null, $by);

        return $walk === null
            ? Refusal::because($problems, 'law_research', $problems === ['looked_for_already'] ? 409 : 422)
            : response()->json(['data' => LawResearchShown::walk($walk->load(['finds', 'asker', 'jurisdiction']))], 202);
    }

    public function show(Jurisdiction $jurisdiction, LegalDiscovery $discovery): JsonResponse
    {
        return response()->json(['data' => LawResearchShown::whole($discovery)]);
    }
}
