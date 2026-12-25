<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Guardrails\GroupAuthority;
use App\Domain\Legal\Guardrails\GuardedOperation;
use App\Domain\Legal\Guardrails\GuardrailPreview;
use App\Domain\Legal\Guardrails\GuardrailVocabulary;
use App\Domain\Legal\Guardrails\PolicyDefinition;
use App\Domain\Legal\Guardrails\PolicyRegistry;
use App\Domain\Legal\Guardrails\RuleStanding;
use App\Domain\Legal\Guardrails\TriedVersion;
use App\Domain\Legal\LegalFactKey;
use App\Http\Controllers\Controller;
use App\Http\Guardrails\GuardrailPresenter;
use App\Http\Guardrails\PastOperations;
use App\Http\Guardrails\WhatItWasAbout;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalGuardrailPolicy;
use App\Models\LegalGuardrailPolicyVersion;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Writing guardrail policies, trying them, and putting an agreed one in force.
 *
 * Nothing here changes what governs except `activate`, and that spends an approval of the exact
 * words. Every other write leaves a proposal waiting and says so.
 */
final class GuardrailPolicyController extends Controller
{
    /** @var list<string> What the presenter reads off a version, loaded with it. */
    private const VERSION = [
        'approval.requester:id,name', 'approval.decider:id,name', 'restores:id,version_number',
        'proposer:id,name', 'activator:id,name',
    ];

    public function __construct(
        private readonly PolicyRegistry $registry,
        private readonly GuardrailPresenter $present,
        private readonly CompanyContext $companies,
        private readonly LegalEntityContext $entities,
    ) {}

    /** Every policy the reader may see, what governs under it and what is waiting to. */
    public function index(Request $request): JsonResponse
    {
        /** @var Collection<int, LegalGuardrailPolicy> $policies */
        $policies = LegalGuardrailPolicy::query()->with(['ruleVersion.rule'])->orderBy('id')->get();
        $versions = $this->currentVersions($policies->modelKeys());

        return response()->json([
            'data' => $policies->map(fn (LegalGuardrailPolicy $policy): array => $this->present->policy(
                $policy,
                $versions[(int) $policy->id]['live'] ?? null,
                $versions[(int) $policy->id]['newest'] ?? null,
            ))->all(),
            'meta' => $this->mayWhat($request->user()),
        ]);
    }

    /** One policy and every version it ever had, newest first. */
    public function show(Request $request, LegalGuardrailPolicy $policy): JsonResponse
    {
        return response()->json([
            'data' => $this->whole($policy),
            'meta' => $this->mayWhat($request->user()),
        ]);
    }

    /**
     * What a form may offer: the entities, companies, places, activities and rules this reader can
     * write a policy about, and for each rule whether anything may be refused over it.
     */
    public function form(): JsonResponse
    {
        $today = BusinessTime::today()->toDateString();

        $rules = LegalRuleVersion::query()
            ->with(['rule.pack'])
            ->where('status', 'active')
            ->orderBy('legal_rule_id')
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        return response()->json([
            'data' => [
                'group' => GroupAuthority::holds($this->companies->user()),
                'companies' => $this->present->companiesOf($this->companies->ids())['companies'],
                'entities' => LegalEntity::query()->orderBy('name')->get()
                    ->map(fn (LegalEntity $entity): ?array => $this->present->entity((int) $entity->id))->filter()->values()->all(),
                'places' => Jurisdiction::query()->orderBy('name')->get(['id'])
                    ->map(fn (Jurisdiction $place): ?array => $this->present->place((int) $place->id))->filter()->values()->all(),
                'activities' => $this->activities($today),
                'rule_versions' => $rules->map(static function (LegalRuleVersion $version) use ($today): array {
                    $problems = RuleStanding::problemsAsGrounds($version, $today);

                    return [
                        'id' => (int) $version->id,
                        'label' => trim(($version->rule?->key ?? '').' '.$version->version_label),
                        'title' => $version->rule?->title,
                        'title_ar' => $version->rule?->title_ar,
                        'may_refuse' => $problems === [],
                        'why_not' => array_map(GuardrailVocabulary::problem(...), $problems),
                    ];
                })->all(),
            ],
        ]);
    }

