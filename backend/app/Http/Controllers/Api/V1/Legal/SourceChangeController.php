<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Legal\EntityClock;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Monitoring\ChangeImpact;
use App\Domain\Legal\Monitoring\ChangeRecommendations;
use App\Domain\Legal\Monitoring\ChangeView;
use App\Domain\Legal\Monitoring\ImpactFigure;
use App\Domain\Legal\Monitoring\ReEvaluation;
use App\Domain\Legal\Monitoring\RunView;
use App\Domain\Legal\Monitoring\SourceChanges;
use App\Domain\Legal\SourceRegistry;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Worded;
use App\Domain\Legal\Work\WorkAbout;
use App\Http\Controllers\Api\V1\Legal\Concerns\SaysWhyRefused;
use App\Http\Controllers\Controller;
use App\Models\Jurisdiction;
use App\Models\LegalChangeImpact;
use App\Models\LegalChangeRecommendation;
use App\Models\LegalEntity;
use App\Models\LegalMonitoringRun;
use App\Models\LegalSourceChange;
use App\Models\LegalSourceVersion;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Differences found in official texts: what differs, whom it concerns, and what a person decided.
 *
 * No route here changes a rule. The furthest one goes is to draft a new version of a rule, which is
 * then reviewed, approved and put in force on the rule's own page.
 */
final class SourceChangeController extends Controller
{
    use SaysWhyRefused;

    public const LIMIT = 200;

    public function __construct(private readonly SourceChanges $changes, private readonly AuditLogger $audit) {}

    /** The queue, and what was decided before it. One part of compliance can ask for what its own rules quote. */
    public function index(Request $request, ChangeImpact $impact): JsonResponse
    {
        $only = $request->validate([
            'state' => ['sometimes', 'nullable', Rule::in([...LegalSourceChange::STATES, 'all'])],
            'source_id' => ['sometimes', 'nullable', 'integer'],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
            'mine' => ['sometimes', 'boolean'],
            'module' => ['sometimes', 'nullable', Rule::in(array_keys(ComplianceModuleRegistry::every()))],
        ]);
        $state = $only['state'] ?? LegalSourceChange::OPEN;
        $module = ComplianceModuleRegistry::get((string) ($only['module'] ?? ''));
        $sources = $module === null ? null : $impact->sourcesBehind($module);

        /** @var User $user */
        $user = $request->user();

        $found = LegalSourceChange::query()
            ->when($state !== 'all', fn ($q) => $q->where('state', $state))
            ->when($only['source_id'] ?? null, fn ($q, $id) => $q->where('legal_source_id', (int) $id))
            ->when($sources !== null, fn ($q) => $q->whereIn('legal_source_id', $sources))
            ->when($only['jurisdiction_id'] ?? null, fn ($q, $id) => $q->whereHas('source', fn ($s) => $s->whereIn('jurisdiction_id', Jurisdiction::idsWithin((int) $id))))
            ->when($request->boolean('mine'), fn ($q) => $q->whereIn('id', Task::query()
                ->select('subject_id')->where('subject_type', (new LegalSourceChange)->getMorphClass())->where('assigned_to', $user->id)));

        return response()->json([
            'data' => ChangeView::many((clone $found)->with(ChangeView::LOADS)->orderByDesc('detected_at')->orderByDesc('id')->limit(self::LIMIT)->get()),
            'meta' => [
                'total' => $found->count(),
                // Of those: what nobody has read again. The rest was read and waits for a decision.
                'unread' => (clone $found)->open()->where('change_kind', LegalSourceChange::UNCLASSIFIED)->count(),
                'limit' => self::LIMIT,
                'waiting' => LegalSourceChange::query()->open()->count(),
                'kinds' => Worded::all('change_kind', LegalSourceChange::KINDS),
                'recommendations' => Worded::all('recommendation', LegalChangeRecommendation::KINDS),
            ],
        ]);
    }

    /** Announced, and not in force yet. Nothing here applies to today. */
    public function forthcoming(Request $request): JsonResponse
    {
        $place = $request->validate(['jurisdiction_id' => ['sometimes', 'nullable', 'integer']])['jurisdiction_id'] ?? null;

        return response()->json([
            'data' => ChangeView::many(LegalSourceChange::query()
                ->forthcoming(BusinessTime::today()->toDateString())
                ->when($place, fn ($q, $id) => $q->whereHas('source', fn ($s) => $s->whereIn('jurisdiction_id', Jurisdiction::idsWithin((int) $id))))
                ->with(ChangeView::LOADS)
                ->orderBy('takes_effect_on')
                ->orderBy('id')
                ->limit(self::LIMIT)
                ->get()),
        ]);
    }

    public function show(LegalSourceChange $change): JsonResponse
    {
        return response()->json([
            'data' => $this->whole($change),
            'meta' => [
                'kinds' => Worded::all('change_kind', LegalSourceChange::KINDS),
                'recommendations' => Worded::all('recommendation', LegalChangeRecommendation::KINDS),
                'verification_states' => Worded::all('verification', LegalSourceVersion::VERIFICATION_STATES),
            ],
        ]);
    }

