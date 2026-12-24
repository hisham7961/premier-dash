<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\Fetch\ReadOnRequest;
use App\Domain\Legal\Fetch\Search\SourceFinds;
use App\Domain\Legal\Monitoring\SourceHealth;
use App\Domain\Legal\Monitoring\TextComparisons;
use App\Domain\Legal\Monitoring\UncomparedTexts;
use App\Domain\Legal\Refusal;
use App\Domain\Legal\SourceRegistry;
use App\Domain\Legal\Worded;
use App\Domain\Support\Reading\SourceDigest;
use App\Http\Controllers\Api\V1\Legal\Concerns\SaysWhyRefused;
use App\Http\Controllers\Controller;
use App\Models\Jurisdiction;
use App\Models\LegalObservedSource;
use App\Models\LegalSource;
use App\Models\LegalSourceChange;
use App\Models\LegalSourceCheck;
use App\Models\LegalSourceFind;
use App\Models\LegalSourceVersion;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * V4 §8's source registry: where the law comes from, and which words were in force when.
 *
 * Thin, like {@see LegalEntityController}. Every decision is in {@see SourceRegistry}.
 *
 * ## No scope, and therefore no 404-for-403 dance
 *
 * Sources and their versions are public legal knowledge — §29 permits sharing it "without company
 * facts" — so unlike the entity routes there is nothing here to be outside of. A reader with
 * `legal.view` sees every source, which is correct for a published law and is also the reason
 * nothing private may enter these tables.
 *
 * ## The text is not the only thing a reader is shown
 *
 * Every version comes back with its two digests, its two clocks and its provenance, because §8 asks
 * for a citation that can be followed back rather than a quotation that has to be trusted. A
 * translation and an interpretation are returned under their own keys and never merged into the
 * text: a translation is a rendering and an interpretation is an opinion, and a client that
 * presented either as the law would be making the mistake §1 forbids on the platform's behalf.
 */
class LegalSourceController extends Controller
{
    use SaysWhyRefused;