    /**
     * The activities on record for the entities this reader reaches, by code.
     *
     * The code is what a rule and a record are matched on. The words beside it are the ones on the
     * licence, so they are in whichever language it was written in.
     *
     * @return list<array{code: string, label: string}>
     */
    private function activities(string $today): array
    {
        return LegalEntityFact::query()
            ->whereIn('fact_key', [LegalFactKey::LICENSED_ACTIVITY, LegalFactKey::ACTUAL_ACTIVITY])
            ->authoritative()
            ->effectiveOn(CarbonImmutable::parse($today))
            ->orderBy('id')
            ->get()
            ->filter(static fn (LegalEntityFact $fact): bool => is_string($fact->value['code'] ?? null) && $fact->value['code'] !== '')
            ->unique(static fn (LegalEntityFact $fact): string => $fact->value['code'])
            ->sortBy(static fn (LegalEntityFact $fact): string => $fact->value['code'])
            ->map(static fn (LegalEntityFact $fact): array => ['code' => $fact->value['code'], 'label' => (string) ($fact->value['label'] ?? '')])
            ->values()
            ->all();
    }

    /** Write a policy about something no policy covers yet. It governs nothing until it is approved. */
    public function store(Request $request): JsonResponse
    {
        [$version, $problems] = $this->registry->propose(
            $request->validate($this->selectorRules()),
            $this->content($request),
            $request->user(),
            $request->validate(['note' => ['sometimes', 'nullable', 'string', 'max:2000']])['note'] ?? null,
        );

        return $version === null
            ? $this->refused($problems, 'guardrails.policy_rejected')
            : response()->json($this->waiting($version), 201);
    }

    /** Write the next version of a policy. The one in force goes on governing until this is agreed. */
    public function revise(Request $request, LegalGuardrailPolicy $policy): JsonResponse
    {
        [$version, $problems] = $this->registry->revise(
            $policy,
            $this->content($request),
            $request->user(),
            $request->validate(['note' => ['sometimes', 'nullable', 'string', 'max:2000']])['note'] ?? null,
        );

        return $version === null
            ? $this->refused($problems, 'guardrails.policy_rejected')
            : response()->json($this->waiting($version), 201);
    }

