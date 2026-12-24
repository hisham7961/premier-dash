<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Sources;

use App\Domain\Access\Permissions;
use App\Domain\Research\Rules\KillSwitch;
use App\Domain\Research\Search\AdapterDesk;
use App\Domain\Research\Search\AdapterStates;
use App\Domain\Research\Search\KnownLists;
use App\Domain\Research\Search\ListDesk;
use App\Domain\Research\Search\SearchService;
use App\Domain\Research\SearchRequest;
use App\Domain\Research\Way\BrowserService;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Http\Support\ResearchView;
use App\Jobs\Strategy\LookAtTheBrowser;
use App\Models\ResearchAdapter;
use App\Models\ResearchHost;
use App\Models\ResearchList;
use App\Models\ResearchPage;
use App\Models\ResearchVisit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** How the public web is reached: each way with its state, the public lists, and the pause of all of it. */
final class SourcesController extends Controller
{
    public function __construct(
        private readonly KillSwitch $switch,
        private readonly AdapterStates $states,
        private readonly AdapterDesk $desk,
        private readonly ListDesk $lists,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $lists = ResearchList::query()->orderBy('name')->get();
        $known = array_filter(KnownLists::all(), static fn (array $one): bool => ! $lists->contains('address', $one['address']));

        return response()->json(['data' => [
            'is_allowed_here' => (bool) config('premier.research.enabled'),
            'is_paused' => $this->switch->isPaused(),
            'may_manage' => $request->user()->hasPermission(Permissions::STRATEGY_MANAGE_RESEARCH),
            'adapters' => array_map(ResearchView::adapter(...), $this->states->all()),
            'services' => array_map(static fn (string $key, array $one): array => ['key' => $key, 'name' => $one['name'], 'terms' => $one['terms']], array_keys(SearchService::SERVICES), SearchService::SERVICES),
            'lists' => $lists->map(ResearchView::list(...))->all(),
            'known_lists' => array_values($known),
            // How much was read, without where: a name of a site says what some company is looking at.
            'counts' => [
                'hosts' => ResearchHost::query()->count(),
                'pages' => ResearchPage::query()->count(),
                'closed' => ResearchHost::query()->where('standing', '!=', ResearchHost::OPEN)->count(),
                'resting' => ResearchHost::query()->where('rests_until', '>', now())->count(),
                'visits_in_a_day' => ResearchVisit::query()->where('at', '>', now()->subDay())->count(),
            ],
        ]]);
    }

    public function pause(Request $request): JsonResponse
    {
        $said = $request->validate(['paused' => ['required', 'boolean']]);
        $said['paused'] ? $this->switch->pause($request->user()) : $this->switch->resume($request->user());

        return $this->show($request);
    }

    public function changeAdapter(Request $request, string $adapter): JsonResponse
    {
        // The plain reader is no choice of anybody: it is on as long as reading is.
        abort_unless(in_array($adapter, [ResearchAdapter::BROWSER, ResearchAdapter::LISTS, ResearchAdapter::NAMED, ResearchAdapter::SERVICE, ResearchAdapter::MODEL, ResearchAdapter::STATISTICS], true), 404);
        $isService = $adapter === ResearchAdapter::SERVICE;
        $isPaid = $isService || $adapter === ResearchAdapter::MODEL;
        $said = $request->validate([
            'is_on' => ['sometimes', 'required', 'boolean'],
            'searches_a_day' => $isPaid ? ['sometimes', 'nullable', 'integer', 'min:1', 'max:100000'] : ['prohibited'],
            'service' => $isService ? ['sometimes', 'required', Rule::in(array_keys(SearchService::SERVICES))] : ['prohibited'],
            // Written in and never given back. Null forgets it.
            'secret' => $isService ? ['sometimes', 'nullable', 'string', 'min:8', 'max:400', 'regex:/^[\x21-\x7E]+$/'] : ['prohibited'],
            'price' => $isService ? ['sometimes', 'nullable', 'decimal:0,6', 'gt:0', 'max:100'] : ['prohibited'],
        ]);
        $this->desk->change($adapter, $said, $request->user());

        return $this->show($request);
    }

    /** Asks a browser whether it is there. By a job, because only the worker is on its network. */
    public function lookAtTheBrowser(Request $request): JsonResponse
    {
        if (BrowserService::isSetUp()) {
            LookAtTheBrowser::dispatch();
        }

        return response()->json(['data' => ['is_asked' => BrowserService::isSetUp()]], 202);
    }

    public function addList(Request $request): JsonResponse
    {
        $said = $request->validate([
            'kind' => ['required', Rule::in(ResearchList::KINDS)],
            'name' => ['required', 'string', 'max:160'],
            'address' => ['required', 'string', 'max:2000'],
            'language' => ['nullable', 'string', 'size:2', 'alpha:ascii', 'lowercase'],
            'country' => ['nullable', 'string', 'size:2', 'alpha:ascii'],
            'finds' => ['required', Rule::in([SearchRequest::PAGES, SearchRequest::NEWS, SearchRequest::SHOPS, SearchRequest::OFFICIAL])],
        ]);
        $list = $this->lists->add($said, $request->user());

        return is_string($list) ? Refusal::because([$list], 'strategy_fetch') : response()->json(['data' => ResearchView::list($list)], 201);
    }

    public function turnList(Request $request, ResearchList $list): JsonResponse
    {
        $this->lists->turn($list, $request->validate(['is_on' => ['required', 'boolean']])['is_on'], $request->user());

        return response()->json(['data' => ResearchView::list($list)]);
    }

    public function removeList(Request $request, ResearchList $list): JsonResponse
    {
        $this->lists->remove($list, $request->user());

        return response()->json(null, 204);
    }
}