    public function __construct(
        private readonly SourceRegistry $registry,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * The registry.
     *
     * No pagination, for the reason the entity list has none: a country has a handful of sources,
     * and the Country Builder needs the set to show coverage. When a country has hundreds, paging
     * belongs here with the total.
     */
    public function index(Request $request): JsonResponse
    {
        $query = LegalSource::query()
            ->with(['jurisdiction:id,code,level,name,name_ar,country_code', 'authority:id,jurisdiction_id,name,name_ar', 'reader:id,name'])
            ->withCount('versions');

        if ($request->string('country')->isNotEmpty()) {
            $query->where('country_code', mb_strtoupper($request->string('country')->value()));
        }

        if ($request->integer('jurisdiction_id') > 0) {
            $query->whereIn('jurisdiction_id', Jurisdiction::idsWithin($request->integer('jurisdiction_id')));
        }

        if ($request->string('kind')->isNotEmpty()) {
            $query->where('kind', $request->string('kind')->value());
        }

        if ($request->string('review_state')->isNotEmpty()) {
            $query->where('review_state', $request->string('review_state')->value());
        } else {
            // What was found by itself has a list of its own until somebody takes it up.
            $query->where('review_state', '<>', LegalSource::OBSERVED);
        }

        if ($request->boolean('monitored_only')) {
            $query->where('monitoring_state', '!=', 'not_monitored');
        }

        $sources = $query
            ->withCount(['changes as undecided_changes_count' => fn ($q) => $q->where('state', LegalSourceChange::OPEN)])
            ->orderBy('country_code')->orderBy('name')->get();

        // Worked out from the row and not stored, so a source turns overdue by itself.
        if ($request->boolean('overdue')) {
            $sources = $sources->filter(SourceHealth::isStale(...))->values();
        }

        return response()->json([
            'data' => $sources->map(fn (LegalSource $s): array => $this->present($s))->all(),
            'meta' => [
                'kinds' => LegalSource::KINDS,
                'trust_tiers' => LegalSource::TRUST_TIERS,
                'review_states' => LegalSource::REVIEW_STATES,
                'monitoring_states' => LegalSource::MONITORING_STATES,
                'health' => Worded::all('source_health', SourceHealth::ALL),
                'worded' => self::choices(),
                // Said plainly, because a registry that lists a country can be mistaken for a
                // country that is covered. §6 and §8 both insist on the difference.
                'coverage_note' => __('legal.source_registry_is_not_coverage'),
            ],
        ]);
    }

    /** One source with its whole version history, newest effective date first. */
    public function show(int $source): JsonResponse
    {
        $row = LegalSource::query()
            ->withCount(['versions', 'changes as undecided_changes_count' => fn ($q) => $q->where('state', LegalSourceChange::OPEN)])
            ->with([
                'reader:id,name',
                'readingAsker:id,name',
                'jurisdiction:id,code,level,name,name_ar,country_code',
                'authority:id,jurisdiction_id,name,name_ar',
                'versions' => fn ($q) => $q->orderByRaw('effective_from DESC NULLS LAST')->orderByDesc('id'),
                'versions.lastComparison.comparer:id,name',
                'versions.text:id,picture_pages',
            ])
            ->whereKey($source)
            ->first();

        if ($row === null) {
            return response()->json(['message' => __('legal.source_not_found')], 404);
        }

        $waiting = $this->registry->requestsOpenOn($row->versions);
        $verified = $row->versions()->verified()->pluck('id')->flip();

        return response()->json([
            'data' => $this->present($row) + [
                // It was found by a walk or a search and not entered, whatever became of it since.
                'found_by_itself' => LegalObservedSource::query()->where('legal_source_id', $row->id)->exists(),
                // Whether somebody may ask for it to be read now, and what came of it if somebody did.
                'reading' => ReadOnRequest::standing($row),
                'versions' => $row->versions
                    ->map(fn (LegalSourceVersion $v): array => $this->presentVersion($v, $verified->has($v->id)) + [
                        // Asked for and not yet decided, or decided and not yet used.
                        'request' => ($open = $waiting->get($v->id)) === null ? null : [
                            'id' => (int) $open->id,
                            'status' => $open->status,
                            'asked_by' => $open->requester?->name,
                            'asked_at' => $open->requested_at?->toIso8601String(),
                        ],
                    ])
                    ->all(),
            ],
            'meta' => [
                'worded' => self::choices(),
                'verification_states' => Worded::all('verification', LegalSourceVersion::VERIFICATION_STATES),
                'version_kinds' => Worded::all('version_kind', LegalSourceVersion::CHANGE_KINDS),
            ],
        ]);
    }

    /** Name the person who reads what changes in this source. The work a scheduled look opens goes to them. */
    public function nameReader(Request $request, int $source): JsonResponse
    {
        $row = LegalSource::query()->find($source);

        if ($row === null) {
            return response()->json(['message' => __('legal.source_not_found')], 404);
        }

        $data = $request->validate(['user_id' => ['present', 'nullable', 'integer', 'exists:users,id']]);
        $reader = $data['user_id'] === null ? null : User::query()->findOrFail((int) $data['user_id']);

        [$named, $problems] = $this->registry->nameReader($row, $reader, $request->user());

        if ($named === null) {
            return $this->refused($problems);
        }

        $this->audit->log('legal.source.reader_named', $named, ['reader_id'], ['reader_id' => $reader?->id], $request->user());

        return response()->json(['data' => $this->present($named)]);
    }

    public function store(Request $request, SourceFinds $finds): JsonResponse
    {
        $data = $request->validate([
            'country_code' => ['required', 'string', 'size:2'],
            'jurisdiction_id' => ['nullable', 'integer'],
            'authority_id' => ['nullable', 'integer'],
            'kind' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:255'],
            'name_ar' => ['nullable', 'string', 'max:255'],
            'url' => ['nullable', 'string', 'max:2048'],
            'document_identifier' => ['nullable', 'string', 'max:255'],
            'original_language' => ['required', 'string', 'size:2'],
            'trust_tier' => ['required', 'string', 'max:24'],
            'text_is_permitted' => ['nullable', 'boolean'],
            'terms_note' => ['nullable', 'string', 'max:4000'],
            'staleness_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            // What a search brought up, where the source is made of it. It is as unreviewed as any other.
            'found' => ['nullable', 'integer'],
        ]);

        [$source, $problems] = $finds->takeUp(
            $request->integer('found') ?: null,
            LegalSourceFind::SOURCE,
            $request->integer('jurisdiction_id') ?: null,
            $request->user(),
            fn (): array => $this->registry->register($data, $request->user()),
        );

        if ($source === null) {
            return $this->saysNo('legal.source_rejected', $problems, array_intersect(['unknown:jurisdiction', 'unknown:authority', SourceFinds::UNKNOWN], $problems) !== []
                ? 404
                : 422);
        }

        $this->audit->log('legal.source.registered', $source, [], [
            'kind' => $source->kind,
            'country_code' => $source->country_code,
            'trust_tier' => $source->trust_tier,
            // The host, not the URL: a path can carry a query string, and §8 asks for redacted logs.
            'fetch_host' => $source->fetch_host,
            ...($source->legal_source_find_id === null ? [] : ['found_by_search' => (int) $source->legal_source_find_id]),
        ], $request->user());

        return response()->json(['data' => $this->present($source->fresh())], 201);
    }

    public function update(Request $request, int $source): JsonResponse
    {
        $row = LegalSource::query()->whereKey($source)->first();

        if ($row === null) {
            return response()->json(['message' => __('legal.source_not_found')], 404);
        }

        $data = $request->validate([
            'country_code' => ['sometimes', 'string', 'size:2'],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
            'authority_id' => ['sometimes', 'nullable', 'integer'],
            'kind' => ['sometimes', 'string', 'max:32'],
            'name' => ['sometimes', 'string', 'max:255'],
            'name_ar' => ['sometimes', 'nullable', 'string', 'max:255'],
            'url' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'document_identifier' => ['sometimes', 'nullable', 'string', 'max:255'],
            'original_language' => ['sometimes', 'string', 'size:2'],
            'trust_tier' => ['sometimes', 'string', 'max:24'],
            'text_is_permitted' => ['sometimes', 'boolean'],
            'terms_note' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'staleness_days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:3650'],
        ]);

        $wasAllowed = (bool) $row->fetch_allowed;

        [$updated, $problems] = $this->registry->update($row, $data);

        if ($updated === null) {
            return $this->saysNo('legal.source_rejected', $problems, in_array('unknown:jurisdiction', $problems, true) || in_array('unknown:authority', $problems, true)
                ? 404
                : 422);
        }

        $this->audit->log('legal.source.updated', $updated, array_keys($data), [
            'fetch_permission_withdrawn' => $wasAllowed && ! $updated->fetch_allowed,
        ], $request->user());

        return response()->json([
            'data' => $this->present($updated),
            'meta' => [
                // Said out loud rather than left to be noticed: a moved URL is a new place to read,
                // and §8's allowlist is a permission for a host.
                'note' => match (true) {
                    ! $wasAllowed || $updated->fetch_allowed => null,
                    $updated->access() === LegalSource::WITH_CREDENTIALS => __('monitoring.refusal.needs_credentials'),
                    default => __('legal.source_fetch_withdrawn_with_host'),
                },
            ],
        ]);
    }

