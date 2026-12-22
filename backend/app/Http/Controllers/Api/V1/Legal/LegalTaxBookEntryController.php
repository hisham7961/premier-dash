<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\ProblemSentences;
use App\Domain\Legal\Tax\TaxBookEntries;
use App\Domain\Legal\Tax\TaxDomain;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use App\Models\LegalTaxBookEntry;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Saying which entry of the books a tax of one period already is, so that it is not counted twice.
 */
final class LegalTaxBookEntryController extends Controller
{
    /** @var array<string, array{0: string, 1: string}> */
    private const PROBLEMS = [
        'not_these_books' => [
            'These books are not verified as this entity\'s, so nothing can be recorded against them.',
            'لم يُتحقَّق من أن هذه الدفاتر تعود إلى هذا الكيان، فلا يمكن تسجيل شيء عليها.',
        ],
        'no_such_entry' => [
            'These books hold no posted entry of that number with something payable on it.',
            'لا يوجد في هذه الدفاتر قيد مرحَّل بهذا الرقم فيه مبلغ مستحق السداد.',
        ],
        'several_entries_of_that_number' => [
            'More than one entry has that number, so it does not say which one is meant.',
            'يحمل هذا الرقم أكثر من قيد، فلا يتضح أيها المقصود.',
        ],
        'already_named' => [
            'This tax is already tied to an entry for this period. Take that off first.',
            'هذه الضريبة مربوطة بقيد لهذه الفترة من قبل. أزل الربط السابق أولاً.',
        ],
    ];

    public function __construct(private readonly TaxBookEntries $entries) {}

    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        [$row, $problems] = $this->entries->name($entity, $request->validate([
            'company_id' => ['required', 'integer'],
            'jurisdiction_id' => ['required', 'integer', 'exists:jurisdictions,id'],
            'tax' => ['required', Rule::in(TaxDomain::CHARGED)],
            'period_from' => ['required', 'date_format:Y-m-d'],
            'period_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_from'],
            'number' => ['required', 'string', 'max:160'],
        ]), $this->by($request));

        if ($row instanceof LegalTaxBookEntry) {
            return response()->json(['data' => $row->load('recorder')->named()], 201);
        }

        $said = ProblemSentences::explain(self::PROBLEMS, ['This could not be recorded as it was given.', 'تعذّر تسجيل هذا بالصورة المذكورة.'], $problems);

        return response()->json([
            'message' => implode(' ', array_column($said, app()->getLocale() === 'ar' ? 'ar' : 'en')),
            'problems' => $problems,
            'details' => $said,
        ], 422);
    }

    /** Taken off with a reason. The row stays, with who took it off. */
    public function destroy(Request $request, LegalTaxBookEntry $entry): JsonResponse
    {
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'min:12', 'max:2000']])['reason'];

        return $this->entries->withdraw($entry, $reason, $this->by($request))
            ? response()->json(null, 204)
            : response()->json(['message' => app()->getLocale() === 'ar' ? 'أُزيل هذا الربط من قبل.' : 'This was already taken off.'], 409);
    }

    private function by(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
