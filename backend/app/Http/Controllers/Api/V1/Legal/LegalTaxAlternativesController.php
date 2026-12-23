<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Simulation\LawfulPlanning;
use App\Domain\Legal\Simulation\SimulatedBasis;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use App\Models\User;
use App\Providers\Legal\TaxAlternatives;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What approved rules and treaties offer in place of the ordinary tax, for a person to review.
 *
 * It answers a question. Nothing here is chosen, applied or kept, and the tax worked out elsewhere
 * counts an alternative only where the record already shows it.
 */
final class LegalTaxAlternativesController extends Controller
{
    public function index(Request $request, LegalEntity $entity, TaxAlternatives $alternatives, ReadableBooks $books): JsonResponse
    {
        $asked = $request->validate([
            'company_id' => ['nullable', 'integer'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $book = $books->chosen($entity, $asked['company_id'] ?? null);

        abort_if($book === null, 404);

        /** @var User $reader */
        $reader = $request->user();
        $found = $alternatives->of($entity, $book, $asked['from'], $asked['to'], $reader);

        return response()->json([
            'data' => [
                'company' => EntityBooks::told($book),
                'period' => ['from' => $asked['from'], 'to' => $asked['to']],
                'alternatives' => $found,
                'none' => $found !== [] ? null : SimulatedBasis::unavailable(
                    Unavailable::NO_LEGAL_COVERAGE,
                    'No approved rule or treaty on file offers anything in place of the ordinary tax here. Whether the law does is not known.',
                    'لا قاعدة ولا معاهدة معتمدة في السجل تتيح هنا بديلاً عن الضريبة المعتادة. ولا يُعرف هل يتيحه القانون.',
                    [],
                ),
            ],
            'meta' => ['note' => LawfulPlanning::VERIFICATION, 'note_ar' => LawfulPlanning::VERIFICATION_AR],
        ]);
    }
}
