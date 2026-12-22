<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\ProblemSentences;
use App\Domain\Legal\Tax\TaxDomain;
use App\Domain\Legal\Tax\TaxSettlements;
use App\Domain\Money\Money;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Currency;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalTaxPayment;
use App\Models\LegalTaxRefundClaim;
use App\Models\LegalTaxRefundStep;
use App\Models\User;
use App\Providers\Legal\TaxBalances;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * What is owed on each tax, what was paid to an authority, and what was asked back.
 *
 * Every write here is a person putting on record something that already happened. No route of this
 * controller pays, files or asks an authority for anything, and none could: there is nothing behind
 * them but this database.
 */
final class LegalTaxSettlementController extends Controller
{
    /** The widest figure `numeric(20,6)` holds. */
    private const WIDEST = '99999999999999.999999';

    /** @var array<string, array{0: string, 1: string}> */
    private const PROBLEMS = [
        'not_these_books' => [
            'These books are not verified as this entity\'s, so nothing can be recorded against them.',
            'لم يُتحقَّق من أن هذه الدفاتر تعود إلى هذا الكيان، فلا يمكن تسجيل شيء عليها.',
        ],
        'not_a_tax' => ['That is not a tax that can be owed.', 'هذه ليست ضريبة يمكن أن تُستحق.'],
        'period_runs_backwards' => ['The period ends before it starts.', 'تنتهي الفترة قبل أن تبدأ.'],
        'authority_of_another_place' => ['That authority is not of the place this tax is owed to.', 'هذه الجهة ليست في المكان الذي تُستحق له الضريبة.'],
        'not_an_amount' => ['The amount has to be more than nought.', 'يجب أن يزيد المبلغ على صفر.'],
        'more_decimals_than_the_currency_has' => ['This amount has more decimals than its currency has.', 'في هذا المبلغ منازل عشرية أكثر مما في عملته.'],
        'in_the_future' => ['This date has not come yet. Record it once it has happened.', 'لم يحلّ هذا التاريخ بعد. سجّله بعد أن يحدث.'],
        'unknown_paper' => ['That document is not on this entity\'s file.', 'هذا المستند ليس في ملف هذا الكيان.'],
        'unknown_letters' => ['That correspondence is not on this entity\'s file.', 'هذه المراسلة ليست في ملف هذا الكيان.'],
        'already_recorded' => [
            'This payment is already recorded: same tax, period, date, amount and reference.',
            'هذا السداد مسجَّل من قبل: الضريبة والفترة والتاريخ والمبلغ والمرجع نفسها.',
        ],
        'taken_off' => ['This payment was taken off, so nothing can be added to it.', 'أُزيل هذا السداد، فلا يُضاف إليه شيء.'],
        'has_a_paper' => ['A document is already attached to this payment.', 'أُرفق بهذا السداد مستند من قبل.'],
        'not_a_step_from_here' => ['That cannot come next, from where this claim stands.', 'لا يمكن أن تكون هذه هي الخطوة التالية من حيث وصلت المطالبة.'],
        'before_the_last_step' => ['This is dated before the step recorded last.', 'تاريخ هذه الخطوة يسبق آخر خطوة مسجَّلة.'],
        'no_amount' => ['Say how much the authority agreed to or gave back.', 'اذكر المبلغ الذي وافقت عليه الجهة أو ردّته.'],
        'no_amount_belongs_here' => ['This step has no amount of its own.', 'ليس لهذه الخطوة مبلغ خاص بها.'],
        'more_than_was_claimed' => ['This would come to more than was asked for.', 'بهذا يزيد المجموع على ما طُلب.'],
        'no_reason' => ['Say why.', 'اذكر السبب.'],
        'has_its_letters' => ['This claim already names its correspondence.', 'لهذه المطالبة مراسلتها المسجَّلة.'],
    ];

    public function __construct(private readonly TaxSettlements $register) {}