    /** Somebody has read it and says what kind of change it is. */
    public function update(Request $request, LegalSourceChange $change): JsonResponse
    {
        $data = $request->validate([
            'change_kind' => ['required', Rule::in(LegalSourceChange::KINDS)],
            'takes_effect_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'note' => ['sometimes', 'nullable', 'string', 'max:4000'],
        ]);

        [$read, $problems] = $this->changes->read(
            $change,
            $request->user(),
            $data['change_kind'],
            $data['takes_effect_on'] ?? null,
            $data['note'] ?? null,
        );

        return $read === null ? $this->refused($problems) : response()->json(['data' => $this->whole($read)]);
    }

    /**
     * Which of the reader's entities it concerns and why, and what it would cost one of them.
     *
     * The money is asked for one entity at a time, because it walks that entity's sales.
     */
    public function impact(Request $request, LegalSourceChange $change, ImpactFigure $figure, EntityClock $clock): JsonResponse
    {
        $asked = $request->validate([
            'entity' => ['sometimes', 'nullable', 'integer'],
            'from' => ['sometimes', 'nullable', 'required_with:to', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'required_with:from', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        // The money is worked out from every sale in the period, so a mistyped year is refused.
        if (isset($asked['from'], $asked['to'])
            && CarbonImmutable::parse($asked['from'])->diffInDays(CarbonImmutable::parse($asked['to'])) > 1096) {
            throw ValidationException::withMessages(['to' => __('legal.tax_position_period_is_too_long')]);
        }

        $rows = LegalChangeImpact::query()
            ->where('legal_source_change_id', $change->id)
            ->when($asked['entity'] ?? null, fn ($q, $id) => $q->where('legal_entity_id', (int) $id))
            ->with(['legalEntity'])
            ->orderBy('legal_entity_id')
            ->get();

        $priced = null;

        if (isset($asked['entity'])) {
            // Through the model's own scope: an entity out of this reader's reach is not there.
            $entity = LegalEntity::query()->findOrFail((int) $asked['entity']);
            $today = $clock->today($entity);
            $priced = $figure->for(
                $change,
                $entity,
                $asked['from'] ?? $today->startOfMonth()->subMonths(12)->toDateString(),
                $asked['to'] ?? $today->startOfMonth()->subDay()->toDateString(),
                TaxDisclosure::visibleTo($request->user()),
            );
        }

        return response()->json([
            'data' => [
                'entities' => $rows->map(static fn (LegalChangeImpact $row): array => [
                    'entity' => $row->legalEntity?->only(['id', 'name', 'name_ar']),
                    'reasons' => array_map(
                        static fn (array $why): array => Worded::of('impact', (string) $why['code']) + ['found' => array_diff_key($why, ['code' => true])],
                        $row->reasons,
                    ),
                    'activities' => array_map(self::activity(...), $row->activities),
                    'rule_version_ids' => $row->rule_version_ids,
                    'assessed_at' => $row->assessed_at->toIso8601String(),
                ])->all(),
                'activities' => $rows->flatMap(static fn (LegalChangeImpact $row): array => $row->activities)->unique()->sort()->values()->map(self::activity(...))->all(),
                'figure' => $priced,
            ],
        ]);
    }

    /**
     * What a company does, by name. A rule may also name one by an authority's own number, and that is
     * then all there is to call it by.
     *
     * @return array{code: string, name: string, name_ar: string}
     */
    private static function activity(string $code): array
    {
        $known = ActivityRegistry::get($code);

        return ['code' => $code, 'name' => $known?->label ?? $code, 'name_ar' => $known?->labelAr ?? $code];
    }

    /** Write the new text down as a version of its source. It is a draft until it is accepted. */
    public function recordVersion(Request $request, LegalSourceChange $change, SourceRegistry $registry): JsonResponse
    {
        $data = $request->validate([
            'version_label' => ['required', 'string', 'max:64'],
            'original_text' => ['sometimes', 'nullable', 'string', 'max:2000000'],
            'evidence_reference' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'article_section' => ['sometimes', 'nullable', 'string', 'max:255'],
            'published_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'effective_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'effective_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'verification_state' => ['sometimes', Rule::in(LegalSourceVersion::VERIFICATION_STATES)],
            'compared_with' => ['sometimes', 'nullable', 'string', 'max:500'],
            'compared_with_url' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'compared_on' => ['sometimes', 'nullable', 'string', 'max:10'],
            'confidence' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:1'],
            'interpretation' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'translation' => ['sometimes', 'nullable', 'string', 'max:2000000'],
            'translation_language' => ['sometimes', 'nullable', 'string', 'size:2'],
            'applicability_note' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'exceptions_note' => ['sometimes', 'nullable', 'string', 'max:20000'],
        ]);

        [$version, $problems] = $registry->recordVersionFrom($change, $data, $request->user());

        if ($version === null) {
            return $this->refused($problems);
        }

        // The text itself stays with the source. Its digest says which text it was.
        $this->audit->log('legal.source_version.recorded', $version, [], [
            'legal_source_id' => (int) $version->legal_source_id,
            'legal_source_change_id' => (int) $change->id,
            'version_label' => $version->version_label,
            'content_digest' => $version->content_digest,
            'change_kind' => $version->change_kind,
        ], $request->user());

        return response()->json(['data' => $this->whole($change->fresh() ?? $change)], 201);
    }

    public function recommend(Request $request, LegalSourceChange $change, ChangeRecommendations $recommendations): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(LegalChangeRecommendation::KINDS)],
            'what' => ['required', 'string', 'max:4000'],
            'legal_rule_version_id' => ['sometimes', 'nullable', 'integer'],
            'article' => ['sometimes', 'nullable', 'string', 'max:255'],
            'proposed' => ['sometimes', 'nullable', 'array:country_pack_version_id,version_label,outcome,expression,inputs,effective_from,effective_to'],
            'proposed.country_pack_version_id' => ['sometimes', 'nullable', 'integer'],
            'proposed.version_label' => ['sometimes', 'nullable', 'string', 'max:64'],
            'proposed.outcome' => ['sometimes', 'nullable', 'array'],
            'proposed.expression' => ['sometimes', 'nullable', 'array'],
            'proposed.inputs' => ['sometimes', 'nullable', 'array'],
            'proposed.effective_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'proposed.effective_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        [$row, $problems] = $recommendations->propose($change, $request->user(), $data);

        if ($row === null) {
            return $this->refused($problems);
        }

        return response()->json(['data' => $this->whole($change->fresh() ?? $change)], 201);
    }

    /** Taking one up at most drafts a rule version. Nothing is in force because of it. */
    public function acceptRecommendation(Request $request, LegalSourceChange $change, int $recommendation, ChangeRecommendations $recommendations): JsonResponse
    {
        $note = $request->validate(['note' => ['sometimes', 'nullable', 'string', 'max:4000']])['note'] ?? null;

        [$row, $problems] = $recommendations->accept($this->recommendation($change, $recommendation), $request->user(), $note);

        return $row === null ? $this->refused($problems) : response()->json(['data' => $this->whole($change->fresh() ?? $change)]);
    }

    public function rejectRecommendation(Request $request, LegalSourceChange $change, int $recommendation, ChangeRecommendations $recommendations): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:4000']]);

        [$row, $problems] = $recommendations->reject($this->recommendation($change, $recommendation), $request->user(), $data['note']);

        return $row === null ? $this->refused($problems) : response()->json(['data' => $this->whole($change->fresh() ?? $change)]);
    }

