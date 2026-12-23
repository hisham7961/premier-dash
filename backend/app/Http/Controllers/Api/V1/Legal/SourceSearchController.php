<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Fetch\Search\SearchShown;
use App\Domain\Legal\Fetch\Search\SourceFinds;
use App\Domain\Legal\Fetch\Search\SourceSearches;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\LegalSourceFind;
use App\Models\LegalSourceSearch;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Having the web searched for where the law of a place is published, and what became of what turned up.
 *
 * What turns up is proposed and nothing more. It becomes a source or an authority where every other one
 * is entered, and a page is read here only once somebody accepted its source and allowed its site.
 */
final class SourceSearchController extends Controller
{
    public function index(Request $request, Jurisdiction $jurisdiction, SearchShown $shown): JsonResponse
    {
        $asked = $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'between:1,200']]);
        /** @var User $reader */
        $reader = $request->user();
        $page = LegalSourceSearch::query()->with(['finds:id,legal_source_search_id,state', 'asker:id,name'])
            ->where('jurisdiction_id', $jurisdiction->id)->latest('id')
            ->paginate((int) ($asked['per_page'] ?? 10), page: (int) ($asked['page'] ?? 1));

        return response()->json([
            'data' => $page->getCollection()->map(SearchShown::line(...))->values(),
            'meta' => [
                'total' => $page->total(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage(),
                ...$shown->offer($reader),
            ],
        ]);
    }

    public function store(Request $request, Jurisdiction $jurisdiction, SourceSearches $searches): JsonResponse
    {
        $asked = $request->validate([
            'topic' => ['required', 'string', Rule::in(CountryPack::TOPICS)],
            // Left out, the search takes whichever language the law is published in there.
            'language' => ['sometimes', 'nullable', 'string', 'regex:/^[a-z]{2}$/'],
        ]);
        /** @var User $by */
        $by = $request->user();
        [$search, $problems] = $searches->ask($jurisdiction, $asked['topic'], $asked['language'] ?? null, $by);

        return $search === null
            ? Refusal::because($problems, 'legal_source_search')
            : response()->json(['data' => SearchShown::line($search)], 202);
    }

    public function show(Jurisdiction $jurisdiction, LegalSourceSearch $search): JsonResponse
    {
        return response()->json(['data' => SearchShown::whole($search)]);
    }

    /** Put one of them aside, or put it back among those waiting. */
    public function decide(Request $request, Jurisdiction $jurisdiction, LegalSourceSearch $search, LegalSourceFind $find, SourceFinds $finds): JsonResponse
    {
        $said = $request->validate([
            'state' => ['required', 'string', Rule::in([LegalSourceFind::SET_ASIDE, LegalSourceFind::PROPOSED])],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);
        /** @var User $by */
        $by = $request->user();
        $problems = $finds->decide($find, $said['state'] === LegalSourceFind::SET_ASIDE, $said['note'] ?? null, $by);

        return $problems !== []
            ? Refusal::because($problems, 'legal_source_search', 409)
            : response()->json(['data' => SearchShown::whole($search)]);
    }
}