    /** Accept, reject or retire a source. This is what makes it citable at all. */
    public function review(Request $request, int $source): JsonResponse
    {
        $row = LegalSource::query()->whereKey($source)->first();

        if ($row === null) {
            return response()->json(['message' => __('legal.source_not_found')], 404);
        }

        $data = $request->validate([
            'review_state' => ['required', 'string', 'max:24'],
            'note' => ['nullable', 'string', 'max:4000'],
        ]);

        [$reviewed, $problems] = $this->registry->review(
            $row,
            $request->user(),
            $data['review_state'],
            $data['note'] ?? null,
        );

        if ($reviewed === null) {
            return $this->saysNo('legal.source_rejected', $problems, str_starts_with($problems[0] ?? '', 'already:') ? 409 : 422);
        }

        $this->audit->log('legal.source.reviewed', $reviewed, ['review_state'], [
            'review_state' => $reviewed->review_state,
        ], $request->user());

        return response()->json(['data' => $this->present($reviewed)]);
    }

    /**
     * Permit, or withdraw permission for, reading this source over the network.
     *
     * Its own route, its own permission — `legal.manage_settings`, "which sources the centre may
     * read" — and its own re-authentication, because §8 asks for the fetch to be separately
     * authorised and this is where that authorisation is given.
     */
    public function fetchPermission(Request $request, int $source): JsonResponse
    {
        $row = LegalSource::query()->whereKey($source)->first();

        if ($row === null) {
            return response()->json(['message' => __('legal.source_not_found')], 404);
        }

        $data = $request->validate(['fetch_allowed' => ['required', 'boolean']]);

        [$updated, $problems] = $this->registry->allowFetch($row, $request->user(), (bool) $data['fetch_allowed']);

        if ($updated === null) {
            return $this->saysNo('legal.source_rejected', $problems, 422);
        }

        $this->audit->log('legal.source.fetch_permission', $updated, ['fetch_allowed'], [
            'fetch_allowed' => $updated->fetch_allowed,
            'fetch_host' => $updated->fetch_host,
        ], $request->user());

        return response()->json([
            'data' => $this->present($updated),
            'meta' => ['note' => __('legal.source_fetch_is_read_only')],
        ]);
    }

