<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Intelligence\Forecast\LegalCostOutlook;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Modules\Cost\LegalCostLedger;
use App\Domain\Legal\Modules\Cost\LegalCostVocabulary;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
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
    public function __construct(
        private readonly LegalCostLedger $ledger,
        private readonly LegalCostOutlook $outlook,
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

        $to = CarbonImmutable::now();
        $from = $to->subMonths(LegalCostVocabulary::HISTORY_MONTHS)->startOfMonth();

        $recorded = $this->ledger->recorded($currency, $from, $to->addYear());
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
                    $this->ledger->monthlyIncurredHistory($currency, $from, $to),
                    $currency,
                    $horizon,
                    $this->ledger->monthsWithoutARate($currency, $from, $to),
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
}
