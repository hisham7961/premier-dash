<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Packs\Research\DraftAgainstLaw;
use App\Domain\Legal\Packs\Research\PlaceResearch;
use App\Domain\Legal\Packs\Research\ResearchShown;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\LegalRuleResearchRun;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Asking a model to draft the rules of a place from its official texts, and what came of each time.
 *
 * Asking starts work that writes drafts. No draft is a rule until a person has answered for it and
 * another has approved it, which is done where every rule is.
 */
final class RuleResearchController extends Controller
{
    public function index(Request $request, Jurisdiction $jurisdiction, ResearchShown $shown): JsonResponse
    {
        $asked = $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'between:1,50']]);
        /** @var User $reader */
        $reader = $request->user();
        $page = LegalRuleResearchRun::query()->with(['texts', 'asker:id,name'])->withCount('proposals')
            ->where('jurisdiction_id', $jurisdiction->id)->latest('id')
            ->paginate((int) ($asked['per_page'] ?? 10), page: (int) ($asked['page'] ?? 1));

        return response()->json([
            'data' => $page->getCollection()->map(ResearchShown::line(...))->values(),
            'meta' => [
                'total' => $page->total(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage(),
                ...$shown->offer($jurisdiction, $reader),
            ],
        ]);
    }

    public function store(Request $request, Jurisdiction $jurisdiction, PlaceResearch $research): JsonResponse
    {
        $asked = $request->validate([
            'topic' => ['required', 'string', Rule::in(CountryPack::TOPICS)],
            // The texts to read, where not all of them are.
            'source_version_ids' => ['sometimes', 'nullable', 'array', 'min:1', 'max:100'],
            'source_version_ids.*' => ['integer', 'distinct'],
        ]);
        $only = $asked['source_version_ids'] ?? null;
        /** @var User $by */
        $by = $request->user();
        [$run, $problems] = $research->ask($jurisdiction, $asked['topic'], $by, $only === null ? null : array_map(intval(...), $only));

        return $run === null
            ? Refusal::because($problems, 'legal_research')
            : response()->json(['data' => ResearchShown::line($run)], 202);
    }

    /** What each draft says beside the rule that is approved on the same matter today. */
    public function compare(Jurisdiction $jurisdiction, LegalRuleResearchRun $run, DraftAgainstLaw $against): JsonResponse
    {
        return response()->json(['data' => $against->of($run)]);
    }

    /** A run is only ever found under its own place, which the address is held to before this is reached. */
    public function show(Jurisdiction $jurisdiction, LegalRuleResearchRun $run): JsonResponse
    {
        return response()->json(['data' => ResearchShown::whole($run)]);
    }
}
