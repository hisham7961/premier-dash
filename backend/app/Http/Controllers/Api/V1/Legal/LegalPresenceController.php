<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\OpenApprovals;
use App\Domain\Legal\CrossBorder\CrossBorderRecords;
use App\Domain\Legal\CrossBorder\CrossBorderReview;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\CrossBorder\CrossingView;
use App\Domain\Legal\CrossBorder\DeterminationView;
use App\Domain\Legal\CrossBorder\EstablishmentConclusions;
use App\Domain\Legal\CrossBorder\EstablishmentExposure;
use App\Domain\Legal\CrossBorder\RecordedDealings;
use App\Domain\Legal\Monitoring\ReEvaluation;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Models\CrossBorderDetermination;
use App\Models\CrossBorderPresence;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What an entity has on the ground abroad, one row for each country, and what the rules say of it.
 *
 * The platform may say that exposure is indicated. Whether a permanent establishment exists is a
 * conclusion a qualified person records through an approval, and it is shown as theirs.
 */
final class LegalPresenceController extends Controller
{
    private const CATALOGUE = LegalCrossingController::CATALOGUE;

    public function __construct(
        private readonly EstablishmentExposure $exposure,
        private readonly EntityClock $clock,
        private readonly ReEvaluation $again,
    ) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate(['as_of' => ['sometimes', 'date_format:Y-m-d'], 'jurisdiction_id' => ['sometimes', 'nullable', 'integer']]);

