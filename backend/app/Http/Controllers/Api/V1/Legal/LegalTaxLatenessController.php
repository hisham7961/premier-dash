<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\User;
use App\Providers\Legal\TaxLateness;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What it could cost that a return or a tax was late.
 *
 * It answers a question and records nothing. A penalty somebody wants to follow is put on the risk
 * register by a person.
 */
final class LegalTaxLatenessController extends Controller
{
    /** How far ahead a later day may be asked about. */
    private const AHEAD = 366;

    public function show(Request $request, LegalEntity $entity, TaxLateness $lateness, ReadableBooks $books): JsonResponse
    {
        $today = BusinessTime::today()->toDateString();
        $asked = $request->validate([
            'company_id' => ['required', 'integer'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            // Today, or a day to come: what it would cost to leave it until then.
            'until' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:'.$today, 'before_or_equal:'.CarbonImmutable::parse($today)->addDays(self::AHEAD)->toDateString()],
        ]);
        $book = $books->one($entity, (int) $asked['company_id']);

        abort_unless($book instanceof Company, 404);

        /** @var User $reader */
        $reader = $request->user();
        $until = $asked['until'] ?? $today;

        return response()->json([
            'data' => [
                'company' => ['id' => (int) $book->id, 'name' => $book->displayName(), 'currency' => $book->currency_code],
                'period' => ['from' => $asked['from'], 'to' => $asked['to']],
                'until' => $until,
                'is_a_day_to_come' => $until > $today,
                'penalty_basis' => RiskVocabulary::ESTIMATED_FROM_A_RULE,
                'label' => 'Potential',
                'label_ar' => 'محتملة',
                ...$lateness->of($entity, $book, $asked['from'], $asked['to'], $until, $reader),
            ],
            'meta' => [
                'note' => 'An estimate of what approved rules could charge for each delay. No authority has charged it, and it is not an admission of fault. Each rule is priced by itself. They are not added, because two of them may be alternatives for one delay.',
                'note_ar' => 'تقدير لما قد تفرضه القواعد المعتمدة عن كل تأخير. لم تطالب به أي جهة، وليس إقراراً بخطأ. وتُحتسب كل قاعدة على حدة، ولا تُجمع لأن اثنتين منها قد تكونان بديلين عن تأخير واحد.',
            ],
        ]);
    }
}