    /** Record a version of a source's text. It enters `draft`; nothing is in force yet. */
    public function storeVersion(Request $request, int $source): JsonResponse
    {
        $row = LegalSource::query()->whereKey($source)->first();

        if ($row === null) {
            return response()->json(['message' => __('legal.source_not_found')], 404);
        }

        $data = $request->validate([
            'version_label' => ['required', 'string', 'max:255'],
            'document_identifier' => ['nullable', 'string', 'max:255'],
            'article_section' => ['nullable', 'string', 'max:255'],
            'original_text' => ['nullable', 'string', 'max:2000000'],
            'evidence_reference' => ['nullable', 'string', 'max:1024'],
            'original_language' => ['nullable', 'string', 'size:2'],
            'translation' => ['nullable', 'string', 'max:2000000'],
            'translation_language' => ['nullable', 'string', 'size:2'],
            'interpretation' => ['nullable', 'string', 'max:200000'],
            'published_on' => ['nullable', 'date'],
            'effective_from' => ['nullable', 'date'],
            'effective_to' => ['nullable', 'date'],
            'retrieved_at' => ['nullable', 'date'],
            'applicability_note' => ['nullable', 'string', 'max:20000'],
            'exceptions_note' => ['nullable', 'string', 'max:20000'],
            'verification_state' => ['nullable', 'string', 'max:24'],
            // With what, where and when, for a text somebody has already held beside the original.
            'compared_with' => ['nullable', 'string', 'max:500'],
            'compared_with_url' => ['nullable', 'string', 'max:2048'],
            'compared_on' => ['nullable', 'string', 'max:10'],
            'confidence' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'supersedes_id' => ['nullable', 'integer'],
            'change_kind' => ['nullable', 'string', 'max:24'],
            'source_note' => ['nullable', 'string', 'max:4000'],
        ]);

        [$version, $problems] = $this->registry->recordVersion($row, $data, $request->user());

        if ($version === null) {
            return $this->saysNo('legal.source_version_rejected', $problems, in_array('unknown:supersedes', $problems, true) ? 404 : 422);
        }

        // Deliberately without the text. §29 forbids keeping private raw content in the audit trail,
        // and while a published law is not private, a 200 KB statute in every log row is a cost with
        // no reader. The digest is the thing that identifies it anyway.
        $this->audit->log('legal.source_version.recorded', $version, [], [
            'legal_source_id' => (int) $version->legal_source_id,
            'version_label' => $version->version_label,
            'content_digest' => $version->content_digest,
            'change_kind' => $version->change_kind,
        ], $request->user());

        return response()->json(['data' => $this->presentVersion($version->fresh())], 201);
    }

    /**
     * Ask for permission to put a version in force.
     *
     * Returns the approval to be decided, never an acceptance. §8: "obtain approval, activate only
     * when valid". The approval is bound to both digests, so if the text moves between this request
     * and the acceptance the approval stops matching — which is §4's "changes invalidate approval",
     * working rather than merely declared.
     */
    public function requestAcceptance(Request $request, int $source, int $version): JsonResponse
    {
        $row = $this->versionOf($source, $version);

        if ($row === null) {
            return response()->json(['message' => __('legal.source_version_not_found')], 404);
        }

        [$approval, $problems] = $this->registry->requestAcceptance($row, $request->user());

        if ($approval === null) {
            return $this->saysNo('legal.source_version_rejected', $problems, 422);
        }

        $this->audit->log('legal.source_version.acceptance_requested', $row, [], [
            'approval_id' => (int) $approval->id,
            'content_digest' => $row->content_digest,
        ], $request->user());

        return response()->json([
            'data' => [
                'approval_id' => (int) $approval->id,
                'operation' => $approval->operation,
                'payload_digest' => $approval->payload_digest,
                'expires_at' => $approval->expires_at?->toIso8601String(),
                'status' => $approval->status,
            ],
            'meta' => ['note' => __('legal.source_version_awaits_approval')],
        ], 201);
    }

