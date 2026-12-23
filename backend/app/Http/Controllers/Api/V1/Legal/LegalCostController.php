<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Intelligence\Forecast\LegalCostOutlook;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\EntityClock;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Modules\Cost\LegalCostEntries;
use App\Domain\Legal\Modules\Cost\LegalCostLedger;
use App\Domain\Legal\Modules\Cost\LegalCostVocabulary;
use App\Domain\Legal\Modules\WrittenAmount;
use App\Domain\Legal\Tax\RegistrationDisclosure;
use App\Http\Controllers\Api\V1\Legal\Concerns\AnswersForCompliance;
use App\Http\Controllers\Controller;
use App\Http\Support\LegalCostBudget;
use App\Models\LegalCost;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * §4's legal cost outlook (R4.18) and §24's cost module (R24.25), as three figures.
 *
 * This is the composition root for R4.18's separation. `ARCHITECTURE.md` §2 does not let the Legal
 * module import Intelligence, so the recorded figures and the projection are computed by two
 * classes that cannot see each other: `LegalCostLedger` reads what was spent and what is owed, and
 * `LegalCostOutlook` — in Intelligence, on the one forecast engine §2 permits — fits a line to the
 * monthly history the ledger hands it. This action is the only place the three meet, and it keys
 * them separately rather than adding them.
 *
 * That is not a style choice. R4.18's acceptance says a single blended figure fails the row even
 * when the arithmetic is right, because money already gone and money that might be spent are
 * different kinds of fact and only one of them is a commitment.
 *
 * ## One entity, in its own currency
 *
 * The window is per legal entity, and the currency is the one that entity's verified books state.
 * A group figure across entities that file in different currencies is not published here at all:
 * the Control Tower asks the same question over the whole scope and answers `unavailable` where the
 * entities disagree, which is the honest answer rather than a total about neither set of books.
 */
class LegalCostController extends Controller
{
    use AnswersForCompliance;

    public function __construct(
        private readonly LegalCostLedger $ledger,
        private readonly LegalCostOutlook $outlook,
        private readonly LegalCostEntries $entries,
    ) {}

    /**
     * What legal compliance has cost, what it still owes, and what the shape of the history projects.
     */
    public function show(Request $request, int $legalEntity): JsonResponse
    {
        // Scoped read: an entity outside this reader's scope is not found rather than refused.
        $entity = LegalEntity::query()->whereKey($legalEntity)->firstOrFail();

        $currency = EntityBooks::currencyFor($entity, EntityBooks::verifiedCompanies($entity));

        if ($currency === null) {
            // No verified company means no books, and no books means no currency to report in.
            // Reported as its own answer rather than defaulted to the group's currency: a figure
            // in a currency nobody's books are kept in is a figure about nothing.
            return response()->json([
                'data' => [
                    'legal_entity_id' => (int) $entity->id,
                    'currency' => null,
                    'incurred' => null,
                    'committed' => null,
                    'forecast' => null,
                ],
                'meta' => [
                    'reason' => __('legal.costs_need_verified_books'),
                    'reason_ar' => __('legal.costs_need_verified_books', [], 'ar'),
                ],
            ]);
        }

        $to = (new EntityClock)->date($entity);
        $from = $to->subMonths(LegalCostVocabulary::HISTORY_MONTHS)->startOfMonth();

        $recorded = $this->ledger->recorded($currency, $from, $to->addYear(), (int) $entity->id);
        $horizon = max(1, min(12, $request->integer('horizon_months') ?: 3));

        return response()->json([
            'data' => [
                'legal_entity_id' => (int) $entity->id,
                'currency' => $currency,
                'window' => ['from' => $recorded['from'], 'to' => $recorded['to']],
                // Three keys, never two and never one. A client that wants a total has to write
                // the addition itself, which is the point: there is no total to read.
                'incurred' => $recorded['incurred'],
                'committed' => $recorded['committed'],
                'forecast' => $this->outlook->project(
                    $this->ledger->monthlyIncurredHistory($currency, $from, $to, (int) $entity->id),
                    $currency,
                    $horizon,
                    $this->ledger->monthsWithoutARate($currency, $from, $to, (int) $entity->id),
                ),
            ],
            'meta' => [
                'states' => LegalCostVocabulary::STATES,
                'categories' => LegalCostVocabulary::CATEGORIES,
                'history_months' => LegalCostVocabulary::HISTORY_MONTHS,
                'horizon_months' => $horizon,
                'separation_note' => __('legal.costs_are_never_one_number'),
            ],
        ]);
    }

    /** What the year was meant to cost, what the books say it cost so far, and what is still to be paid. */
    public function budget(Request $request, LegalEntity $entity, LegalCostBudget $budget): JsonResponse
    {
        $thisYear = BusinessTime::today()->year;
        $asked = $request->validate(['year' => ['sometimes', 'integer', 'min:2000', 'max:2100']]);

        return response()->json([
            'data' => $budget->of($entity, (int) ($asked['year'] ?? $thisYear), $this->reader($request)),
            'meta' => ['years' => [$thisYear - 1, $thisYear, $thisYear + 1]],
        ]);
    }

