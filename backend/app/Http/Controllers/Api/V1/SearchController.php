<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\CompanyContext;
use App\Domain\Business\GlobalSearch;
use App\Domain\Navigation\PageAccess;
use App\Http\Controllers\Controller;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * One search box, across every record the reader may open.
 *
 * `pages` are the pages called by the words that only the server has a name for. They come before the
 * records, together with the pages the client finds in its own menu.
 *
 * The groups a reader has no permission for are not searched, and the response says which and
 * why — so the dashboard can tell them "you cannot search customers" instead of showing a
 * silent gap that reads as "there are no customers called that".
 */
final class SearchController extends Controller
{
    public function __construct(
        private readonly GlobalSearch $search,
        private readonly CompanyContext $companies,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        return $this->answer($request, $this->search->run(...));
    }

    /** The box inside the legal center: its own records, and which of them its reader may not search. */
    public function legal(Request $request): JsonResponse
    {
        return $this->answer(
            $request,
            fn (User $reader, string $term, int $perGroup): array => $this->search->within('legal', $reader, $term, $perGroup),
        );
    }

    /** @param  Closure(User, string, int): array{pages: list<array{to: string, title: string, within: string}>, groups: list<array<string, mixed>>, searched: list<string>, skipped: list<array{type: string, reason: string}>}  $look */
    private function answer(Request $request, Closure $look): JsonResponse
    {
        $data = $request->validate([
            // Two characters is the floor. One character matches most of the mirror and
            // answers nothing; it is a cost, not a search.
            'q' => ['required', 'string', 'min:2', 'max:120'],
            'per_group' => ['sometimes', 'integer', 'min:1', 'max:'.GlobalSearch::MAX_PER_GROUP],
        ]);

        $result = $look($request->user(), $data['q'], (int) ($data['per_group'] ?? GlobalSearch::DEFAULT_PER_GROUP));
        $opens = app(PageAccess::class)->openAmong($request->user(), array_column($result['pages'], 'to'));

        return response()->json([
            'data' => ['pages' => array_values(array_intersect_key($result['pages'], array_filter($opens))), 'groups' => $result['groups']],
            'meta' => [
                'query' => $data['q'],
                'company_scope' => $this->companies->ids(),
                'searched' => $result['searched'],
                'skipped' => $result['skipped'],
                'per_group' => (int) ($data['per_group'] ?? GlobalSearch::DEFAULT_PER_GROUP),
            ],
        ]);
    }
}
