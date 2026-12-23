<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\ProblemSentences;
use App\Domain\Legal\Tax\TaxDomain;
use App\Domain\Legal\Tax\TaxEntryTies;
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
        'unknown_paper' => ['That document is not on this entity\'s file.', 'هذا المستند ليس في ملف هذا الكيان.'],
        'may_not_see_what_is_owed' => [
            'Saying that an entry is a tax takes being able to see how much that tax is. Ask somebody who can see amounts of tax.',
            'لا يذكر أن قيداً هو ضريبة إلا من يستطيع أن يرى مقدارها. اطلب ذلك ممن يستطيع رؤية مبالغ الضريبة.',
        ],
        'share_not_said' => [
            'This entry already carries another tax. Say how much of it is this one. :free of it is free.',
            'يحمل هذا القيد ضريبة أخرى من قبل. اذكر كم منه لهذه الضريبة. والمتاح منه :free.',
        ],
        'share_not_free' => [
            'That is more than is free of this entry. :free of it is free.',
            'هذا يزيد على المتاح من هذا القيد. والمتاح منه :free.',
        ],
        'share_not_an_amount' => ['The part of the entry has to be more than nought.', 'يجب أن يزيد الجزء المذكور من القيد على صفر.'],
        'share_has_more_decimals' => ['This amount has more decimals than the currency of the books has.', 'في هذا المبلغ منازل عشرية أكثر مما في عملة الدفاتر.'],
        'another_tax_without_its_share' => [
            'Another tax is tied to this entry, and how much of the entry it is is not known. Take that tie off and name it again with its part.',
            'ترتبط بهذا القيد ضريبة أخرى ولا يُعرف كم منه لها. أزل ذلك الربط ثم اذكره من جديد مع نصيبها.',
        ],
        'not_waiting' => ['This tie waits for nothing: it counts already, or it was taken off.', 'لا ينتظر هذا الربط شيئاً، فهو محتسب أو أُزيل.'],
    ];

    public function __construct(private readonly TaxEntryTies $entries) {}

    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        [$row, $problems, $free] = $this->entries->name($entity, $request->validate([
            'company_id' => ['required', 'integer'],
            'jurisdiction_id' => ['required', 'integer', 'exists:jurisdictions,id'],
            'tax' => ['required', Rule::in(TaxDomain::CHARGED)],
            'period_from' => ['required', 'date_format:Y-m-d'],
            'period_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_from'],
            'number' => ['required', 'string', 'max:160'],
            // How much of the entry is this tax, where the entry carries another one too.
            'share' => ['nullable', 'decimal:0,6', 'min:0', 'max:99999999999999.999999'],
            'document_id' => ['nullable', 'integer'],
        ]), $this->by($request));

        if ($row instanceof LegalTaxBookEntry) {
            return response()->json(['data' => $row->load('recorder')->named()], 201);
        }

        return $this->refused($problems, $free);
    }

    /** The document that shows the entry is the tax, for a tie that waits for one. */
    public function addPaper(Request $request, LegalTaxBookEntry $entry): JsonResponse
    {
        $problems = $this->entries->addPaper($entry, (int) $request->validate(['document_id' => ['required', 'integer']])['document_id'], $this->by($request));

        return $problems === [] ? response()->json(null, 204) : $this->refused($problems);
    }

    /**
     * @param  list<string>  $problems
     * @param  array{amount: string, currency: string, said: string}|null  $free
     */
    private function refused(array $problems, ?array $free = null): JsonResponse
    {
        $said = array_map(
            static fn (array $one): array => [...$one, 'en' => str_replace(':free', $free['said'] ?? '', $one['en']), 'ar' => str_replace(':free', $free['said'] ?? '', $one['ar'])],
            ProblemSentences::explain(self::PROBLEMS, ['This could not be recorded as it was given.', 'تعذّر تسجيل هذا بالصورة المذكورة.'], $problems),
        );

        return response()->json([
            'message' => implode(' ', array_column($said, app()->getLocale() === 'ar' ? 'ar' : 'en')),
            'problems' => $problems,
            'details' => $said,
            ...($free === null ? [] : ['free' => ['amount' => $free['amount'], 'currency' => $free['currency']]]),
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
