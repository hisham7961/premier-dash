<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Discovery\LawLimits;
use App\Domain\Legal\Discovery\LawResearchShown;
use App\Domain\Legal\Discovery\ListedSites;
use App\Domain\Legal\Discovery\ObservedSources;
use App\Domain\Legal\Monitoring\Watch\PaidResearch;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Models\LegalHostRule;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** How research into the law stands for the whole installation: its limits, and the sites of public bodies it reads. */
final class LawResearchController extends Controller
{
    public function __construct(private readonly ListedSites $sites, private readonly ObservedSources $observed) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'data' => [
                ...LawResearchShown::limits(),
                'paid_research_is_on' => PaidResearch::isOn(),
                'sites' => $this->sites->all()->map(LawResearchShown::rule(...))->all(),
                'observed' => $this->observed->count(),
            ],
            'meta' => ['may_change' => $request->user()?->hasPermission(Permissions::LEGAL_MANAGE_SETTINGS) === true],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $said = $request->validate([
            'is_unattended' => ['required', 'boolean'],
            'limits' => ['present', 'array:'.implode(',', array_keys(LawLimits::SHIPPED))],
            ...collect(LawLimits::SHIPPED)->mapWithKeys(static fn (array $one, string $name): array => ['limits.'.$name => ['sometimes', 'integer', 'between:1,'.$one['most']]])->all(),
        ]);
        /** @var User $by */
        $by = $request->user();
        $this->sites->setLimits((bool) $said['is_unattended'], $said['limits'], $by);

        return $this->show($request);
    }

    public function listSite(Request $request): JsonResponse
    {
        $said = $request->validate([
            'host' => ['required', 'string', 'max:255'],
            'with_subdomains' => ['sometimes', 'boolean'],
            'standing' => ['required', Rule::in([LegalHostRule::OFFICIAL, LegalHostRule::REFUSED])],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer', 'exists:jurisdictions,id'],
            'start_address' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);
        /** @var User $by */
        $by = $request->user();
        [$rule, $problems] = $this->sites->list($said, $by);

        return $rule === null
            ? Refusal::because($problems, 'law_research', $problems === ['site_is_listed'] ? 409 : 422)
            : response()->json(['data' => LawResearchShown::rule($rule)], 201);
    }

    public function removeSite(Request $request, LegalHostRule $site): JsonResponse
    {
        /** @var User $by */
        $by = $request->user();
        $this->sites->remove($site, $by);

        return response()->json(null, 204);
    }
}