    /** Put a version in force, on an approval granted for exactly this text. */
    public function accept(Request $request, int $source, int $version): JsonResponse
    {
        $row = $this->versionOf($source, $version);

        if ($row === null) {
            return response()->json(['message' => __('legal.source_version_not_found')], 404);
        }

        $data = $request->validate([
            // Without one, whoever may decide both asks and answers, unless a second person is needed.
            'approval_id' => ['sometimes', 'nullable', 'integer'],
            'qualification' => ['sometimes', 'nullable', 'string', 'max:255'],
            'note' => ['sometimes', 'nullable', 'string', 'max:4000'],
        ]);

        [$accepted, $problems] = isset($data['approval_id'])
            ? $this->registry->accept($row, $request->user(), (int) $data['approval_id'])
            : $this->registry->decideAndAccept($row, $request->user(), $data['qualification'] ?? null, $data['note'] ?? null);

        if ($accepted === null) {
            return $this->saysNo('legal.source_version_rejected', $problems, in_array('unknown:approval', $problems, true) ? 404 : 422);
        }

        $this->audit->log('legal.source_version.accepted', $accepted, ['status'], [
            'approval_id' => (int) $accepted->approval_id,
            'content_digest' => $accepted->content_digest,
            'effective_from' => $accepted->effective_from?->toDateString(),
            'supersedes_id' => $accepted->supersedes_id === null ? null : (int) $accepted->supersedes_id,
        ], $request->user());

        foreach (LegalSourceVersion::query()->where('superseded_by_id', $accepted->id)->get() as $replaced) {
            $this->audit->log('legal.source_version.superseded', $replaced, ['status'], [
                'superseded_by_id' => (int) $accepted->id,
                'approval_id' => (int) $accepted->approval_id,
                'content_digest' => $replaced->content_digest,
            ], $request->user());
        }

        return response()->json([
            'data' => $this->presentVersion($accepted),
            'meta' => ['note' => __('legal.source_version_is_now_frozen')],
        ]);
    }

    /** Refuse a version. Its text stays: what was rejected and why is part of the history. */
    public function rejectVersion(Request $request, int $source, int $version): JsonResponse
    {
        $row = $this->versionOf($source, $version);

        if ($row === null) {
            return response()->json(['message' => __('legal.source_version_not_found')], 404);
        }

        $data = $request->validate(['note' => ['nullable', 'string', 'max:4000']]);

        [$rejected, $problems] = $this->registry->reject($row, $request->user(), $data['note'] ?? null);

        if ($rejected === null) {
            return $this->saysNo('legal.source_version_rejected', $problems, 409);
        }

        $this->audit->log('legal.source_version.rejected', $rejected, ['status'], [], $request->user());

        return response()->json(['data' => $this->presentVersion($rejected)]);
    }

    /** Withdraw an accepted version. A status change, never a delete. */
    public function withdrawVersion(Request $request, int $source, int $version): JsonResponse
    {
        $row = $this->versionOf($source, $version);

        if ($row === null) {
            return response()->json(['message' => __('legal.source_version_not_found')], 404);
        }

        $data = $request->validate(['reason' => ['required', 'string', 'max:4000']]);

        [$withdrawn, $problems] = $this->registry->withdraw($row, $request->user(), $data['reason']);

        if ($withdrawn === null) {
            return $this->saysNo('legal.source_version_rejected', $problems, 409);
        }

        // The reason lives here rather than on the row: an accepted row's content is frozen by the
        // database, and editing it to record why it was withdrawn is the retroactive rewriting §30
        // forbids, however well meant.
        $this->audit->log('legal.source_version.withdrawn', $withdrawn, ['status'], [
            'reason' => $data['reason'],
            'content_digest' => $withdrawn->content_digest,
        ], $request->user());

        return response()->json([
            'data' => $this->presentVersion($withdrawn),
            'meta' => ['note' => __('legal.source_version_withdrawal_is_recorded_not_erased')],
        ]);
    }

