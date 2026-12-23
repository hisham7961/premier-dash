<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Capabilities\PlaceSupport;
use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\Monitoring\ReEvaluation;
use App\Domain\Legal\Packs\PackDryRuns;
use App\Domain\Legal\Packs\PackSheet;
use App\Domain\Legal\Packs\PathToForce;
use App\Domain\Legal\Packs\PlaceCoverage;
use App\Domain\Legal\Rules\LawOnADay;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Rules\RuleWords;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalRuleVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * V4 §6's compliance packs: what this platform holds about one topic of one country's law.
 *
 * Thin, like {@see LegalSourceController}. Every decision is in {@see CountryPackRegistry}, and the
 * reason is the same: a curator filling in a pack should see everything wrong with it at once, which
 * means the registry answers `[result, problems]` and this translates problems into status codes.
 *
 * ## Coverage is read here and never written
 *
 * Every pack response carries the jurisdiction's derived `coverage_status`, because §4 is binding on
 * what a client does with its absence:
 *
 * > No coverage means unknown, not 100% compliance.
 *
 * It is a field this controller returns and has no route to set. `CoverageIsDerivedTest` holds the
 * tree to exactly two writers, neither of them in `app/Http`.
 *
 * ## Why publication is two requests and not one
 *
 * `POST .../publication` returns an approval to be decided; `POST .../publish` consumes it. §8 asks
 * to "obtain approval, activate only when valid", and splitting the two is what makes the approval
 * bindable to a digest of the pack's actual rules. A pack whose rules moved between the two requests
 * fails the second with `digest_mismatch` — §4's "changes invalidate approval", working rather than
 * merely declared. A single endpoint could not do that: there would be nothing for the approval to
 * have been granted *before*.
 *
 * ## Synthetic packs are visible, and labelled
 *
 * `test_only` packs exist so the engine can be exercised against a country whose law nobody has
 * researched. They are returned with `test_only: true` and never counted toward coverage, and the
 * meta note on every list says so. Hiding them would be worse: a curator who cannot see the
 * synthetic pack in a jurisdiction cannot tell why its topic looks taken.
 */
