<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\CompanyContext;
use App\Domain\Business\GlobalSearch;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * One search box, across every record the reader may open.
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
        $data = $request->validate([
            // Two characters is the floor. One character matches most of the mirror and
            // answers nothing; it is a cost, not a search.
            'q' => ['required', 'string', 'min:2', 'max:120'],
            'per_group' => ['sometimes', 'integer', 'min:1', 'max:'.GlobalSearch::MAX_PER_GROUP],
        ]);

        $result = $this->search->run(
            $request->user(),
            $data['q'],
            (int) ($data['per_group'] ?? GlobalSearch::DEFAULT_PER_GROUP),
        );

        return response()->json([
            'data' => ['groups' => $result['groups']],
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
