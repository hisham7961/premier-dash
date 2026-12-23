<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\Tax\PlaceFigures;
use App\Domain\Legal\Tax\PlaceMeasure;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\LegalTaxPlaceFigure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * What was earned, sold, paid, owned or employed in one place over a period, as somebody recorded it,
 * so that an approved rule can say how much of the profit is taxed there.
 *
 * They are read with the adjustments to the profit. A write answers with the row's id and no figure,
 * because the grant to record is not the grant to read.
 */
class LegalTaxPlaceFigureController extends Controller
{
    private const CATALOGUE = 'legal_tax_places';

    /** The widest figure `numeric(20,6)` holds. */
    private const WIDEST = '99999999999999.999999';

    public function __construct(
        private readonly PlaceFigures $figures,
        private readonly ReadableBooks $books,
    ) {}

    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        $input = $request->validate([
            'company_id' => ['nullable', 'integer'],
            'period_from' => ['required', 'date_format:Y-m-d'],
            'period_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_from'],
            'jurisdiction_id' => ['required', 'integer'],
            'measure' => ['required', Rule::in(PlaceMeasure::ALL)],
            'here' => ['required', 'decimal:0,6', 'min:-'.self::WIDEST, 'max:'.self::WIDEST],
            'everywhere' => ['nullable', 'decimal:0,6', 'min:-'.self::WIDEST, 'max:'.self::WIDEST],
            'basis' => ['required', 'string', 'min:12', 'max:4000'],
            // The figure this one corrects, which is taken out with the reason in the same act.
            'instead_of' => ['nullable', 'integer'],
            'reason' => ['required_with:instead_of', 'nullable', 'string', 'min:12', 'max:2000'],
        ]);

        [$row, $problems] = $this->books->chosen($entity, $input['company_id'] ?? null) === null
            ? [null, ['not_these_books']]
            : $this->figures->record($entity, $input, $request->user());

        return $row instanceof LegalTaxPlaceFigure
            ? response()->json(['data' => ['id' => (int) $row->id]], 201)
            : Refusal::because($problems, self::CATALOGUE);
    }

    /** Taken out of the working. The row stays, with who took it out and why. */
    public function destroy(Request $request, LegalTaxPlaceFigure $figure): JsonResponse
    {
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'min:12', 'max:2000']])['reason'];

        return $this->figures->remove($figure, $request->user(), $reason)
            ? response()->json(null, 204)
            : Refusal::because(['no_longer_stands'], self::CATALOGUE, 409);
    }
}
