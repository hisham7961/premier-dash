<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\CrossBorder\ArrangementEvidence;
use App\Domain\Legal\CrossBorder\ArrangementFigures;
use App\Domain\Legal\CrossBorder\Arrangements;
use App\Domain\Legal\CrossBorder\ArrangementView;
use App\Domain\Legal\CrossBorder\CrossBorderReview;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Http\Controllers\Controller;
use App\Http\Support\ListAcross;
use App\Http\Support\Refusal;
use App\Models\IntercompanyArrangement;
use App\Models\IntercompanyArrangementEntry;
use App\Models\IntercompanyArrangementEvidence;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Loans, shared costs, management fees, royalties and dividends between related parties: what was
 * agreed, what it comes to, the papers behind it, and what is withheld from a payment under it.
 */
final class LegalArrangementController extends Controller
{
    private const CATALOGUE = LegalCrossingController::CATALOGUE;

    private const AMOUNT = ['numeric', 'decimal:0,6', 'gt:0', 'max:999999999999999'];

    private const PERCENT = ['numeric', 'decimal:0,4', 'min:0', 'max:9999'];

    public function __construct(private readonly Arrangements $arrangements, private readonly ArrangementView $view) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        return response()->json($this->list($request, $entity));
    }

    /**
     * What every company that was asked about has arranged with a related party, the latest first.
     *
     * An arrangement between two of them is on file with each, and is a line of each.
     */
    public function across(Request $request, ListAcross $lists): JsonResponse
    {
        return $lists->answer(
            $request,
            fn (LegalEntity $entity): array => $this->list($request, $entity),
            static fn (array $row): array => [-(int) str_replace('-', '', $row['effective_from']), -$row['id']],
            counts: ['count', 'to_review'],
            same: ['kinds', 'names_withheld', 'amounts_withheld', 'note', 'note_ar'],
        );
    }

    /** @return array{data: list<array<string, mixed>>, meta: array<string, mixed>} */
    private function list(Request $request, LegalEntity $entity): array
    {
        $data = $request->validate([
            'kind' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', CrossBorderVocabulary::ARRANGEMENT_KINDS)],
            'party' => ['sometimes', 'nullable', 'integer'],
        ]);

        $rows = $this->withWhatItShows($entity)
            ->when(($data['kind'] ?? null) !== null, static fn ($q) => $q->where('kind', $data['kind']))
            ->when(($data['party'] ?? null) !== null, static fn ($q) => $q->where('related_party_id', (int) $data['party']))
            ->orderByDesc('effective_from')->orderByDesc('id')->get();
        $shown = $this->view->many($entity, $rows, $request->user());

        return [
            'data' => $shown,
            'meta' => [
                'count' => count($shown),
                'to_review' => count(array_filter($shown, static fn (array $row): bool => $row['status'] === CrossBorderVocabulary::REVIEW_REQUIRED)),
                'kinds' => array_map(static fn (string $kind): array => [
                    'kind' => $kind, 'terms' => Arrangements::TERMS_OF[$kind], 'evidence_needed' => CrossBorderVocabulary::EVIDENCE_NEEDED[$kind],
                ], CrossBorderVocabulary::ARRANGEMENT_KINDS),
                'day_counts' => CrossBorderVocabulary::DAY_COUNTS,
                'allocation_bases' => CrossBorderVocabulary::ALLOCATION_BASES,
                'price_bases' => CrossBorderVocabulary::PRICE_BASES,
                'evidence_purposes' => CrossBorderVocabulary::EVIDENCE_PURPOSES,
                'names_withheld' => ! $request->user()->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES),
                'amounts_withheld' => ! $request->user()->hasPermission(Permissions::FINANCE_VIEW),
                ...self::note(),
            ],
        ];
    }

    public function show(Request $request, LegalEntity $entity, IntercompanyArrangement $arrangement): JsonResponse
    {
        [$from, $to] = LegalCrossingController::period($entity, $request->validate(self::dates()));

        return (int) $arrangement->legal_entity_id !== (int) $entity->id
            ? Refusal::notFound(self::CATALOGUE)
            : $this->shown($request, $entity, $arrangement, $from, $to);
    }

    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        $kind = (string) $request->validate(['kind' => ['required', 'string', 'in:'.implode(',', CrossBorderVocabulary::ARRANGEMENT_KINDS)]])['kind'];
        $data = $request->validate([...self::termRules(isNew: true), 'drawn_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from']]);

        [$row, $problems] = $this->arrangements->record($entity, [...$data, 'kind' => $kind], $request->user());

        return $row === null
            ? Refusal::because($problems, self::CATALOGUE)
            : $this->shown($request, $entity, $row, status: 201);
    }

    public function update(Request $request, LegalEntity $entity, IntercompanyArrangement $arrangement): JsonResponse
    {
        $data = $request->validate(self::termRules(isNew: false));

        if ((int) $arrangement->legal_entity_id !== (int) $entity->id) {
            return Refusal::notFound(self::CATALOGUE);
        }

        [$row, $problems] = $this->arrangements->amend($entity, $arrangement, $data, $request->user());

        return $row === null ? Refusal::because($problems, self::CATALOGUE) : $this->shown($request, $entity, $row);
    }

    /** Record money drawn or repaid, a cost to share, or what a fee is taken of. */
    public function enter(Request $request, LegalEntity $entity, IntercompanyArrangement $arrangement): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'string', 'in:'.implode(',', CrossBorderVocabulary::ENTRY_KINDS)],
            'entry_on' => ['required', 'date_format:Y-m-d'],
            'period_from' => ['required_with:period_to', 'nullable', 'date_format:Y-m-d'],
            'period_to' => ['required_with:period_from', 'nullable', 'date_format:Y-m-d', 'after_or_equal:period_from'],
            'amount' => ['required', ...self::AMOUNT],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
            'shares' => ['sometimes', 'array', 'max:50'],
            'shares.*.related_party_id' => ['present', 'nullable', 'integer'],
            'shares.*.quantity' => ['required', 'numeric', 'decimal:0,6', 'min:0', 'max:999999999999999'],
        ]);

        if ((int) $arrangement->legal_entity_id !== (int) $entity->id) {
            return Refusal::notFound(self::CATALOGUE);
        }

        [$entry, $problems] = $this->arrangements->enter($arrangement, $data, $request->user());

        return $entry === null
            ? Refusal::because($problems, self::CATALOGUE)
            : $this->shown($request, $entity, $arrangement, status: 201);
    }

    public function strike(Request $request, LegalEntity $entity, IntercompanyArrangement $arrangement, IntercompanyArrangementEntry $entry): JsonResponse
    {
        if ((int) $arrangement->legal_entity_id !== (int) $entity->id || (int) $entry->intercompany_arrangement_id !== (int) $arrangement->id) {
            return Refusal::notFound(self::CATALOGUE);
        }

        $this->arrangements->strike($arrangement, $entry, $request->user());

        return $this->shown($request, $entity, $arrangement);
    }

    public function attach(Request $request, LegalEntity $entity, IntercompanyArrangement $arrangement, ArrangementEvidence $evidence): JsonResponse
    {
        $data = $request->validate([
            'purpose' => ['required', 'string', 'in:'.implode(',', CrossBorderVocabulary::EVIDENCE_PURPOSES)],
            'side' => ['required', 'string', 'in:'.implode(',', CrossBorderVocabulary::EVIDENCE_SIDES)],
            'what' => ['required', 'string', 'in:'.implode(',', ArrangementEvidence::WHAT)],
            'id' => ['required', 'integer'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        if ((int) $arrangement->legal_entity_id !== (int) $entity->id) {
            return Refusal::notFound(self::CATALOGUE);
        }

        [$paper, $problems] = $evidence->attach($entity, $arrangement, $data, $request->user());

        return $paper === null
            ? Refusal::because($problems, self::CATALOGUE)
            : $this->shown($request, $entity, $arrangement, status: 201);
    }

    public function detach(Request $request, LegalEntity $entity, IntercompanyArrangement $arrangement, IntercompanyArrangementEvidence $paper, ArrangementEvidence $evidence): JsonResponse
    {
        if ((int) $arrangement->legal_entity_id !== (int) $entity->id || (int) $paper->intercompany_arrangement_id !== (int) $arrangement->id) {
            return Refusal::notFound(self::CATALOGUE);
        }

        $evidence->detach($arrangement, $paper, $request->user());

        return $this->shown($request, $entity, $arrangement);
    }

    /**
     * Work out what is withheld from one payment. The amount is the one given, or else what the
     * agreement came to over a period.
     */
    public function withholding(Request $request, LegalEntity $entity, IntercompanyArrangement $arrangement, CrossBorderReview $review): JsonResponse
    {
        $data = $request->validate([
            'paid_on' => ['required', 'date_format:Y-m-d'],
            'gross' => ['sometimes', 'nullable', ...self::AMOUNT],
            'costs' => ['sometimes', 'nullable', ...self::AMOUNT],
            ...self::dates(),
        ]);

        if ((int) $arrangement->legal_entity_id !== (int) $entity->id) {
            return Refusal::notFound(self::CATALOGUE);
        }

        if (! isset(CrossBorderVocabulary::PAYMENT_OF[$arrangement->kind])) {
            return Refusal::because(['nothing_is_paid_across_a_border_under_it'], self::CATALOGUE);
        }

        [$from, $to] = LegalCrossingController::period($entity, $data);
        $gross = ArrangementFigures::payment($arrangement->load('entries'), isset($data['gross']) ? (string) $data['gross'] : null, $from, $to);

        if ($gross === null) {
            return Refusal::because(['there_is_no_amount_to_withhold_from'], self::CATALOGUE);
        }

        $answer = $review->ofPayment(
            $entity, $arrangement, $gross->rounded()->toDecimalString(), CarbonImmutable::parse($data['paid_on']), $request->user(),
            isset($data['costs']) ? (string) $data['costs'] : null,
        );

        return response()->json(['data' => ArrangementView::withholding($answer, $arrangement, $request->user()), 'meta' => self::note()]);
    }

    /** @return array<string, mixed> */
    private static function dates(): array
    {
        return [
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /** @return array<string, mixed> */
    private static function termRules(bool $isNew): array
    {
        $must = $isNew ? 'required' : 'sometimes';
        $may = ['sometimes', 'nullable'];

        return [
            'related_party_id' => [...$may, 'integer'],
            'our_side' => [$must, 'string', 'in:'.implode(',', CrossBorderVocabulary::SIDES)],
            'title' => [$must, 'string', 'max:200'],
            'covers' => [...$may, 'string', 'max:2000'],
            'currency_code' => [$must, 'string', 'regex:/^[A-Z]{3}$/'],
            'effective_from' => [$must, 'date_format:Y-m-d'],
            'effective_to' => [...$may, 'date_format:Y-m-d'],
            'principal' => [...$may, ...self::AMOUNT],
            'annual_rate_percent' => [...$may, ...self::PERCENT],
            'day_count' => [...$may, 'string', 'in:'.implode(',', CrossBorderVocabulary::DAY_COUNTS)],
            'allocation_basis' => [...$may, 'string', 'in:'.implode(',', CrossBorderVocabulary::ALLOCATION_BASES)],
            'price_basis' => [...$may, 'string', 'in:'.implode(',', CrossBorderVocabulary::PRICE_BASES)],
            'price_rate_percent' => [...$may, ...self::PERCENT],
            'declared_on' => [...$may, 'date_format:Y-m-d'],
            'payable_on' => [...$may, 'date_format:Y-m-d'],
            'gross_amount' => [...$may, ...self::AMOUNT],
            'shareholding_fact_id' => [...$may, 'integer'],
        ];
    }

    /** @return array{note: string, note_ar: string} */
    private static function note(): array
    {
        return [
            'note' => (string) __(self::CATALOGUE.'.notes.worked_out_and_posted_nowhere', locale: 'en'),
            'note_ar' => (string) __(self::CATALOGUE.'.notes.worked_out_and_posted_nowhere', locale: 'ar'),
        ];
    }

    private function shown(Request $request, LegalEntity $entity, IntercompanyArrangement $row, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null, int $status = 200): JsonResponse
    {
        [$first, $last] = LegalCrossingController::period($entity, []);
        $row = $this->withWhatItShows($entity)->with(['entries.shares.party'])->findOrFail($row->id);

        return response()->json([
            'data' => $this->view->one($entity, $row, $from ?? $first, $to ?? $last, $request->user()),
            'meta' => self::note(),
        ], $status);
    }

    private function withWhatItShows(LegalEntity $entity)
    {
        return IntercompanyArrangement::query()->where('legal_entity_id', $entity->id)
            ->with(['party', 'evidence', 'workpapers', 'shareholding']);
    }
}
