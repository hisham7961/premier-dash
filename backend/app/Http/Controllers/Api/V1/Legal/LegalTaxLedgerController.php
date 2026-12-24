<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\ProblemSentences;
use App\Domain\Legal\Tax\TaxCredits;
use App\Domain\Legal\Tax\TaxLedger;
use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Models\LegalEntity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What the three tax registers' controllers share: the shapes in and the answers out.
 *
 * Provisions, credits and period results are one lifecycle in {@see TaxLedger}, so what may be sent
 * to one and what comes back is said once. Each register keeps its own controller and its own
 * routes, because the row a route binds has to be that register's.
 *
 * ## Three authorities, because three different things are being done
 *
 * Reading costs `legal.view_financial_exposure` and `tax.view_exposure`, which is what `TaxPosition`
 * charges for `tax_estimated`. Each of these is the same kind of disclosure: a figure this business
 * has put against an unsettled liability.
 *
 * Proposing costs `tax.prepare_calculations`. A proposal carries nothing until it is approved.
 *
 * Deciding costs `tax.review_calculations`, the permission {@see ApprovalOperation} names for each
 * of the three operations. Holding both makes nobody their own reviewer: the gate turns down a yes
 * from whoever asked and from whoever proposed the figure, the owner among them.
 *
 * ## A write answers with the row it wrote and nothing else
 *
 * The grant to propose is not the grant to read. A proposal that answered with the register would
 * hand every figure on it to somebody the read route turns away.
 *
 * ## Approving is two calls
 *
 * Ask for the approval, then spend it. The gate is the only writer of `approvals` and the only
 * thing that leaves an audit row, and an endpoint that requested and consumed in one breath would
 * be an approval nobody could have refused.
 */
abstract class LegalTaxLedgerController extends Controller
{
    /** The widest figure `numeric(20,6)` holds. Past it the database answers with an error. */
    private const WIDEST = '99999999999999.999999';