    /**
     * Every look this platform has taken at one source. §8's monitoring, as history.
     *
     * The five columns on the source answer "how is it now"; this answers "what happened". A
     * reviewer told that a text has changed needs the row that says so, the version it was compared
     * against and the digests of both, or the claim is an oracle.
     *
     * Costs `legal.view`, like the rest of the registry: what a public gazette served, and when, is
     * public knowledge about a country.
     */
    public function checks(Request $request, int $source): JsonResponse
    {
        $row = LegalSource::find($source);

        if ($row === null) {
            return response()->json(['message' => __('legal.source_not_found')], 404);
        }

        $checks = LegalSourceCheck::query()
            ->where('legal_source_id', $row->id)
            ->orderByDesc('checked_at')
            ->limit(min(200, max(1, (int) $request->integer('limit', 50))))
            ->get();

        return response()->json([
            'data' => $checks->map(fn (LegalSourceCheck $check): array => $this->presentCheck($check))->all(),
            'meta' => [
                'monitoring_state' => $row->monitoring_state,
                'last_checked_at' => $row->last_checked_at?->toIso8601String(),
                'last_succeeded_at' => $row->last_succeeded_at?->toIso8601String(),
                'consecutive_failures' => (int) $row->consecutive_failures,
                'is_stale' => $row->isStale(),
                'note' => __('legal.source_check_is_an_observation'),
            ],
        ]);
    }

    /**
     * Differences nobody has looked at yet, across every source. §8's review queue.
     *
     * Deliberately not a notification. §9's obligation lifecycle is where a legal change becomes
     * something a person is *asked* to act on; until then a difference waits to be read, and this is
     * where it waits. The partial index on `legal_source_checks` serves exactly this query.
     */
    public function pendingChanges(Request $request): JsonResponse
    {
        $checks = LegalSourceCheck::query()
            ->awaitingReview()
            ->with(['source:id,country_code,name,name_ar,url,trust_tier,monitoring_state'])
            ->orderByDesc('checked_at')
            ->limit(min(200, max(1, (int) $request->integer('limit', 50))))
            ->get();

        return response()->json([
            'data' => $checks->map(fn (LegalSourceCheck $check): array => $this->presentCheck($check) + [
                'source' => $check->source === null ? null : [
                    'id' => $check->source->id,
                    'country_code' => $check->source->country_code,
                    'name' => $check->source->name,
                    'name_ar' => $check->source->name_ar,
                    'trust_tier' => $check->source->trust_tier,
                    'monitoring_state' => $check->source->monitoring_state,
                ],
            ])->all(),
            'meta' => ['note' => __('legal.source_change_is_a_candidate_not_a_finding')],
        ]);
    }

    /**
     * A person has read a detected difference.
     *
     * This is an acknowledgement and nothing more, which is why it costs the curator's permission
     * rather than `legal.approve_rules`: it does not put any text in force. Whether the difference
     * is an amendment is answered by recording a version and taking it through the approval gate,
     * which is a different route, a different permission and a re-authentication.
     */
    public function markChangeReviewed(Request $request, int $source, int $check): JsonResponse
    {
        $row = LegalSourceCheck::query()
            ->where('legal_source_id', $source)
            ->whereKey($check)
            ->first();

        if ($row === null) {
            return response()->json(['message' => __('legal.source_check_not_found')], 404);
        }

        [$reviewed, $problems] = $this->registry->markChangeReviewed($row);

        if ($reviewed === null) {
            return $this->saysNo('legal.source_check_rejected', $problems, 409);
        }

        $this->audit->log('legal.source_check.reviewed', $reviewed, ['reviewed_at'], [
            'normalised_digest' => $reviewed->normalised_digest,
            'compared_to_version_id' => $reviewed->compared_to_version_id,
        ], $request->user());

        return response()->json([
            'data' => $this->presentCheck($reviewed),
            'meta' => ['note' => __('legal.source_change_acknowledgement_is_not_acceptance')],
        ]);
    }

    /**
     * What normalisation does to a text, shown rather than asserted.
     *
     * §8 asks that meaningful change be detected by normalised hashes. A reviewer being told "this
     * is an amendment" has to be able to see what was compared, or the hash is an oracle. Takes a
     * text and returns its two digests and the normalised form — it reads nothing and writes
     * nothing, which is why it costs only `legal.view`.
     */
    public function normalise(Request $request): JsonResponse
    {
        $data = $request->validate(['text' => ['required', 'string', 'max:2000000']]);

        return response()->json([
            'data' => [
                'content_digest' => SourceDigest::content($data['text']),
                'normalised_digest' => SourceDigest::normalised($data['text']),
                'normalised_text' => SourceDigest::normalise($data['text']),
            ],
            'meta' => ['note' => __('legal.source_normalisation_is_syntactic')],
        ]);
    }