    /** Propose going back to what an earlier version said. */
    public function rollBack(Request $request, LegalGuardrailPolicy $policy): JsonResponse
    {
        $asked = $request->validate([
            'version_number' => ['required', 'integer', 'min:1'],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        /** @var LegalGuardrailPolicyVersion|null $earlier */
        $earlier = $policy->versions()->where('version_number', $asked['version_number'])->first();

        [$version, $problems] = $earlier === null
            ? [null, ['unknown:version']]
            : $this->registry->restore($policy, $earlier, $request->user(), $asked['note'] ?? null);

        return $version === null
            ? $this->refused($problems, 'guardrails.policy_rejected')
            : response()->json($this->waiting($version), 201);
    }

    /** Ask for a policy to stop applying. It goes on applying until that is agreed. */
    public function end(Request $request, LegalGuardrailPolicy $policy): JsonResponse
    {
        $asked = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:2000']]);

        [$version, $problems] = $this->registry->end($policy, $asked['reason'], $request->user());

        return $version === null
            ? $this->refused($problems, 'guardrails.policy_rejected')
            : response()->json($this->waiting($version), 201);
    }

    /** Put an agreed version in force. The one act here that changes what governs. */
    public function activate(Request $request, LegalGuardrailPolicyVersion $version): JsonResponse
    {
        [$live, $problems] = $this->registry->putInForce($version, $request->user());

        if ($live === null) {
            return $this->refused($problems, 'guardrails.activation_rejected');
        }

        /** @var LegalGuardrailPolicy $policy */
        $policy = $live->policy()->firstOrFail();

        return response()->json(['data' => $this->whole($policy), 'meta' => $this->mayWhat($request->user())]);
    }

    /** What a saved version would answer, now and to what was really done. Changes nothing. */
    public function replay(Request $request, LegalGuardrailPolicyVersion $version, GuardrailPreview $preview, PastOperations $past): JsonResponse
    {
        $days = $this->days($request);

        /** @var LegalGuardrailPolicy $policy */
        $policy = $version->policy()->with('ruleVersion.rule')->firstOrFail();

        if (($problem = PolicyDefinition::unrunnable($policy, $version)) !== null) {
            return $this->refused([$problem], 'guardrails.policy_rejected');
        }

        return $this->tried($policy, TriedVersion::of($policy, $version), $days, $preview, $past);
    }

    /** The same for what somebody has typed and not saved. */
    public function dryRun(Request $request, GuardrailPreview $preview, PastOperations $past): JsonResponse
    {
        $days = $this->days($request);
        $existing = $request->validate(['policy_id' => ['sometimes', 'nullable', 'integer', 'min:1']])['policy_id'] ?? null;

        /** @var LegalGuardrailPolicy|null $policy */
        $policy = $existing === null ? null : LegalGuardrailPolicy::query()->with('ruleVersion.rule')->findOrFail($existing);
        $selectors = $policy === null ? $request->validate($this->selectorRules()) : self::selectorsOf($policy);
        $content = $this->content($request);

        // The words are not what is being tried, so a title nobody has thought of yet is no reason
        // to refuse.
        $problems = array_values(array_filter(
            PolicyDefinition::problems($selectors, $content),
            static fn (string $problem): bool => ! in_array($problem, ['missing:title', 'missing:title_ar', 'missing:rationale'], true),
        ));

        $company = $selectors['company_id'] ?? null;
        $entity = $selectors['legal_entity_id'] ?? null;

        if ($company !== null && ! $this->companies->isGranted((int) $company)) {
            $problems[] = 'unknown:company';
        }

        if ($entity !== null && ! $this->entities->isGranted((int) $entity)) {
            $problems[] = 'unknown:legal_entity';
        }

        if ($problems !== []) {
            return $this->refused($problems, 'guardrails.policy_rejected');
        }

        $policy ??= new LegalGuardrailPolicy($selectors);

        return $this->tried($policy, TriedVersion::typed($selectors, $content, $policy), $days, $preview, $past);
    }

    private function tried(LegalGuardrailPolicy $policy, TriedVersion $tried, int $days, GuardrailPreview $preview, PastOperations $past): JsonResponse
    {
        [$companyIds, $entityIds] = $preview->reachOf($policy, $this->companies->ids(), $this->entities->ids());
        $operations = $policy->operation === null ? GuardedOperation::keys() : [(string) $policy->operation];
        $today = BusinessTime::today();
        $from = $today->subDays($days);

        // A policy about an entity is met by what its companies do, and one about a company by what
        // is done for its entity. Never past what the reader has selected.
        $companies = array_values(array_intersect($this->companies->ids(), [
            ...$companyIds,
            ...LegalEntity::query()->whereKey($entityIds)->get()->flatMap(static fn (LegalEntity $entity): array => $entity->linkedCompanyIds())->all(),
        ]));
        $entities = array_values(array_intersect($this->entities->ids(), [
            ...$entityIds,
            ...$this->entities->entityIdsForCompanies($companyIds),
        ]));

        $done = $preview->over($past->since(BusinessTime::dayStart($from), $companies, $entities, $operations), $tried);
        $now = $preview->rightNow($companyIds, $entityIds, $operations, $tried);

        return response()->json([
            'data' => [
                'now' => array_map(fn (array $answer): array => ['operation' => $answer['operation']]
                    + $this->present->answer($answer['operation'], $answer['unit'], $answer['assessment']), array_slice($now, 0, GuardrailPreview::LISTED)),
                'past' => [
                    'from' => $from->toDateString(),
                    'to' => $today->toDateString(),
                    'days' => $days,
                    'looked_at' => $done['looked_at'],
                    'left_out' => $done['left_out'],
                    'different' => $done['different'],
                    'by_operation' => $done['by_operation'],
                    'answers' => array_map(fn (array $answer): array => [
                        'at' => $answer['past']->at->toIso8601String(),
                        'operation' => $answer['past']->operation,
                        'summary' => $answer['past']->summary,
                        'what' => WhatItWasAbout::named($answer['past']->operation, $answer['past']->summary),
                        'before' => $answer['before'],
                    ] + $this->present->answer($answer['past']->operation, $answer['assessment']->unit, $answer['assessment']), $done['answers']),
                    'not_listed' => $done['not_listed'],
                ],
            ],
            'meta' => ['as_of' => now()->toIso8601String()],
        ]);
    }

    /** @return array<string, mixed> */
    private function whole(LegalGuardrailPolicy $policy): array
    {
        $policy->load('ruleVersion.rule');

        $versions = $policy->versions()->with(self::VERSION)->get();
        $live = $versions->first(static fn (LegalGuardrailPolicyVersion $version): bool => $version->isLive());

        return $this->present->policy($policy, $live, $versions->first()) + [
            'versions' => $versions->map(fn (LegalGuardrailPolicyVersion $version): array => $this->present->version($version))->all(),
        ];
    }

    /**
     * A proposal, and the plain statement that nothing has changed yet.
     *
     * @return array<string, mixed>
     */
    private function waiting(LegalGuardrailPolicyVersion $version): array
    {
        /** @var LegalGuardrailPolicy $policy */
        $policy = $version->policy()->firstOrFail();
        $approval = $version->approval()->first();
        $refusing = $approval !== null && GuardrailVocabulary::decisionNeeds((string) $approval->operation)['second_person'];

        return [
            'data' => $this->whole($policy),
            'message' => __($refusing ? 'guardrails.enforcement_waits' : 'guardrails.policy_waits'),
        ];
    }

    /**
     * The version in force and the newest one, for many policies in two queries.
     *
     * @param  list<int>  $policyIds
     * @return array<int, array{live?: LegalGuardrailPolicyVersion, newest?: LegalGuardrailPolicyVersion}>
     */
    private function currentVersions(array $policyIds): array
    {
        $found = [];

        $rows = LegalGuardrailPolicyVersion::query()
            ->whereIn('legal_guardrail_policy_id', $policyIds)
            ->whereIn('state', [LegalGuardrailPolicyVersion::LIVE, LegalGuardrailPolicyVersion::PROPOSED])
            ->with(self::VERSION)
            ->orderBy('version_number')
            ->get();

        foreach ($rows as $version) {
            $policy = (int) $version->legal_guardrail_policy_id;

            if ($version->isLive()) {
                $found[$policy]['live'] = $version;
            }

            // Ascending, so the last one standing is the newest.
            $found[$policy]['newest'] = $version;
        }

        return $found;
    }

    /** @return array<string, mixed> */
    private function mayWhat(?User $user): array
    {
        return [
            'as_of' => now()->toIso8601String(),
            'may_write' => $user?->hasPermission(Permissions::LEGAL_MANAGE_SETTINGS) ?? false,
            'may_agree_to_refusals' => $user?->hasPermission(Permissions::LEGAL_APPROVE_RULES) ?? false,
            'is_owner' => (bool) $user?->actsAsOwner(),
        ];
    }

    private function days(Request $request): int
    {
        return (int) ($request->validate(['days' => ['sometimes', 'integer', 'min:1', 'max:365']])['days'] ?? 90);
    }

    /**
     * Shapes only. What the words may be, and which go together, is the definition's to say, so
     * that somebody who sends an unknown one is told which and not that a rule failed.
     *
     * @return array<string, list<string>>
     */
    private function selectorRules(): array
    {
        return [
            'scope_kind' => ['required', 'string', 'max:16'],
            'company_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'legal_entity_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'operation' => ['sometimes', 'nullable', 'string', 'max:64'],
            'violation_type' => ['sometimes', 'nullable', 'string', 'max:32'],
            'activity_code' => ['sometimes', 'nullable', 'string', 'max:64'],
            'severity' => ['sometimes', 'nullable', 'string', 'max:16'],
            'legal_rule_version_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, mixed> */
    private function content(Request $request): array
    {
        return $request->validate([
            'mode' => ['sometimes', 'string', 'max:16'],
            'advice' => ['sometimes', 'string', 'max:16'],
            'trigger' => ['sometimes', 'string', 'max:16'],
            'title' => ['sometimes', 'nullable', 'string', 'max:160'],
            'title_ar' => ['sometimes', 'nullable', 'string', 'max:160'],
            'rationale' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'on_outage' => ['sometimes', 'nullable', 'string', 'max:16'],
            'on_stale_rule' => ['sometimes', 'nullable', 'string', 'max:16'],
            'on_integration_unavailable' => ['sometimes', 'nullable', 'string', 'max:16'],
            'on_missing_evidence' => ['sometimes', 'nullable', 'string', 'max:16'],
            'escalate_after_hours' => ['sometimes', 'nullable', 'integer'],
        ]);
    }

    /** @return array<string, mixed> */
    private static function selectorsOf(LegalGuardrailPolicy $policy): array
    {
        return $policy->only([
            'scope_kind', 'company_id', 'legal_entity_id', 'jurisdiction_id', 'operation',
            'violation_type', 'activity_code', 'severity', 'legal_rule_version_id',
        ]);
    }

    /** @param  list<string>  $problems */
    private function refused(array $problems, string $lead): JsonResponse
    {
        return response()->json([
            'error' => 'unprocessable',
            'message' => GuardrailVocabulary::problemsInWords($problems, app()->getLocale()) ?: __($lead),
            'problems' => $problems,
            'details' => array_map(static fn (string $problem): array => ['key' => $problem] + GuardrailVocabulary::problem($problem), $problems),
        ], 422);
    }
}