    /** Ask somebody else to decide it. */
    public function requestDecision(Request $request, LegalSourceChange $change): JsonResponse
    {
        $note = $request->validate(['note' => ['sometimes', 'nullable', 'string', 'max:4000']])['note'] ?? null;

        [$asked, $problems] = $this->changes->ask($change, $request->user(), $note);

        return $asked === null ? $this->refused($problems) : response()->json(['data' => $this->whole($asked)]);
    }

    public function accept(Request $request, LegalSourceChange $change, ReEvaluation $again): JsonResponse
    {
        $note = $request->validate(['note' => ['sometimes', 'nullable', 'string', 'max:4000']])['note'] ?? null;

        [$accepted, $problems] = $this->changes->accept($change, $request->user(), $note);

        if ($accepted === null) {
            return $this->refused($problems);
        }

        $again->afterChange($accepted, $request->user());

        return response()->json(['data' => $this->whole($accepted)]);
    }

    public function refuse(Request $request, LegalSourceChange $change): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:4000']]);

        [$refused, $problems] = $this->changes->refuse($change, $request->user(), $data['note']);

        return $refused === null ? $this->refused($problems) : response()->json(['data' => $this->whole($refused)]);
    }

    /** One recommendation of this change, or 404. A pair that does not belong together is not there. */
    private function recommendation(LegalSourceChange $change, int $id): LegalChangeRecommendation
    {
        /** @var LegalChangeRecommendation */
        return $change->recommendations()->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function whole(LegalSourceChange $change): array
    {
        $user = request()->user();
        $mayDecide = $user instanceof User && $user->hasPermission(Permissions::LEGAL_APPROVE_RULES);

        return ChangeView::whole($change) + [
            // Who was given the reading of it, and what giving it to somebody else takes.
            'work' => $user instanceof User ? WorkAbout::of($change, $user) : [],
            // The passes over this reader's entities that followed, and which records each one moved.
            'looked_at_again' => LegalMonitoringRun::query()
                ->where('legal_source_change_id', $change->id)
                ->with('legalEntity:id,name,name_ar,short_name')
                ->orderBy('legal_entity_id')
                ->limit(self::LIMIT)
                ->get()
                ->map(RunView::summary(...))
                ->all(),
            'may' => [
                'read' => $change->isOpen() && $user instanceof User && $user->hasPermission(Permissions::LEGAL_MANAGE_JURISDICTIONS),
                'decide' => $change->isOpen() && $change->isRead() && $mayDecide,
            ],
        ];
    }
}
