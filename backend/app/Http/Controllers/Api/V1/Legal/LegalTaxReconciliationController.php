<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\User;
use App\Providers\Legal\TaxMeasures;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What the books recorded of the tax on sales beside what the approved rules work out to, for each
 * set of books on its own.
 *
 * Two sets of books are two currencies, two registers and often two returns, so they are listed and
 * never added up. A set this reader does not hold is not among them, and the answer says how many
 * were left out.
 */
final class LegalTaxReconciliationController extends Controller
{
    /** Three years. Longer is a mistyped year, and every sale in it would be walked. */
    private const LONGEST = 1096;

    public function __invoke(Request $request, LegalEntity $entity, ReadableBooks $books, TaxMeasures $measures): JsonResponse
    {
        /** @var User $reader */
        $reader = $request->user();

        if (! TaxDisclosure::visibleTo($reader)->allowsAnything()) {
            return response()->json(['message' => __('legal.tax_position_needs_a_figure_permission')], 403);
        }

        $asked = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.date('Y-m-d', (int) strtotime($request->string('from').' +'.self::LONGEST.' days'))],
        ], ['to.before_or_equal' => __('legal.tax_position_period_is_too_long')]);

        $held = Company::query()->whereKey($books->of($entity))->orderBy('id')->get();

        return response()->json(['data' => [
            'period' => ['from' => $asked['from'], 'to' => $asked['to']],
            'books' => $held->map(static fn (Company $book): array => $measures->of($entity, $book, $asked['from'], $asked['to'], $reader))->all(),
            'every_book_is_here' => $books->areWhole($entity),
            'what_this_is' => [
                'en' => 'What the books recorded and what the approved rules work out to answer two different questions. They are shown side by side and never added together.',
                'ar' => 'ما سجّلته الدفاتر وما تُفضي إليه القواعد المعتمدة إجابتان عن سؤالين مختلفين. يُعرضان جنباً إلى جنب ولا يُجمعان أبداً.',
            ],
        ]]);
    }
}