    /**
     * One recorded check.
     *
     * `changed` is passed through as the three-valued thing it is — true, false or null — and is
     * never defaulted. A client that rendered null as "unchanged" would be making the conversion §1
     * forbids, so `change_was_answered` is returned beside it to make the third state impossible to
     * miss.
     *
     * @return array<string, mixed>
     */
    private function presentCheck(LegalSourceCheck $check): array
    {
        return [
            'id' => $check->id,
            'checked_at' => $check->checked_at?->toIso8601String(),
            'outcome' => $check->outcome,
            'succeeded' => $check->succeeded(),
            'detail' => $check->detail,
            'http_status' => $check->http_status,
            'bytes' => $check->bytes,
            'redirect_hops' => $check->redirect_hops,
            'final_url' => $check->final_url,
            'content_digest' => $check->content_digest,
            'normalised_digest' => $check->normalised_digest,
            'compared_to_version_id' => $check->compared_to_version_id,
            'changed' => $check->changed,
            'change_was_answered' => $check->answeredTheQuestion(),
            'needs_review' => $check->needsReview(),
            // What came of it in one sentence, whether it could be read or not.
            'said' => match (true) {
                ! $check->succeeded() => Worded::of('why_asked', $check->outcome),
                $check->changed === null => Worded::of('look', 'not_compared'),
                default => Worded::of('look', $check->changed ? 'changed' : 'same'),
            },
            'reviewed_at' => $check->reviewed_at?->toIso8601String(),
        ];
    }

    /** A version of this source, or null. Scoped to the source so a mismatched pair reads as 404. */
    private function versionOf(int $source, int $version): ?LegalSourceVersion
    {
        return LegalSourceVersion::query()
            ->where('legal_source_id', $source)
            ->whereKey($version)
            ->first();
    }

    /** @return array<string, mixed> */
    private function present(LegalSource $source): array
    {
        return [
            'id' => (int) $source->id,
            'country_code' => $source->country_code,
            'kind' => $source->kind,
            'name' => $source->name,
            'name_ar' => $source->name_ar,
            'url' => $source->url,
            'fetch_host' => $source->fetch_host,
            'fetch_allowed' => (bool) $source->fetch_allowed,
            // How its text gets here, and what is missing where it cannot.
            'access' => Worded::of('source_access', $source->access()),
            'document_identifier' => $source->document_identifier,
            'original_language' => $source->original_language,
            'trust_tier' => $source->trust_tier,
            // Where it is not the authority itself, a comparison names the official text it was made with.
            'is_authoritative' => $source->isAuthoritative(),
            'text_is_permitted' => (bool) $source->text_is_permitted,
            'terms_note' => $source->terms_note,
            'monitoring_state' => $source->monitoring_state,
            'staleness_days' => $source->staleness_days,
            'last_checked_at' => $source->last_checked_at?->toIso8601String(),
            'last_succeeded_at' => $source->last_succeeded_at?->toIso8601String(),
            'consecutive_failures' => (int) $source->consecutive_failures,
            'last_failure_reason' => $source->last_failure_reason,
            'is_stale' => $source->isStale(),
            'worded' => [
                'kind' => Worded::of('source_kind', $source->kind),
                'trust_tier' => Worded::of('trust_tier', $source->trust_tier),
                'review_state' => Worded::of('review_state', $source->review_state),
                'health' => Worded::of('source_health_name', SourceHealth::of($source)),
            ],
            // One word for all of the above: whether it can still be relied on to say what is on record.
            'health' => Worded::of('source_health', SourceHealth::of($source)),
            'undecided_changes' => (int) ($source->undecided_changes_count ?? 0),
            'reader' => $source->relationLoaded('reader') ? $source->reader?->only(['id', 'name']) : null,
            'review_state' => $source->review_state,
            'review_note' => $source->review_note,
            'reviewed_at' => $source->reviewed_at?->toIso8601String(),
            'is_citable' => $source->isCitable(),
            'versions_count' => (int) ($source->versions_count ?? 0),
            'jurisdiction' => $source->relationLoaded('jurisdiction') && $source->jurisdiction !== null
                ? [
                    'id' => (int) $source->jurisdiction->id,
                    'code' => $source->jurisdiction->code,
                    'level' => $source->jurisdiction->level,
                    'name' => $source->jurisdiction->name,
                    'name_ar' => $source->jurisdiction->name_ar,
                ]
                : null,
            'authority' => $source->relationLoaded('authority') && $source->authority !== null
                ? [
                    'id' => (int) $source->authority->id,
                    'name' => $source->authority->name,
                    'name_ar' => $source->authority->name_ar,
                ]
                : null,
        ];
    }