    public function index(Request $request, LegalEntity $entity, TaxBalances $balances): JsonResponse
    {
        $asked = $request->validate([
            'company_id' => ['required', 'integer'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $book = in_array((int) $asked['company_id'], EntityBooks::verifiedCompanies($entity), true)
            ? Company::query()->find((int) $asked['company_id']) : null;

        abort_unless($book instanceof Company, 404);

        /** @var User $reader */
        $reader = $request->user();

        return response()->json(['data' => [
            'company' => ['id' => (int) $book->id, 'name' => $book->displayName(), 'currency' => $book->currency_code],
            'period' => ['from' => $asked['from'], 'to' => $asked['to']],
            'balances' => $balances->of($entity, $book, $asked['from'], $asked['to'], $reader),
            'payments' => $this->register->payments($entity, (int) $book->id, $asked['from'], $asked['to'])->load('jurisdiction', 'authority')
                ->map(static fn (LegalTaxPayment $row): array => self::payment($row))->values()->all(),
            'claims' => $this->register->claims($entity, (int) $book->id, $asked['from'], $asked['to'])->load('jurisdiction', 'authority')
                ->map(static fn (LegalTaxRefundClaim $row): array => self::claim($row))->values()->all(),
            'taxes' => array_map(static fn (string $tax): array => [
                'key' => $tax, 'label' => TaxDomain::label($tax), 'label_ar' => TaxDomain::labelAr($tax),
            ], TaxDomain::CHARGED),
        ]]);
    }

    public function storePayment(Request $request, LegalEntity $entity): JsonResponse
    {
        [$row, $problems] = $this->register->recordPayment($entity, $request->validate([
            ...self::liabilityRules(),
            'paid_on' => ['required', 'date_format:Y-m-d'],
            'reference' => ['required', 'string', 'max:160'],
            'document_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]), $this->by($request));

        return $row instanceof LegalTaxPayment
            ? response()->json(['data' => ['id' => (int) $row->id]], 201)
            : $this->refused($problems);
    }

    /** Taken off with a reason. The row stays, with who took it off. */
    public function withdrawPayment(Request $request, LegalTaxPayment $payment): JsonResponse
    {
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'min:12', 'max:2000']])['reason'];

        return $this->register->withdrawPayment($payment, $reason, $this->by($request))
            ? response()->json(null, 204)
            : response()->json(['message' => app()->getLocale() === 'ar' ? 'أُزيل هذا السداد من قبل.' : 'This payment was already taken off.'], 409);
    }

    public function addPaper(Request $request, LegalTaxPayment $payment): JsonResponse
    {
        $document = (int) $request->validate(['document_id' => ['required', 'integer']])['document_id'];
        $problems = $this->register->addPaper($payment, $document, $this->by($request));

        return $problems === [] ? response()->json(null, 204) : $this->refused($problems);
    }

    public function storeClaim(Request $request, LegalEntity $entity): JsonResponse
    {
        [$row, $problems] = $this->register->openClaim($entity, $request->validate([
            ...self::liabilityRules(),
            'basis' => ['required', 'string', 'min:12', 'max:4000'],
            'correspondence_id' => ['nullable', 'integer'],
        ]), $this->by($request));

        return $row instanceof LegalTaxRefundClaim
            ? response()->json(['data' => ['id' => (int) $row->id, 'state' => $row->state()]], 201)
            : $this->refused($problems);
    }

    public function storeStep(Request $request, LegalTaxRefundClaim $claim): JsonResponse
    {
        $problems = $this->register->recordStep($claim, $request->validate([
            'state' => ['required', Rule::in(LegalTaxRefundStep::STATES)],
            'happened_on' => ['required', 'date_format:Y-m-d'],
            'amount' => ['nullable', 'decimal:0,6', 'min:0', 'max:'.self::WIDEST],
            'reference' => ['nullable', 'string', 'max:160'],
            'document_id' => ['nullable', 'integer'],
            'correspondence_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]), $this->by($request));

        return $problems === []
            ? response()->json(['data' => ['id' => (int) $claim->id, 'state' => $claim->fresh('steps')->state()]], 201)
            : $this->refused($problems);
    }

    /** @return array<string, list<mixed>> */
    private static function liabilityRules(): array
    {
        return [
            'company_id' => ['required', 'integer'],
            'jurisdiction_id' => ['required', 'integer', 'exists:jurisdictions,id'],
            'authority_id' => ['nullable', 'integer'],
            'tax' => ['required', Rule::in(TaxDomain::CHARGED)],
            'period_from' => ['required', 'date_format:Y-m-d'],
            'period_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_from'],
            'amount' => ['required', 'decimal:0,6', 'min:0', 'max:'.self::WIDEST],
            'currency' => ['required', ...Currency::codeRules()],
        ];
    }

    /** @return array<string, mixed> */
    private static function payment(LegalTaxPayment $row): array
    {
        return [
            ...self::about($row),
            'paid_on' => $row->paid_on->toDateString(),
            'reference' => $row->reference,
            'paper' => self::paper($row->document_id, $row->document),
            'note' => $row->note,
        ];
    }

    /** @return array<string, mixed> */
    private static function claim(LegalTaxRefundClaim $row): array
    {
        $state = $row->state();

        return [
            ...self::about($row),
            'basis' => $row->basis,
            'state' => $state,
            'state_label' => LegalTaxRefundStep::describe($state)['en'],
            'state_label_ar' => LegalTaxRefundStep::describe($state)['ar'],
            'may_become' => array_map(static fn (string $next): array => [
                'state' => $next,
                'label' => LegalTaxRefundStep::describe($next)['en'],
                'label_ar' => LegalTaxRefundStep::describe($next)['ar'],
                'needs_an_amount' => in_array($next, LegalTaxRefundStep::STATES_AN_AMOUNT, true),
                'needs_a_reason' => in_array($next, [LegalTaxRefundStep::REFUSED, LegalTaxRefundStep::DROPPED], true),
            ], LegalTaxRefundStep::TRANSITIONS[$state] ?? []),
            'correspondence' => $row->correspondence === null ? null : [
                'id' => (int) $row->correspondence->id,
                'subject' => $row->correspondence->subject,
                'subject_ar' => $row->correspondence->subject_ar,
                'reference' => $row->correspondence->authority_reference,
            ],
            'steps' => $row->steps->map(static fn (LegalTaxRefundStep $step): array => [
                'state' => $step->state,
                'label' => LegalTaxRefundStep::describe($step->state)['en'],
                'label_ar' => LegalTaxRefundStep::describe($step->state)['ar'],
                'happened_on' => $step->happened_on->toDateString(),
                'amount' => $step->amount === null ? null : Money::of((string) $step->amount, (string) $row->currency_code)->toResponseString(),
                'reference' => $step->reference,
                'paper' => self::paper($step->document_id, $step->document),
                'note' => $step->note,
                'recorded_by' => $step->recorder?->signInLabel(),
            ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private static function about(LegalTaxPayment|LegalTaxRefundClaim $row): array
    {
        return [
            'id' => (int) $row->id,
            'place' => ['id' => $row->jurisdiction_id, 'name' => $row->jurisdiction?->name, 'name_ar' => $row->jurisdiction?->name_ar],
            'authority' => $row->authority === null ? null : ['id' => (int) $row->authority->id, 'name' => $row->authority->name, 'name_ar' => $row->authority->name_ar],
            'tax' => $row->tax_domain,
            'label' => TaxDomain::label((string) $row->tax_domain),
            'label_ar' => TaxDomain::labelAr((string) $row->tax_domain),
            'period' => ['from' => $row->period_from->toDateString(), 'to' => $row->period_to->toDateString()],
            'amount' => $row->money()->toResponseString(),
            'currency' => $row->currency_code,
            'recorded_by' => $row->recorder?->signInLabel(),
            'recorded_at' => $row->recorded_at->toIso8601String(),
        ];
    }

    /**
     * The paper behind it. One this reader may not open is said to be there and to be closed to them.
     *
     * @return array{id: ?int, title: ?string, title_ar: ?string, withheld: bool}|null
     */
    private static function paper(?int $id, ?LegalDocument $document): ?array
    {
        return $id === null ? null : [
            'id' => $document === null ? null : (int) $document->id,
            'title' => $document?->title,
            'title_ar' => $document?->title_ar,
            'withheld' => $document === null,
        ];
    }

    private function by(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    /** @param  list<string>  $problems */
    private function refused(array $problems): JsonResponse
    {
        $said = ProblemSentences::explain(self::PROBLEMS, ['This could not be recorded as it was given.', 'تعذّر تسجيل هذا بالصورة المذكورة.'], $problems);

        return response()->json([
            'message' => implode(' ', array_column($said, app()->getLocale() === 'ar' ? 'ar' : 'en')),
            'problems' => $problems,
            'details' => $said,
        ], 422);
    }
}