class CountryPackController extends Controller
{
    public function __construct(
        private readonly CountryPackRegistry $registry,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * The packs.
     *
     * No pagination, for the reason the source list has none: a country has a handful of topics, and
     * the Country Builder needs the set to show which are covered and which are not.
     */
    public function index(Request $request): JsonResponse
    {
        $query = CountryPack::query()
            ->with(['jurisdiction:id,code,level,name,name_ar,country_code,coverage_status'])
            ->withCount('versions');

        if ($request->integer('jurisdiction_id') > 0) {
            $query->whereIn('jurisdiction_id', Jurisdiction::idsWithin($request->integer('jurisdiction_id')));
        }

        // A pack nobody has written a version of says nothing, and a place can hold many.
        if ($request->boolean('begun')) {
            $query->whereHas('versions');
        }

        if ($request->string('topic')->isNotEmpty()) {
            $query->where('topic', $request->string('topic')->value());
        }

        // Default to the real ones. A reader asking "what does this platform hold about AE VAT"
        // should not be answered with a fixture, and `?include=synthetic` is how a curator asks.
        if ($request->string('include')->value() !== 'synthetic') {
            $query->real();
        }

        $packs = $query->with('versions')->orderBy('topic')->orderBy('code')->get();
        $on = BusinessTime::today()->toDateString();

        return response()->json([
            'data' => $packs->map(fn (CountryPack $pack): array => $this->present($pack) + self::standing($pack, $on))->all(),
            'meta' => [
                'topics' => CountryPack::TOPICS,
                'note' => __('legal.country_pack_coverage_is_derived'),
            ],
        ]);
    }

    /** One pack, with its versions newest first. */
    public function show(int $pack, PathToForce $path): JsonResponse
    {
        $row = CountryPack::query()
            ->with(['jurisdiction:id,code,level,name,name_ar,country_code,coverage_status'])
            ->whereKey($pack)
            ->first();

        if ($row === null) {
            return response()->json(['message' => __('legal.country_pack_not_found')], 404);
        }

        $versions = CountryPackVersion::query()
            ->where('country_pack_id', $row->id)
            ->withCount('ruleVersions')
            ->orderByDesc('id')
            ->get();
        $standing = LawOnADay::of($row, BusinessTime::today()->toDateString())->standing;

        return response()->json([
            'data' => $this->present($row) + [
                'topic_name' => RuleCitation::topics()[$row->topic] ?? null,
                'standing' => PlaceCoverage::worded($standing),
                'versions' => $versions
                    ->map(fn (CountryPackVersion $version): array => $this->presentVersion($version) + [
                        'worded' => RuleWords::say('status.'.$version->status),
                        // Where it stands on its way, and what somebody has to do next. One that was
                        // replaced or taken back has come to the end of it.
                        'path' => $version->isActive() || PackSheet::isOnItsWay($version) ? $path->ofPack($version) : null,
                        'tried_out' => PackDryRuns::told(PackDryRuns::last($version), $version),
                    ])
                    ->all(),
            ],
            'meta' => ['note' => __('legal.country_pack_coverage_is_derived')],
        ]);
    }

    /** Create a pack. It holds nothing until a version is recorded and published. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'jurisdiction_id' => ['required', 'integer'],
            'topic' => ['required', 'string', 'max:32'],
            'code' => ['required', 'string', 'max:64'],
            'title' => ['required', 'string', 'max:255'],
            'title_ar' => ['required', 'string', 'max:255'],
            'test_only' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:4000'],
        ]);

        [$pack, $problems] = $this->registry->createPack($data, $request->user());

        if ($pack === null) {
            return Refusal::because($problems, 'legal_rules', in_array('unknown:jurisdiction_id', $problems, true) ? 404 : 422);
        }

        $this->audit->log('legal.country_pack.created', $pack, [], [
            'jurisdiction_id' => (int) $pack->jurisdiction_id,
            'topic' => $pack->topic,
            'code' => $pack->code,
            'test_only' => $pack->isSynthetic(),
        ], $request->user());

        return response()->json([
            'data' => $this->present($pack),
            'meta' => ['note' => __('legal.country_pack_holds_nothing_yet')],
        ], 201);
    }

    /**
     * Change a pack's own description.
     *
     * Not its country, its topic or whether it is synthetic: those decide what every version beneath
     * it was reviewed as, and the registry refuses each by name.
     */
    public function update(Request $request, int $pack): JsonResponse
    {
        $row = CountryPack::query()->whereKey($pack)->first();

        if ($row === null) {
            return response()->json(['message' => __('legal.country_pack_not_found')], 404);
        }

        $data = $request->validate([
            // Declared so the registry's refusal is what a client meets, rather than `validated()`
            // dropping them and the request quietly succeeding while ignoring half of what was sent.
            'jurisdiction_id' => ['sometimes'],
            'topic' => ['sometimes'],
            'test_only' => ['sometimes'],
            'code' => ['sometimes', 'string', 'max:64'],
            'title' => ['sometimes', 'string', 'max:255'],
            'title_ar' => ['sometimes', 'string', 'max:255'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:4000'],
        ]);

        [$updated, $problems] = $this->registry->updatePack($row, $data);

        if ($updated === null) {
            return Refusal::because($problems, 'legal_rules');
        }

        $this->audit->log('legal.country_pack.updated', $updated, array_keys($data), [], $request->user());

        return response()->json(['data' => $this->present($updated)]);
    }

    /** Record a version of a pack. It starts as a draft and carries no rules yet. */
    public function storeVersion(Request $request, int $pack): JsonResponse
    {
        $row = CountryPack::query()->whereKey($pack)->first();

        if ($row === null) {
            return response()->json(['message' => __('legal.country_pack_not_found')], 404);
        }

        $data = $request->validate([
            'version_label' => ['required', 'string', 'max:64'],
            'summary' => ['nullable', 'string', 'max:4000'],
            'summary_ar' => ['nullable', 'string', 'max:4000'],
            'published_on' => ['nullable', 'date'],
            'effective_from' => ['nullable', 'date'],
            'effective_to' => ['nullable', 'date'],
            'supersedes_id' => ['nullable', 'integer'],
            // Refused by the registry, declared here so the refusal is what a client meets.
            'status' => ['sometimes'],
            'content_digest' => ['sometimes'],
            'approval_id' => ['sometimes'],
        ]);

        [$version, $problems] = $this->registry->recordVersion($row, $data, $request->user());

        if ($version === null) {
            return Refusal::because($problems, 'legal_rules', in_array('unknown:supersedes_id', $problems, true) ? 404 : 422);
        }

        $this->audit->log('legal.country_pack_version.recorded', $version, [], [
            'country_pack_id' => (int) $version->country_pack_id,
            'version_label' => $version->version_label,
        ], $request->user());

        return response()->json([
            'data' => $this->presentVersion($version),
            'meta' => ['note' => __('legal.country_pack_version_is_a_draft')],
        ], 201);
    }

    /**
     * Move a version along its review states.
     *
     * Everything except `active`: putting a pack in front of readers needs an approval, and this
     * endpoint cannot reach it. `unavailable` and `unsupported` are reachable here on purpose —
     * recording that a country's law could not be obtained is a finding, not a failure to record.
     */
    public function markVersion(Request $request, int $pack, int $version): JsonResponse
    {
        $row = $this->versionOf($pack, $version);

        if ($row === null) {
            return response()->json(['message' => __('legal.country_pack_version_not_found')], 404);
        }

        $data = $request->validate([
            'status' => ['required', 'string', 'max:32'],
            'note' => [
                Rule::requiredIf(in_array($request->input('status'), CountryPackVersion::WITHOUT_LAW, true)),
                'nullable', 'string', 'max:2000',
            ],
        ]);

        [$marked, $problems] = $this->registry->markVersion($row, $data['status'], $request->user(), $data['note'] ?? null);

        if ($marked === null) {
            return Refusal::because($problems, 'legal_rules');
        }

        $this->audit->log('legal.country_pack_version.marked', $marked, ['status'], [
            'status' => $marked->status,
            'note' => $marked->status_note,
        ], $request->user());

        return response()->json(['data' => $this->presentVersion($marked)]);
    }

    /**
     * Ask for permission to publish a version.
     *
     * Returns the approval to be decided, never a publication. The approval is bound to a digest of
     * the pack's rules and their expressions, so a rule edited between this request and the
     * publication makes it stop matching.
     */
    public function requestPublication(Request $request, int $pack, int $version): JsonResponse
    {
        $row = $this->versionOf($pack, $version);

        if ($row === null) {
            return response()->json(['message' => __('legal.country_pack_version_not_found')], 404);
        }

        [$approval, $problems] = $this->registry->requestPublication($row, $request->user());

        if ($approval === null) {
            return Refusal::because($problems, 'legal_rules');
        }

        $this->audit->log('legal.country_pack_version.publication_requested', $row, [], [
            'approval_id' => (int) $approval->id,
            'content_digest' => $approval->subject_version,
        ], $request->user());

        return response()->json([
            'data' => [
                'approval_id' => (int) $approval->id,
                'operation' => $approval->operation,
                'payload_digest' => $approval->payload_digest,
                'expires_at' => $approval->expires_at?->toIso8601String(),
                'status' => $approval->status,
            ],
            'meta' => ['note' => __('legal.country_pack_version_awaits_approval')],
        ], 201);
    }

    /** Publish a version, on an approval granted for exactly these rules. */
    public function publish(Request $request, int $pack, int $version, ReEvaluation $again): JsonResponse
    {
        $row = $this->versionOf($pack, $version);

        if ($row === null) {
            return response()->json(['message' => __('legal.country_pack_version_not_found')], 404);
        }

        $data = $request->validate(['approval_id' => ['required', 'integer']]);

        [$published, $problems] = $this->registry->publish($row, $request->user(), (int) $data['approval_id']);

        if ($published === null) {
            return Refusal::because($problems, 'legal_rules', in_array('unknown:approval', $problems, true) ? 404 : 422);
        }

        $this->audit->log('legal.country_pack_version.published', $published, ['status'], [
            'approval_id' => (int) $data['approval_id'],
            'content_digest' => $published->content_digest,
            'effective_from' => $published->effective_from?->toDateString(),
            'coverage_status' => $published->pack?->jurisdiction?->coverage_status,
        ], $request->user());

        foreach (CountryPackVersion::query()->where('superseded_by_id', $published->id)->get() as $replaced) {
            $this->audit->log('legal.country_pack_version.superseded', $replaced, ['status'], [
                'superseded_by_id' => (int) $published->id,
                'approval_id' => (int) $data['approval_id'],
                'content_digest' => $replaced->content_digest,
            ], $request->user());
        }

        return response()->json([
            'data' => $this->presentVersion($published),
            'meta' => [
                'note' => __('legal.country_pack_version_is_now_live'),
                'entities_to_look_at_again' => $again->afterPack($published, $request->user()),
            ],
        ]);
    }

    /**
     * Withdraw a published version.
     *
     * The reason is required and stored. A figure already computed from this pack still cites it;
     * what changes is that nothing new may, and a reader asking why coverage dropped gets an answer
     * rather than a gap.
     */
    public function withdrawVersion(Request $request, int $pack, int $version, ReEvaluation $again): JsonResponse
    {
        $row = $this->versionOf($pack, $version);

        if ($row === null) {
            return response()->json(['message' => __('legal.country_pack_version_not_found')], 404);
        }

        $data = $request->validate(['reason' => ['required', 'string', 'max:4000']]);

        [$withdrawn, $problems] = $this->registry->withdrawVersion($row, $request->user(), $data['reason']);

        if ($withdrawn === null) {
            return Refusal::because($problems, 'legal_rules');
        }

        $this->audit->log('legal.country_pack_version.withdrawn', $withdrawn, ['status'], [
            'reason' => $withdrawn->withdrawalReason(),
            'coverage_status' => $withdrawn->pack?->jurisdiction?->coverage_status,
            // What it takes out of force with it. None of them is changed, so nothing else says so.
            'rule_version_ids' => LegalRuleVersion::query()->where('country_pack_version_id', $withdrawn->id)
                ->where('status', LegalRuleVersion::ACTIVE)->orderBy('id')->pluck('id')->map(intval(...))->all(),
        ], $request->user());

        return response()->json([
            'data' => $this->presentVersion($withdrawn),
            'meta' => [
                'note' => __('legal.country_pack_version_withdrawal_is_recorded_not_erased'),
                'entities_to_look_at_again' => $again->afterPack($withdrawn, $request->user()),
            ],
        ]);
    }

    /**
     * What this platform holds for a jurisdiction, topic by topic.
     *
     * The Country Builder's coverage view. Every known topic appears, including the ones with no
     * pack at all — §4 again: a topic nobody has researched must read as unknown rather than be
     * absent from a list a reader could mistake for complete.
     */
    public function coverage(Request $request, int $jurisdiction, PlaceSupport $support): JsonResponse
    {
        $row = Jurisdiction::query()->whereKey($jurisdiction)->first();

        if ($row === null) {
            return response()->json(['message' => __('legal.jurisdiction_not_found')], 404);
        }

        $asked = $request->validate(['as_of' => ['sometimes', 'nullable', 'date_format:Y-m-d']]);
        $on = $asked['as_of'] ?? BusinessTime::today()->toDateString();

        return response()->json([
            'data' => [
                'jurisdiction' => [
                    'id' => (int) $row->id,
                    'code' => $row->code,
                    'name' => $row->name,
                    'name_ar' => $row->name_ar,
                    'coverage_status' => $row->coverage_status,
                    'has_coverage' => $row->hasCoverage(),
                ],
                'on' => $on,
                'support' => PlaceSupport::worded($support->ofAll()[(int) $row->id]['level']),
                // The authorities' forms are not among what an engagement opens, nor is what was filed on one.
                'published' => $request->user()?->isFromOutside() === false ? PlaceSupport::published((int) $row->id) : null,
                ...PlaceCoverage::of($row, $on),
            ],
            'meta' => ['note' => __('legal.country_pack_coverage_is_derived')],
        ]);
    }

    /** A version of this pack, or null. Scoped to the pack so a mismatched pair reads as 404. */
    private function versionOf(int $pack, int $version): ?CountryPackVersion
    {
        return CountryPackVersion::query()
            ->where('country_pack_id', $pack)
            ->whereKey($version)
            ->first();
    }

    /** @return array<string, mixed> */
    private function present(CountryPack $pack): array
    {
        return [
            'id' => (int) $pack->id,
            'jurisdiction_id' => (int) $pack->jurisdiction_id,
            'topic' => $pack->topic,
            'code' => $pack->code,
            'title' => $pack->title,
            'title_ar' => $pack->title_ar,
            'test_only' => $pack->isSynthetic(),
            'notes' => $pack->notes,
            'versions_count' => (int) ($pack->versions_count ?? 0),
            'jurisdiction' => $pack->relationLoaded('jurisdiction') && $pack->jurisdiction !== null
                ? [
                    'id' => (int) $pack->jurisdiction->id,
                    'code' => $pack->jurisdiction->code,
                    'level' => $pack->jurisdiction->level,
                    'name' => $pack->jurisdiction->name,
                    'name_ar' => $pack->jurisdiction->name_ar,
                    // Derived from the packs, returned here, settable nowhere.
                    'coverage_status' => $pack->jurisdiction->coverage_status,
                ]
                : null,
        ];
    }

    /**
     * Which of its versions governs today, or how far the subject has got.
     *
     * @return array<string, mixed>
     */
    private static function standing(CountryPack $pack, string $on): array
    {
        $law = LawOnADay::of($pack, $on);
        $of = $law->version ?? $law->nearest;

        return [
            'topic_name' => RuleCitation::topics()[$pack->topic] ?? null,
            'standing' => PlaceCoverage::worded($law->standing),
            'version' => $of === null ? null : [
                ...$of->only(['id', 'version_label']),
                'effective_from' => $of->effective_from?->toDateString(),
                'effective_to' => $of->effective_to?->toDateString(),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function presentVersion(CountryPackVersion $version): array
    {
        return [
            'id' => (int) $version->id,
            'country_pack_id' => (int) $version->country_pack_id,
            'version_label' => $version->version_label,
            'status' => $version->status,
            'status_note' => $version->status_note,
            'summary' => $version->summary,
            'summary_ar' => $version->summary_ar,
            // The legal clock.
            'published_on' => $version->published_on?->toDateString(),
            'effective_from' => $version->effective_from?->toDateString(),
            'effective_to' => $version->effective_to?->toDateString(),
            // The system clock, named so no client confuses the two.
            'recorded_at' => $version->recorded_at?->toIso8601String(),
            'reviewed_at' => $version->reviewed_at?->toIso8601String(),
            'activated_at' => $version->activated_at?->toIso8601String(),
            'withdrawn_at' => $version->withdrawn_at?->toIso8601String(),
            'withdrawal_reason' => $version->withdrawalReason(),
            'content_digest' => $version->content_digest,
            'approval_id' => $version->approval_id === null ? null : (int) $version->approval_id,
            'supersedes_id' => $version->supersedes_id === null ? null : (int) $version->supersedes_id,
            'superseded_by_id' => $version->superseded_by_id === null ? null : (int) $version->superseded_by_id,
            'is_active' => $version->isActive(),
            // Whether a reader may rely on it: active and superseded both speak, the rest do not.
            'is_readable' => $version->isReadable(),
            'rule_versions_count' => (int) ($version->rule_versions_count ?? 0),
        ];
    }
}
