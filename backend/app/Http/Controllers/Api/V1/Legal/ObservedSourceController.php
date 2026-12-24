<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Discovery\LawResearchShown;
use App\Domain\Legal\Discovery\ObservedSources;
use App\Domain\Legal\Refusal as Problems;
use App\Domain\Legal\Worded;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\LegalObservedSource;
use App\Models\LegalSource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Texts of the law that were found and not entered.
 *
 * They are read here with how they stand. Taking one up makes it a proposal like any other, and what follows is
 * the review, the permission to read and the approval that were always there.
 */
final class ObservedSourceController extends Controller
{
    private const WITH = ['source.jurisdiction:id,name,name_ar', 'source.authority:id,name,name_ar', 'source.reviewer:id,name', 'taker:id,name'];

    /** @var array<string, list<string>> */
    private const STATES = [
        'observed' => [LegalSource::OBSERVED],
        'taken_up' => [LegalSource::PROPOSED, LegalSource::ACCEPTED, LegalSource::RETIRED],
        'set_aside' => [LegalSource::REJECTED],
    ];

    public function __construct(private readonly ObservedSources $sources) {}

    public function index(Request $request): JsonResponse
    {
        $asked = $request->validate([
            'state' => ['sometimes', 'string', Rule::in(array_keys(self::STATES))],
            'jurisdiction_id' => ['sometimes', 'integer'],
            'topic' => ['sometimes', 'string', Rule::in(CountryPack::TOPICS)],
            'page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $page = LegalObservedSource::query()
            ->with(['source' => static fn ($source) => $source->withCount(['changes as open_changes_count' => static fn ($change) => $change->where('state', 'open')]), ...self::WITH])
            ->whereHas('source', static fn ($source) => $source->whereIn('review_state', self::STATES[$asked['state'] ?? 'observed'])
                ->when($asked['jurisdiction_id'] ?? null, static fn ($q, $place) => $q->whereIn('jurisdiction_id', Jurisdiction::idsWithin((int) $place))))
            ->when($asked['topic'] ?? null, static fn ($q, $topic) => $q->where('topic', $topic))
            ->latest('id')->paginate((int) ($asked['per_page'] ?? 25), page: (int) ($asked['page'] ?? 1));

        return response()->json([
            'data' => $page->getCollection()->map(LawResearchShown::observed(...))->values(),
            'meta' => [
                'total' => $page->total(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage(),
                'may_decide' => $request->user()?->hasPermission(Permissions::LEGAL_MANAGE_JURISDICTIONS) === true,
                'subjects' => LawResearchShown::subjects(),
            ],
        ]);
    }

    public function show(Request $request, LegalSource $source): JsonResponse
    {
        return response()->json([
            'data' => LawResearchShown::observedWhole($this->seen($source)),
            'meta' => [
                'may_decide' => $request->user()?->hasPermission(Permissions::LEGAL_MANAGE_JURISDICTIONS) === true,
                // What it can be taken up as: nothing that is entered in another way.
                'kinds' => Worded::all('source_kind', self::kinds()), 'trust_tiers' => Worded::all('trust_tier', LegalSource::AUTHORITATIVE_TIERS),
            ],
        ]);
    }

    public function takeUp(Request $request, LegalSource $source): JsonResponse
    {
        $this->seen($source);
        $said = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'name_ar' => ['sometimes', 'nullable', 'string', 'max:255'],
            'kind' => ['required', 'string', Rule::in(self::kinds())],
            'trust_tier' => ['required', 'string', Rule::in(LegalSource::AUTHORITATIVE_TIERS)],
            'original_language' => ['required', 'string', 'regex:/^[a-z]{2}$/'],
            'authority_id' => ['sometimes', 'nullable', 'integer', 'exists:legal_authorities,id'],
            'document_identifier' => ['sometimes', 'nullable', 'string', 'max:255'], 'terms_note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'staleness_days' => ['sometimes', 'nullable', 'integer', 'between:1,3650'],
            'text_is_permitted' => ['sometimes', 'boolean'],
        ]);

        return $this->answer($this->sources->takeUp($source, $this->by($request), $said));
    }

    public function setAside(Request $request, LegalSource $source): JsonResponse
    {
        $this->seen($source);
        $said = $request->validate(['why' => ['required', 'string', 'max:500']]);

        return $this->answer($this->sources->setAside($source, $this->by($request), $said['why']));
    }

    public function putBack(Request $request, LegalSource $source): JsonResponse
    {
        $this->seen($source);

        return $this->answer($this->sources->putBack($source, $this->by($request)));
    }

    /** @param  array{0: ?LegalSource, 1: list<string>}  $did */
    private function answer(array $did): JsonResponse
    {
        [$source, $problems] = $did;

        if ($source !== null) {
            return response()->json(['data' => LawResearchShown::observedWhole($this->seen($source))]);
        }

        return $problems === ['not_observed'] || $problems === ['missing:reason']
            ? Refusal::because($problems, 'law_research', $problems === ['not_observed'] ? 409 : 422)
            : response()->json(['message' => __('law_research.not_saved', locale: 'en'), 'message_ar' => __('law_research.not_saved', locale: 'ar'), 'problems' => $problems, 'details' => Problems::explain($problems)], 422);
    }

    /** @return list<string> */
    private static function kinds(): array
    {
        return array_values(array_diff(LegalSource::KINDS, [LegalSource::GOVERNMENT_API, 'user_supplied', 'expert_rule']));
    }

    /** One that was entered by hand has no such page. */
    private function seen(LegalSource $source): LegalObservedSource
    {
        return LegalObservedSource::query()->with(self::WITH)->where('legal_source_id', $source->id)->firstOrFail();
    }

    private function by(Request $request): User
    {
        /** @var User $by */
        $by = $request->user();

        return $by;
    }
}
