<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Sources;

use App\Domain\Research\Languages\Translations;
use App\Domain\Research\Observations;
use App\Domain\Research\Rules\HostRules;
use App\Domain\Research\SourceKind;
use App\Domain\Research\Way\Address;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Http\Support\ResearchView;
use App\Models\ResearchHost;
use App\Models\ResearchPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The sites that were read, with their rules, pages and visits.
 *
 * All of it is behind the right to manage research. These rows are shared by every company here and name
 * none, but that a site was read at all tells whoever sees it that somebody is interested. What was read
 * for one company its readers see as evidence of that company.
 */
final class ReadSitesController extends Controller
{
    private const PER_PAGE = 25;

    /** Facts shown of one page. A feed can hold hundreds. */
    private const FACTS = 200;

    public function __construct(private readonly HostRules $rules) {}

    public function index(Request $request): JsonResponse
    {
        $said = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'standing' => ['nullable', Rule::in([ResearchHost::OPEN, ResearchHost::PAUSED, ResearchHost::EXCLUDED])],
            'kind' => ['nullable', Rule::in(SourceKind::all())],
            'trouble' => ['nullable', 'boolean'],
        ]);
        $found = ResearchHost::query()->withCount('pages')
            ->when($said['search'] ?? null, static fn ($query, string $words) => $query->where('host', 'like', '%'.addcslashes(mb_strtolower(trim($words)), '%_\\').'%'))
            ->when($said['standing'] ?? null, static fn ($query, string $one) => $query->where('standing', $one))
            ->when($said['kind'] ?? null, static fn ($query, string $one) => $query->where('kind', $one))
            // The last thing that happened there was an error.
            ->when($request->boolean('trouble'), static fn ($query) => $query->whereNotNull('last_error_at')
                ->where(static fn ($inner) => $inner->whereNull('last_success_at')->orWhereColumn('last_error_at', '>', 'last_success_at')))
            ->orderByRaw('greatest(last_success_at, last_error_at, standing_since) desc nulls last')->orderBy('id')->paginate(self::PER_PAGE);

        return response()->json([
            'data' => array_map(ResearchView::host(...), $found->items()),
            'meta' => ['total' => $found->total(), 'current_page' => $found->currentPage(), 'last_page' => $found->lastPage(), 'per_page' => $found->perPage(),
                'kinds' => ResearchView::all('kinds', SourceKind::all()), 'reasons' => ResearchView::all('closed_because', ResearchHost::REASONS)],
        ]);
    }

    public function show(ResearchHost $host): JsonResponse
    {
        return response()->json(['data' => [
            ...ResearchView::hostInFull($host->loadCount('pages')),
            'kinds' => ResearchView::all('kinds', SourceKind::all()),
            'reasons' => ResearchView::all('closed_because', ResearchHost::REASONS),
            'visits' => $host->visits()->orderByDesc('id')->limit(20)->get()->map(ResearchView::visit(...))->all(),
            'read_pages' => $host->pages()->orderByRaw('visited_at desc nulls last')->limit(30)->get()->map(ResearchView::page(...))->all(),
        ]]);
    }

    /** Closes a site nobody has read yet, or any other by its name. */
    public function store(Request $request): JsonResponse
    {
        $said = $request->validate([
            'host' => ['required', 'string', 'max:255'],
            'with_subdomains' => ['sometimes', 'boolean'],
            ...$this->standing(),
        ]);
        $address = Address::of('https://'.preg_replace('~^https?://|/.*$~i', '', trim($said['host'])).'/');

        if ($address === null) {
            return Refusal::because(['not_a_name'], 'strategy_fetch');
        }

        $host = $this->rules->of($address->host);

        if (isset($said['with_subdomains']) && $said['with_subdomains'] !== $host->with_subdomains) {
            $this->rules->describe($host, ['with_subdomains' => $said['with_subdomains']], $request->user());
        }

        return $this->stood($host, $said, $request);
    }

    public function stand(Request $request, ResearchHost $host): JsonResponse
    {
        return $this->stood($host, $request->validate($this->standing()), $request);
    }

    public function update(Request $request, ResearchHost $host): JsonResponse
    {
        $this->rules->describe($host, $request->validate([
            'kind' => ['sometimes', 'required', Rule::in(SourceKind::all())],
            'publisher' => ['sometimes', 'nullable', 'string', 'max:255'],
            'licence' => ['sometimes', 'nullable', 'string', 'max:160'],
            'terms_address' => ['sometimes', 'nullable', 'url:https', 'max:2048'],
            'may_render' => ['sometimes', 'required', 'boolean'],
            'with_subdomains' => ['sometimes', 'required', 'boolean'],
            'keeps_wording' => ['sometimes', 'required', 'boolean'],
            'closed_paths' => ['sometimes', 'present', 'array', 'max:50'],
            'closed_paths.*' => ['string', 'max:300', 'starts_with:/'],
            'excerpt_length' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:600'],
            'keep_days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:3650'],
            'seconds_between' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:86400'],
            'pages_a_day' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:10000'],
        ]), $request->user());

        return $this->show($host->refresh());
    }

    public function page(ResearchPage $page, Observations $observations): JsonResponse
    {
        $version = $page->newestVersion();
        $facts = $version === null ? [] : $observations->of($version);

        return response()->json(['data' => [
            ...ResearchView::page($page),
            'host_id' => $page->research_host_id, 'host' => $page->host()->value('host'),
            'versions' => $page->versions()->orderByDesc('number')->limit(20)->get()->map(ResearchView::version(...))->all(),
            'facts' => array_map(ResearchView::fact(...), array_slice($facts, 0, self::FACTS)),
            'facts_in_all' => count($facts),
        ]]);
    }

    public function translate(Request $request, ResearchPage $page, Translations $translations, Observations $observations): JsonResponse
    {
        $said = $request->validate(['language' => ['required', Rule::in(['ar', 'en'])]]);
        $version = $page->newestVersion();
        $made = $version === null ? Translations::NOTHING_LEFT : $translations->make($version, $said['language'], $request->user());

        return is_string($made) ? Refusal::because([$made], 'strategy_fetch') : $this->page($page, $observations);
    }

    /** @return array<string, list<mixed>> */
    private function standing(): array
    {
        return [
            'standing' => ['required', Rule::in([ResearchHost::OPEN, ResearchHost::PAUSED, ResearchHost::EXCLUDED])],
            'because' => ['exclude_if:standing,'.ResearchHost::OPEN, 'required', Rule::in(ResearchHost::REASONS)],
        ];
    }

    /** @param  array<string, mixed>  $said */
    private function stood(ResearchHost $host, array $said, Request $request): JsonResponse
    {
        match ($said['standing']) {
            ResearchHost::PAUSED => $this->rules->pause($host, $said['because'], $request->user()),
            ResearchHost::EXCLUDED => $this->rules->exclude($host, $said['because'], $request->user()),
            default => $this->rules->open($host, $request->user()),
        };

        return $this->show($host->refresh());
    }
}