    /** What a register refuses for, as whoever is recording reads it. */
    private const PROBLEMS = [
        TaxLedger::ALREADY_SETTLED => ['This entry has already been decided or taken back.', 'سبق البتّ في هذا القيد أو سحبه.'],
        TaxLedger::PERIOD_ALREADY_CARRIED => [
            'An approved figure already covers some of these days for the same tax and place. Revise that one, or take it off first.',
            'يغطي رقم معتمد بعض هذه الأيام للضريبة والمكان أنفسهما. عدّل ذلك الرقم أو أزله أولاً.',
        ],
        TaxLedger::ORIGINAL_NO_LONGER_CARRIED => ['The figure this one revises is no longer in force.', 'الرقم الذي يعدّله هذا القيد لم يعد سارياً.'],
        TaxLedger::CHANGED_WHILE_APPROVING => ['It changed while it was being approved. Look at it again.', 'تغيّر القيد أثناء اعتماده. راجعه من جديد.'],
        TaxLedger::ONLY_CARRIED_IS_SUPERSEDED => ['Only an approved figure in force can be revised.', 'لا يُعدَّل إلا رقم معتمد وسارٍ.'],
        TaxLedger::ONLY_CARRIED_IS_RELEASED => ['Only an approved figure in force can be taken off.', 'لا يُزال إلا رقم معتمد وسارٍ.'],
        'a_revision_keeps' => ['A revision keeps {of} of the figure it revises.', 'يُبقي التعديل على {of} كما في الرقم الذي يعدّله.'],
        'missing' => ['Fill in {of}.', 'املأ {of}.'],
        'unknown' => ['Choose {of} from the list.', 'اختر {of} من القائمة.'],
        'unknown:approval' => ['That approval is not one for this entry.', 'هذه الموافقة ليست لهذا القيد.'],
        'too_short' => ['Say more about {of}: somebody else has to be able to judge by it.', 'وضّح {of} أكثر، فسيحكم به شخص آخر.'],
        'too_long' => ['Shorten {of}.', 'اختصر {of}.'],
        'negative' => ['Write {of} without a minus sign.', 'اكتب {of} من دون إشارة سالبة.'],
        'too_large' => ['There are too many digits in {of}.', 'عدد خانات {of} أكبر مما يُحفظ.'],
        'too_precise' => ['There are too many decimal places in {of}.', 'منازل {of} العشرية أكثر مما يُحفظ.'],
        'unreadable' => ['Write {of} again: it cannot be read.', 'أعد كتابة {of}، فقد تعذّرت قراءته.'],
        'period_ends_before_it_begins' => ['The period ends before it begins.', 'تنتهي الفترة قبل أن تبدأ.'],
        'the_period_has_not_ended' => ['This period has not ended yet.', 'لم تنتهِ هذه الفترة بعد.'],
        'not_permitted' => ['Your permissions do not cover this decision.', 'صلاحياتك لا تشمل هذا القرار.'],
        'needs_a_second_person' => ['Somebody other than whoever asked has to decide this.', 'يجب أن يبتّ في هذا شخص غير الذي طلبه.'],
        'you_prepared_it' => ['You prepared this, so somebody else has to decide it.', 'أنت من أعدّ هذا، فيبتّ فيه شخص غيرك.'],
        'not_approved' => ['Nobody has approved this yet.', 'لم يوافق أحد على هذا بعد.'],
        'expired' => ['That approval has run out. Ask for a new one.', 'انتهت مدة هذه الموافقة. اطلب موافقة جديدة.'],
        'already_consumed' => ['That approval has already been used.', 'استُخدمت هذه الموافقة من قبل.'],
        'approver_may_not_any_more' => ['Whoever approved this may not approve it any more. Ask for the approval again.', 'من منح هذه الموافقة لم يعد مخوّلاً بمنحها. اطلب الموافقة من جديد.'],
        'taxed_in_the_same_country' => ['Choose another country: this is the one the credit is claimed in.', 'اختر دولة أخرى، فهذه هي الدولة التي يُطالَب فيها بالائتمان.'],
        'only_against_a_tax_on_a_profit' => ['Tax paid in another country comes off a tax on profit only.', 'لا تُخصم الضريبة المدفوعة في دولة أخرى إلا من ضريبة على الربح.'],
        'the_tax_is_more_than_the_income' => ['The tax is more than the income it was taken from. Write the income before any tax or cost.', 'الضريبة أكبر من الدخل الذي أُخذت منه. اكتب الدخل قبل أي ضريبة أو تكلفة.'],
        TaxCredits::ALREADY_ON_THE_REGISTER => ['One of these documents is already on the register of credits. Look at the list again.', 'أحد هذه المستندات موجود في سجل الائتمانات. راجع القائمة من جديد.'],
        TaxCredits::NOT_WITHHELD_THERE => ['One of these documents is not in this period and country with a tax held back. Look at the list again.', 'أحد هذه المستندات ليس في هذه الفترة والدولة بضريبة مستقطعة. راجع القائمة من جديد.'],
        TaxCredits::COUNTRY_NOT_ON_RECORD => ['This country is not among the places on record. Add it there first.', 'هذه الدولة ليست بين الأماكن المسجَّلة. أضفها هناك أولاً.'],
    ];

    private const OTHERWISE = [
        'The approval does not cover this entry as it stands now. Ask for a new one.',
        'لا تغطي الموافقة هذا القيد بصورته الحالية. اطلب موافقة جديدة.',
    ];

    /** What each part of an entry is called inside those sentences. */
    private const WORDS = [
        'jurisdiction_id' => ['the country or state', 'الدولة أو الولاية'],
        'tax_type' => ['the tax', 'الضريبة'],
        'period_from' => ['the first day of the period', 'أول يوم من الفترة'],
        'period_to' => ['the last day of the period', 'آخر يوم من الفترة'],
        'amount' => ['the amount', 'المبلغ'],
        'result' => ['the result', 'النتيجة'],
        'currency_code' => ['the currency', 'العملة'],
        'basis' => ['what it rests on, in English', 'الأساس بالإنجليزية'],
        'basis_ar' => ['what it rests on, in Arabic', 'الأساس بالعربية'],
        'eligibility' => ['whether the credit may be taken', 'استحقاق الائتمان'],
        'eligibility_basis' => ['what it rests on, in English', 'الأساس بالإنجليزية'],
        'eligibility_basis_ar' => ['what it rests on, in Arabic', 'الأساس بالعربية'],
        'evidence_kind' => ['the kind of evidence', 'نوع الدليل'],
        'evidence_reference' => ['the reference of the evidence', 'مرجع الدليل'],
        'taxed_in_id' => ['the country the tax was paid in', 'الدولة التي دُفعت فيها الضريبة'],
        'taxed_on' => ['what was taxed there', 'ما خضع للضريبة هناك'],
        'income_amount' => ['the income it was taken from', 'الدخل الذي أُخذت منه'],
        'document_id' => ['the paper that proves it', 'الورقة التي تثبته'],
        'reason' => ['the reason', 'السبب'],
        'note' => ['the reason', 'السبب'],
    ];