    /** @return array<string, mixed> */
    private function presentVersion(LegalSourceVersion $version, ?bool $isVerified = null): array
    {
        $version->loadMissing(['lastComparison.comparer:id,name', 'text:id,picture_pages']);
        $isVerified ??= LegalSourceVersion::query()->whereKey($version->id)->verified()->exists();

        return [
            'id' => (int) $version->id,
            'legal_source_id' => (int) $version->legal_source_id,
            'version_label' => $version->version_label,
            'document_identifier' => $version->document_identifier,
            'article_section' => $version->article_section,
            'original_text' => $version->original_text,
            'evidence_reference' => $version->evidence_reference,
            'content_digest' => $version->content_digest,
            'normalised_digest' => $version->normalised_digest,
            'original_language' => $version->original_language,
            // Under their own keys, never folded into the text. A translation is a rendering and an
            // interpretation is an opinion; §8 requires both be kept separate from the law.
            'translation' => $version->translation,
            'translation_language' => $version->translation_language,
            'interpretation' => $version->interpretation,
            // The legal clock.
            'published_on' => $version->published_on?->toDateString(),
            'effective_from' => $version->effective_from?->toDateString(),
            'effective_to' => $version->effective_to?->toDateString(),
            // The system clock, named so no client confuses the two.
            'retrieved_at' => $version->retrieved_at?->toIso8601String(),
            'recorded_at' => $version->recorded_at?->toIso8601String(),
            'applicability_note' => $version->applicability_note,
            'exceptions_note' => $version->exceptions_note,
            'verification_state' => $version->verification_state,
            // Whether a rule may enter into force on it, and who held it beside the original.
            'is_verified' => $isVerified,
            'comparison' => TextComparisons::told($version->lastComparison),
            'confidence' => $version->confidence === null ? null : (string) $version->confidence,
            'reviewed_at' => $version->reviewed_at?->toIso8601String(),
            'supersedes_id' => $version->supersedes_id === null ? null : (int) $version->supersedes_id,
            'superseded_by_id' => $version->superseded_by_id === null ? null : (int) $version->superseded_by_id,
            'change_kind' => $version->change_kind,
            'status' => $version->status,
            // Whether the words were read, uploaded or typed, and which kept copy they are.
            'text_came_from' => $version->text_came_from,
            'legal_source_text_id' => $version->legal_source_text_id === null ? null : (int) $version->legal_source_text_id,
            // Pages of that copy that are pictures. What stands on them is not in `original_text`.
            'picture_pages' => $version->text?->picture_pages,
            'approval_id' => $version->approval_id === null ? null : (int) $version->approval_id,
            'is_frozen' => $version->isFrozen(),
            'is_citable' => $version->isCitable(),
            'source_note' => $version->source_note,
            'worded' => [
                'status' => Worded::of('version_state', $version->status),
                'verification_state' => Worded::of('verification', $isVerified ? $version->verification_state : UncomparedTexts::saidOf($version)),
                'text_came_from' => $version->text_came_from === null ? null : Worded::of('text_from', $version->text_came_from),
            ],
        ];
    }

    /**
     * What a source can be, in the words a form offers it in.
     *
     * @return array<string, list<array{code: string, en: string, ar: string}>>
     */
    private static function choices(): array
    {
        return [
            'kinds' => Worded::all('source_kind', LegalSource::KINDS),
            'trust_tiers' => Worded::all('trust_tier', LegalSource::TRUST_TIERS),
            'review_states' => Worded::all('review_state', LegalSource::REVIEW_STATES),
            'health' => Worded::all('source_health_name', SourceHealth::ALL),
        ];
    }

    /** @param  list<string>  $problems */
    private function saysNo(string $message, array $problems, int $status): JsonResponse
    {
        return response()->json([
            'message' => __($message),
            'problems' => $problems,
            'refusals' => Refusal::explain($problems),
        ], $status);
    }
}