    /** The entries the figures are added up from, newest first. */
    public function entries(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate([
            'state' => ['sometimes', 'string', 'in:'.implode(',', LegalCostVocabulary::STATES)],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:200'],
        ]);
        $reader = $this->reader($request);

        $page = LegalCost::query()
            ->where('legal_entity_id', $entity->id)
            ->when($data['state'] ?? null, static fn ($query, string $state) => $query->where('state', $state))
            ->with(['obligation.rule', 'legalCase', 'registration', 'fine.risk:id,title,title_ar', 'recorder:id,name'])
            ->orderByRaw('coalesce(incurred_on, due_on) desc')->orderByDesc('id')
            ->paginate((int) ($data['per_page'] ?? 50));

        return response()->json([
            'data' => array_map(fn (LegalCost $cost): array => $this->entry($cost, $reader), $page->items()),
            'meta' => [
                'total' => $page->total(), 'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'pages' => $page->lastPage(),
                'categories' => LegalCostVocabulary::categoryLabels(),
                'states' => LegalCostVocabulary::stateLabels(),
            ],
        ]);
    }

    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        [$cost, $problems] = $this->entries->record($entity, $this->input($request), $this->reader($request));

        return $cost === null
            ? $this->refused($problems)
            : response()->json(['data' => $this->entry($cost, $this->reader($request))], 201);
    }

    public function update(Request $request, LegalEntity $entity, LegalCost $cost): JsonResponse
    {
        $this->sameEntity($entity, $cost);
        [$revised, $problems] = $this->entries->revise($cost, $this->input($request), $this->reader($request));

        return $revised === null
            ? $this->refused($problems)
            : response()->json(['data' => $this->entry($revised, $this->reader($request))]);
    }

    public function destroy(Request $request, LegalEntity $entity, LegalCost $cost): JsonResponse
    {
        $this->sameEntity($entity, $cost);
        $problems = $this->entries->remove($cost, $this->reader($request));

        return $problems === [] ? response()->json(['data' => ['id' => (int) $cost->id, 'removed' => true]]) : $this->refused($problems);
    }

    /** @return array<string, mixed> Shape only. What the values have to be is the service's to say. */
    private function input(Request $request): array
    {
        return $request->validate([
            'category' => ['sometimes', 'nullable', 'string', 'max:24'],
            'state' => ['sometimes', 'nullable', 'string', 'max:16'],
            'amount' => ['sometimes', 'nullable', 'string', 'max:32'],
            'currency' => ['sometimes', 'nullable', 'string', 'max:3'],
            'on_date' => ['sometimes', 'nullable', 'string', 'max:10'],
            'period_start' => ['sometimes', 'nullable', 'string', 'max:10'],
            'period_end' => ['sometimes', 'nullable', 'string', 'max:10'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:160'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'description_ar' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'legal_obligation_id' => ['sometimes', 'nullable', 'integer'],
            'legal_case_id' => ['sometimes', 'nullable', 'integer'],
            'legal_entity_registration_id' => ['sometimes', 'nullable', 'integer'],
        ]);
    }

    /** @return array<string, mixed> */
    private function entry(LegalCost $cost, User $reader): array
    {
        // A case or a risk can be about a person, so its title costs what it costs on its own page.
        $named = $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES);

        return [
            'id' => (int) $cost->id,
            'category' => $cost->category,
            'state' => $cost->state,
            'amount' => WrittenAmount::of((string) $cost->amount, $cost->currency),
            'currency' => $cost->currency,
            'on_date' => ($cost->incurred_on ?? $cost->due_on)?->toDateString(),
            'period_start' => $cost->period_start?->toDateString(),
            'period_end' => $cost->period_end?->toDateString(),
            'reference' => $cost->reference,
            'description' => $cost->description,
            'description_ar' => $cost->description_ar,
            'obligation' => $cost->obligation === null ? null : [
                'id' => (int) $cost->obligation->id,
                'title' => $cost->obligation->called()['en'],
                'title_ar' => $cost->obligation->called()['ar'],
            ],
            'legal_case' => $cost->legalCase === null ? null : [
                'id' => (int) $cost->legalCase->id,
                'title' => $named ? $cost->legalCase->title : LegalFactKey::MASK,
                'title_ar' => $named ? ($cost->legalCase->title_ar ?? $cost->legalCase->title) : LegalFactKey::MASK,
                'withheld' => ! $named,
            ],
            // The risk whose fine this paid. It is tied and untied on the page of that risk.
            'fine_of' => $cost->fine?->risk === null ? null : [
                'id' => (int) $cost->fine->legal_risk_id,
                'title' => $named ? $cost->fine->risk->title : LegalFactKey::MASK,
                'title_ar' => $named ? ($cost->fine->risk->title_ar ?? $cost->fine->risk->title) : LegalFactKey::MASK,
                'withheld' => ! $named,
            ],
            'registration' => $cost->registration === null ? null : [
                'id' => (int) $cost->registration->id,
                ...array_diff_key(RegistrationDisclosure::visibleTo($reader)->shown($cost->registration), ['number' => true]),
            ],
            'recorded_by' => $cost->recorder?->name,
            'recorded_at' => $cost->recorded_at?->toIso8601String(),
        ];
    }
}
