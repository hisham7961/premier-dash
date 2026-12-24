<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Rivals;

use App\Domain\Access\AuditLogger;
use App\Domain\Strategy\Rivals\RivalBook;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Rivals\FollowPageRequest;
use App\Http\Resources\Strategy\RivalAnswer;
use App\Http\Support\Refusal;
use App\Http\Support\RivalDesk;
use App\Models\LegalEntity;
use App\Models\StrategyRivalPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Which public pages of a competitor are read again and again. */
final class RivalPageController extends Controller
{
    public function __construct(private readonly RivalDesk $desk, private readonly RivalBook $book, private readonly AuditLogger $audit) {}

    public function index(Request $request, LegalEntity $entity, int $party): JsonResponse
    {
        $asked = $request->validate(['followed' => ['sometimes', 'boolean'], 'kind' => ['sometimes', Rule::in(StrategyRivalPage::KINDS)]]);
        $page = StrategyRivalPage::query()->where('strategy_party_id', $this->desk->party($party)->id)->when(isset($asked['followed']), static fn ($some) => $some->where('is_followed', $request->boolean('followed')))
            ->when(isset($asked['kind']), static fn ($some) => $some->where('kind', $asked['kind']))->orderByDesc('is_followed')->orderBy('id')->paginate(50);

        return response()->json([
            'data' => array_map(RivalAnswer::page(...), $page->items()),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage(), 'most' => RivalBook::MOST_PAGES],
        ]);
    }

    public function store(FollowPageRequest $request, LegalEntity $entity, int $party): JsonResponse
    {
        $found = $this->desk->party($party);
        $by = RivalDesk::reader($request);
        $page = $this->book->follow($this->desk->knows($entity), $found, $request->validated('address'), $request->validated('kind'), StrategyRivalPage::PERSON, $by);

        if ($page === null) {
            return Refusal::because(['enough_pages'], 'strategy_rivals');
        }

        $this->audit->log('strategy.rival.page_followed', $page, ['is_followed' => ['from' => null, 'to' => true]], actor: $by);

        return response()->json(['data' => RivalAnswer::page($page->refresh())], 201);
    }

    /** It is not read any more. What it said stays. */
    public function destroy(Request $request, LegalEntity $entity, int $party, int $page): Response
    {
        $found = StrategyRivalPage::query()->where('strategy_party_id', $this->desk->party($party)->id)->findOrFail(StrategyRivalPage::whichCountsFor($page));

        if ($found->is_followed) {
            $found->update(['is_followed' => false]);
            $this->audit->log('strategy.rival.page_left', $found, ['is_followed' => ['from' => true, 'to' => false]], actor: RivalDesk::reader($request));
        }

        return response()->noContent();
    }
}
