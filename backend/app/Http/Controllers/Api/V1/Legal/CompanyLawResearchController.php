<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Discovery\CompanyLawResearch;
use App\Domain\Legal\Discovery\Discoveries;
use App\Domain\Legal\Discovery\LawResearchShown;
use App\Domain\Legal\Rules\RuleCitation;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalResearchErrand;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Research into the law for one company: what it wants looked for, and what was looked for on its account. */
final class CompanyLawResearchController extends Controller
{
    public function __construct(private readonly CompanyLawResearch $research) {}

    public function show(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'between:1,100']]);
        $page = LegalResearchErrand::query()->where('legal_entity_id', $entity->id)
            ->with(['discovery.jurisdiction:id,name,name_ar', 'search.jurisdiction:id,name,name_ar', 'asker:id,name'])
            ->latest('id')->paginate((int) ($asked['per_page'] ?? 25), page: (int) ($asked['page'] ?? 1));
        $may = static fn (string $what): bool => $request->user()?->hasPermission($what) === true;

        return response()->json([
            'data' => ['preferences' => LawResearchShown::preferences($this->research->of($entity)), 'asked_for' => $page->getCollection()->map(LawResearchShown::errand(...))->values()],
            'meta' => [
                'total' => $page->total(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage(),
                'may_change' => $may(Permissions::LEGAL_MANAGE_SETTINGS), 'may_ask' => $may(Permissions::LEGAL_MANAGE_JURISDICTIONS),
                'subjects' => array_map(static fn (string $code, array $name): array => ['code' => $code, ...$name], array_keys(RuleCitation::topics()), RuleCitation::topics()),
            ],
        ]);
    }

    public function update(Request $request, LegalEntity $entity): JsonResponse
    {
        $said = $request->validate([
            'is_on' => ['sometimes', 'boolean'], 'may_pay' => ['sometimes', 'boolean'],
            'topics' => ['sometimes', 'nullable', 'array', 'max:'.count(CountryPack::TOPICS)], 'topics.*' => ['string', 'distinct', Rule::in(CountryPack::TOPICS)],
            'languages' => ['sometimes', 'nullable', 'array', 'max:10'], 'languages.*' => ['string', 'distinct', 'regex:/^[a-z]{2}$/'],
            'left_out_places' => ['sometimes', 'array', 'max:300'], 'left_out_places.*' => ['integer', 'distinct', 'exists:jurisdictions,id'],
        ]);
        /** @var User $by */
        $by = $request->user();

        return response()->json(['data' => LawResearchShown::preferences($this->research->change($entity, $said, $by))]);
    }

    /** A walk on the account of the company, under its budget for research into the law. */
    public function look(Request $request, LegalEntity $entity, Discoveries $discoveries): JsonResponse
    {
        $said = $request->validate([
            'jurisdiction_id' => ['required', 'integer', 'exists:jurisdictions,id'],
            'topic' => ['sometimes', 'nullable', 'string', Rule::in(CountryPack::TOPICS)],
        ]);
        /** @var User $by */
        $by = $request->user();
        [$walk, $problems] = $discoveries->ask(Jurisdiction::query()->findOrFail($said['jurisdiction_id']), $said['topic'] ?? null, $by, $entity);

        return $walk === null
            ? Refusal::because($problems, 'law_research', $problems === ['looked_for_already'] ? 409 : 422)
            : response()->json(['data' => LawResearchShown::walk($walk->load(['finds', 'asker', 'jurisdiction']))], 202);
    }
}