        return response()->json($this->countries(
            $entity,
            $this->clock->asked($entity, $data['as_of'] ?? null),
            $request->user(),
            isset($data['jurisdiction_id']) ? Jurisdiction::idsWithin((int) $data['jurisdiction_id']) : null,
        ));
    }

    public function store(Request $request, LegalEntity $entity, CrossBorderRecords $records): JsonResponse
    {
        $data = $request->validate([
            'jurisdiction_id' => ['required', 'integer'],
            'kind' => ['required', 'string', 'in:'.implode(',', CrossBorderVocabulary::PRESENCE_KINDS)],
            'description' => ['sometimes', 'nullable', 'string', 'max:200'],
            'legal_entity_establishment_id' => ['sometimes', 'nullable', 'integer'],
            'has_premises' => ['sometimes', 'nullable', 'boolean'],
            'personnel_count' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000'],
            'days_present' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:366'],
            'agent_concludes_contracts' => ['sometimes', 'nullable', 'boolean'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'replaces_id' => ['sometimes', 'nullable', 'integer'],
            ...LegalCrossingController::provenance(),
        ]);

        $replaces = ($data['replaces_id'] ?? null) === null ? null : CrossBorderPresence::query()
            ->where('legal_entity_id', $entity->id)->whereNull('superseded_by_id')->find((int) $data['replaces_id']);

        if (($data['replaces_id'] ?? null) !== null && $replaces === null) {
            return Refusal::notFound(self::CATALOGUE);
        }

        return $this->written($entity, $records->presence($entity, $data, $request->user(), $replaces), $request->user(), 201);
    }

    public function confirm(Request $request, LegalEntity $entity, CrossBorderPresence $presence, CrossBorderRecords $records): JsonResponse
    {
        $data = $request->validate(['checked_against' => ['required', 'string', 'max:500']]);

        return $this->after($entity, $presence, static fn (): array => $records->confirm($presence, $data['checked_against'], $request->user()), $request->user());
    }

    public function end(Request $request, LegalEntity $entity, CrossBorderPresence $presence, CrossBorderRecords $records): JsonResponse
    {
        $data = $request->validate(['last_day' => ['required', 'date_format:Y-m-d']]);

        return $this->after($entity, $presence, static fn (): array => $records->end($presence, CarbonImmutable::parse($data['last_day']), $request->user()), $request->user());
    }

    /** Put what is on record in every country to that country's approved rules, and keep the answers. */
    public function determine(Request $request, LegalEntity $entity, CrossBorderReview $review): JsonResponse
    {
        $today = $this->clock->date($entity);
        $review->ofEstablishments($entity, $today, $request->user());

        return response()->json($this->countries($entity, $today, $request->user()));
    }

    /** Ask for the approval a conclusion needs. It is about one answer and about these words. */
    public function requestConclusion(Request $request, LegalEntity $entity, CrossBorderDetermination $determination, EstablishmentConclusions $conclusions): JsonResponse
    {
        $data = $request->validate(self::conclusion());

        if ((int) $determination->legal_entity_id !== (int) $entity->id) {
            return Refusal::notFound(self::CATALOGUE);
        }

        [$approval, $problems] = $conclusions->request($determination, $data['conclusion'], $data['why'], $request->user());

        return $approval === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => ['approval_id' => (int) $approval->id, 'payload_digest' => $approval->payload_digest]], 202);
    }

    public function conclude(Request $request, LegalEntity $entity, CrossBorderDetermination $determination, EstablishmentConclusions $conclusions): JsonResponse
    {
        $data = $request->validate([...self::conclusion(), 'approval_id' => ['required', 'integer']]);

        if ((int) $determination->legal_entity_id !== (int) $entity->id) {
            return Refusal::notFound(self::CATALOGUE);
        }

        [$row, $problems] = $conclusions->conclude(
            $determination, $data['conclusion'], $data['why'], (int) $data['approval_id'], $request->user(),
        );

        return $row === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => DeterminationView::many([$row])[0]]);
    }

    /** @return array<string, mixed> */
    private static function conclusion(): array
    {
        return [
            'conclusion' => ['required', 'string', 'in:'.implode(',', CrossBorderVocabulary::CONCLUSIONS)],
            'why' => ['required', 'string', 'max:4000'],
        ];
    }

    /** @param  callable(): array{0: CrossBorderPresence|null, 1: list<string>}  $write */
    private function after(LegalEntity $entity, CrossBorderPresence $presence, callable $write, User $by): JsonResponse
    {
        return (int) $presence->legal_entity_id === (int) $entity->id
            ? $this->written($entity, $write(), $by)
            : Refusal::notFound(self::CATALOGUE);
    }

    /** @param  array{0: CrossBorderPresence|null, 1: list<string>}  $outcome */
    private function written(LegalEntity $entity, array $outcome, User $by, int $status = 200): JsonResponse
    {
        [$row, $problems] = $outcome;

        if ($row === null) {
            return Refusal::because($problems, self::CATALOGUE);
        }

        $this->again->afterPresence($entity, $row, $by);

        return response()->json(['data' => self::presence($row)], $status);
    }

    /**
     * @param  list<int>|null  $within  the places asked about, or null for every one of them
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    private function countries(LegalEntity $entity, CarbonImmutable $on, User $reader, ?array $within = null): array
    {
        $recorded = $this->exposure->recordedAbroad($entity, $on);
        $answers = CrossBorderDetermination::query()
            ->where('legal_entity_id', $entity->id)
            ->where('question', CrossBorderVocabulary::PERMANENT_ESTABLISHMENT)
            ->standing()->get()->keyBy('subject_id');

        $ids = array_values(array_filter(
            array_unique([...array_keys($recorded), ...$answers->keys()->map(intval(...))->all()]),
            static fn (int $place): bool => $within === null || in_array($place, $within, true),
        ));
        $presences = CrossBorderPresence::query()->where('legal_entity_id', $entity->id)
            ->whereNull('superseded_by_id')->orderBy('id')->get()->keyBy('id');
        $shown = collect(DeterminationView::many($answers->values()))->keyBy('id');
        $open = OpenApprovals::of(CrossBorderDetermination::class, $answers->pluck('id'));

        // Whoever records a conclusion records the words that were approved, so they are given those.
        if ($reader->hasPermission(Permissions::LEGAL_APPROVE_ACTIONS)) {
            $open = EstablishmentConclusions::withTheirWords($open);
        }

        $rows = Jurisdiction::query()->whereKey($ids)->orderBy('name')->get()->map(
            static function (Jurisdiction $country) use ($recorded, $answers, $shown, $open, $presences, $entity): array {
                $here = $recorded[(int) $country->id] ?? [];
                $answer = $answers->get($country->id);

                return [
                    'jurisdiction' => DeterminationView::place($country),
                    'presences' => array_values(array_map(
                        static fn (array $row): array => self::presence($presences->get($row['id'])),
                        array_filter($here, static fn (array $row): bool => $row['table'] === 'cross_border_presences'),
                    )),
                    // Addresses on the entity's own register that nobody has described yet.
                    'premises' => array_values(array_map(
                        static fn (array $row): array => ['id' => $row['id'], 'name' => $row['name'], 'kind' => $row['values']['presence_kind']],
                        array_filter($here, static fn (array $row): bool => $row['table'] === 'legal_entity_establishments'),
                    )),
                    // Nobody has asked yet, which is neither a clean answer nor a warning.
                    'answer' => $answer === null ? null : [...$shown->get((int) $answer->id), 'approval' => $open[(int) $answer->id] ?? null],
                    'obligations' => collect($here)
                        ->flatMap(static fn (array $row): array => RecordedDealings::raisedBy($entity, $row['table'], $row['id']))
                        ->unique('id')->map(CrossingView::obligation(...))->values()->all(),
                ];
            },
        );

        $open = $answers->filter(static fn (CrossBorderDetermination $row): bool => $row->status !== CrossBorderVocabulary::DETERMINED && $row->conclusion === null);

        return [
            'data' => $rows->values()->all(),
            'meta' => [
                'as_of' => $on->toDateString(),
                'countries' => $rows->count(),
                'not_asked' => $rows->whereNull('answer')->count(),
                'to_review' => $open->count(),
                // What a model suggested and nobody has accepted or turned down, wherever it is.
                'proposals' => $presences->filter(static fn (CrossBorderPresence $row): bool => $row->isProposal() && $row->effective_to === null)
                    ->map(self::presence(...))->values()->all(),
                'note' => __(self::CATALOGUE.'.notes.not_a_conclusion', locale: 'en'),
                'note_ar' => __(self::CATALOGUE.'.notes.not_a_conclusion', locale: 'ar'),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function presence(CrossBorderPresence $row): array
    {
        return [
            'id' => (int) $row->id,
            'jurisdiction_id' => (int) $row->jurisdiction_id,
            'kind' => $row->kind,
            'description' => $row->description,
            'legal_entity_establishment_id' => $row->legal_entity_establishment_id === null ? null : (int) $row->legal_entity_establishment_id,
            'has_premises' => $row->has_premises,
            'personnel_count' => $row->personnel_count,
            'days_present' => $row->days_present,
            'agent_concludes_contracts' => $row->agent_concludes_contracts,
            ...$row->provenanceBlock(),
        ];
    }
}