    /** The sentence that opens a refusal from this register. */
    abstract protected function refusal(): string;

    /**
     * The taxes this register accepts.
     *
     * @return list<string>
     */
    abstract protected function taxes(): array;

    /**
     * What a proposal and a revision both have to say: the figure and what supports it.
     *
     * @return array<string, list<mixed>>
     */
    abstract protected function claimRules(LegalEntity $entity): array;

    /** @return array<string, mixed> */
    protected function proposal(Request $request, LegalEntity $entity): array
    {
        return $request->validate([
            'jurisdiction_id' => ['required', 'integer', 'exists:jurisdictions,id'],
            'tax_type' => ['required', 'string', 'in:'.implode(',', $this->taxes())],
            'period_from' => ['required', 'date_format:Y-m-d'],
            'period_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_from'],
            ...$this->claimRules($entity),
        ]);
    }

    /**
     * A revision answers the same question as the entry it revises, so it need not repeat it.
     *
     * The four that make up the question are let through rather than dropped. One that differs from
     * the original's is refused by name in the engine, where a client that sent a new period
     * learns it was not used instead of believing it was.
     *
     * @return array<string, mixed>
     */
    protected function revision(Request $request, LegalEntity $entity): array
    {
        return $request->validate([
            'jurisdiction_id' => ['sometimes', 'integer'],
            'tax_type' => ['sometimes', 'string'],
            'period_from' => ['sometimes', 'date_format:Y-m-d'],
            'period_to' => ['sometimes', 'date_format:Y-m-d'],
            ...$this->claimRules($entity),
        ]);
    }

    /**
     * A figure this register can store, exactly.
     *
     * Six places and fourteen digits, because that is what the column holds: a seventh place would
     * be rounded away without anybody being told, and a fifteenth digit is a 500.
     *
     * @return list<string>
     */
    protected function figureRules(bool $signed = false): array
    {
        return ['required', 'decimal:0,6', 'min:'.($signed ? '-'.self::WIDEST : '0'), 'max:'.self::WIDEST];
    }

    /** @return list<mixed> */
    protected function currencyRules(LegalEntity $entity): array
    {
        return ['required', ...EntityBooks::currencyRules($entity)];
    }

    /**
     * The sentence a figure rests on.
     *
     * With a floor and no default. Nothing else on these rows says where the number came from, so a
     * blank or templated basis would let one into the accounts with nothing behind it. The engine
     * holds the same floor, so a caller that is not this route meets it too.
     *
     * @return list<string>
     */
    protected function basisRules(): array
    {
        return ['required', 'string', 'min:12', 'max:4000'];
    }

    protected function approvalId(Request $request): int
    {
        return (int) $request->validate(['approval_id' => ['required', 'integer']])['approval_id'];
    }

    /** Why a carried figure should come off, as it will be shown to whoever decides. */
    protected function reason(Request $request): string
    {
        return (string) $request->validate(['reason' => ['required', 'string', 'min:12', 'max:2000']])['reason'];
    }

    protected function note(Request $request): string
    {
        return (string) $request->validate(['note' => ['required', 'string', 'min:12', 'max:2000']])['note'];
    }

    /**
     * The row that was written, by its id and where it now stands.
     *
     * @param  array{0: ?Model, 1: list<string>}  $answer
     */
    protected function written(array $answer, int $status): JsonResponse
    {
        [$entry, $problems] = $answer;

        if ($entry === null) {
            return $this->refused($problems);
        }

        return response()->json([
            'data' => ['id' => (int) $entry->getKey(), 'status' => (string) $entry->getAttribute('status')],
        ], $status);
    }

    /** @param  array{0: ?Approval, 1: list<string>}  $answer */
    protected function requested(array $answer, int $status): JsonResponse
    {
        [$approval, $problems] = $answer;

        if ($approval === null) {
            return $this->refused($problems);
        }

        return response()->json(['data' => ['approval_id' => (int) $approval->id]], $status);
    }

    /** @param  list<string>  $problems */
    private function refused(array $problems): JsonResponse
    {
        return response()->json([
            'message' => $this->refusal(),
            'problems' => $problems,
            'details' => ProblemSentences::explain(self::PROBLEMS, self::OTHERWISE, $problems, self::WORDS),
        ], 422);
    }
}
