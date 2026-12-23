<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\Tax\CreditsApplied;
use App\Domain\Legal\Tax\TaxCredits;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxType;
use App\Models\LegalEntity;
use App\Models\LegalTaxCredit;
use App\Models\User;
use App\Providers\Legal\TaxWithheldAbroad;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The credits a legal entity claims against its taxes — V4 §10, R10.16.
 *
 * The engine is {@see TaxCredits}, and what the three registers have in common on the wire, the
 * permissions included, is {@see LegalTaxLedgerController}'s. What a credit does to a computed
 * liability is {@see CreditsApplied}'s and is served on the tax position itself, beside the figure
 * it reduces.
 */
class LegalTaxCreditController extends LegalTaxLedgerController
{
    /** Three years. Longer is a mistyped year, and every document in it would be read. */
    private const LONGEST = 1096;

    public function __construct(
        private readonly TaxCredits $credits,
        private readonly TaxWithheldAbroad $abroad,
        private readonly ReadableBooks $books,
    ) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        /** @var User $reader */
        $reader = $request->user();

        return response()->json([
            'data' => $this->credits->for(
                $entity,
                mayReadTheBooks: TaxDisclosure::visibleTo($reader)->recorded,
                mayReadNames: $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES),
            ),
            'meta' => [
                'is_estimate' => true,
                'eligibility_note' => __('legal.credit_reduces_nothing_until_it_is_settled'),
                'tax_types' => $this->taxes(),
                'statuses' => LegalTaxCredit::STATUSES,
                'eligibilities' => LegalTaxCredit::ELIGIBILITIES,
                'taxed_on' => LegalTaxCredit::TAXED_ON,
                // A credit for tax paid in another country comes off a tax on a profit and off no other.
                'taxes_on_a_profit' => array_values(array_filter($this->taxes(), TaxType::bearsLosses(...))),
            ],
        ]);
    }

    /**
     * Tax that customers in other countries held back in a period, by country, with what of it is on the
     * register already. It is what the books recorded, document by document, and is refused whole to
     * whoever may not see that.
     */
    public function withheldAbroad(Request $request, LegalEntity $entity): JsonResponse
    {
        /** @var User $reader */
        $reader = $request->user();
        self::demandTheRecord($reader);

        $asked = $request->validate([
            'company_id' => ['nullable', 'integer'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.date('Y-m-d', (int) strtotime($request->string('from').' +'.self::LONGEST.' days'))],
        ], ['to.before_or_equal' => __('legal.tax_position_period_is_too_long')]);
        $book = $this->books->chosen($entity, $asked['company_id'] ?? null);

        abort_if($book === null, 404);

        $mayReadNames = $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES);

        return response()->json([
            'data' => $this->abroad->of($entity, $book, $asked['from'], $asked['to'], $mayReadNames),
            'meta' => [
                'names_withheld' => ! $mayReadNames,
                'may_propose' => $reader->hasPermission(Permissions::TAX_PREPARE_CALCULATIONS),
                'eligibilities' => LegalTaxCredit::ELIGIBILITIES,
                'note' => __('legal.withheld_abroad.note', locale: 'en'),
                'note_ar' => __('legal.withheld_abroad.note', locale: 'ar'),
            ],
        ]);
    }

    /** One country's documents put on the register as one credit, with the paper that proves it. */
    public function storeWithheldAbroad(Request $request, LegalEntity $entity): JsonResponse
    {
        /** @var User $by */
        $by = $request->user();
        self::demandTheRecord($by);

        // Whose books it is about is looked up before anything else of the request is judged.
        $book = $this->books->one($entity, (int) $request->validate(['company_id' => ['required', 'integer']])['company_id']);

        abort_if($book === null, 404);

        $input = $request->validate([
            'country' => ['required', 'string', 'size:2'],
            'documents' => ['required', 'array', 'min:1', 'max:'.TaxWithheldAbroad::MOST],
            'documents.*' => ['integer', 'distinct'],
            'jurisdiction_id' => ['nullable', 'integer'],
            'period_from' => ['required', 'date_format:Y-m-d'],
            'period_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_from'],
            ...array_diff_key($this->claimRules($entity), array_flip(['amount', 'currency_code', 'taxed_in_id', 'taxed_on', 'income_amount'])),
        ]);
        $documents = $this->abroad->chosen($entity, $book, $input['country'], $input['period_from'], $input['period_to'], array_map(intval(...), $input['documents']));

        return $this->written($documents === null ? [null, [TaxCredits::NOT_WITHHELD_THERE]] : $this->credits->proposeWithheld($entity, $documents, $input['country'], [
            ...array_diff_key($input, array_flip(['country', 'documents'])),
            'jurisdiction_id' => $input['jurisdiction_id'] ?? ($this->abroad->claimedIn($entity, $input['period_to'])[0]->id ?? null),
        ], $by), 201);
    }

    /** What a customer held back is a figure of the books, and which document it was on too. */
    private static function demandTheRecord(User $reader): void
    {
        $missing = $reader->firstMissing(TaxDisclosure::RECORDED);

        if ($missing !== null) {
            throw MissingPermission::of($missing, $reader);
        }
    }

    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        return $this->written($this->credits->propose($entity, $this->proposal($request, $entity), $request->user()), 201);
    }

    public function requestApproval(Request $request, LegalTaxCredit $credit): JsonResponse
    {
        return $this->requested($this->credits->requestApproval($credit, $request->user()), 201);
    }

    public function approve(Request $request, LegalTaxCredit $credit): JsonResponse
    {
        return $this->written($this->credits->approve($credit, $request->user(), $this->approvalId($request)), 200);
    }

    public function reject(Request $request, LegalTaxCredit $credit): JsonResponse
    {
        return $this->written($this->credits->reject($credit, $request->user(), $this->note($request)), 200);
    }

    public function withdraw(Request $request, LegalTaxCredit $credit): JsonResponse
    {
        return $this->written($this->credits->withdraw($credit, $request->user(), $this->note($request)), 200);
    }

    public function supersede(Request $request, LegalTaxCredit $credit): JsonResponse
    {
        return $this->written($this->credits->supersede($credit, $this->revision($request, $credit->legalEntity), $request->user()), 201);
    }

    public function requestRelease(Request $request, LegalTaxCredit $credit): JsonResponse
    {
        return $this->requested($this->credits->requestRelease($credit, $request->user(), $this->reason($request)), 201);
    }

    public function release(Request $request, LegalTaxCredit $credit): JsonResponse
    {
        return $this->written($this->credits->release($credit, $request->user(), $this->approvalId($request)), 200);
    }

    protected function refusal(): string
    {
        return (string) __('legal.credit_was_refused');
    }

    protected function taxes(): array
    {
        return TaxType::ALL;
    }

    protected function claimRules(LegalEntity $entity): array
    {
        return [
            'amount' => $this->figureRules(),
            'currency_code' => $this->currencyRules($entity),
            'eligibility' => ['required', 'string', 'in:'.implode(',', LegalTaxCredit::ELIGIBILITIES)],
            'eligibility_basis' => $this->basisRules(),
            'eligibility_basis_ar' => $this->basisRules(),
            'evidence_kind' => ['sometimes', 'nullable', 'string', 'max:64'],
            'evidence_reference' => ['sometimes', 'nullable', 'string', 'max:160'],

            // Tax that was paid in another country: where, on what, out of how much, and the paper of it.
            'taxed_in_id' => ['sometimes', 'nullable', 'integer'],
            'taxed_on' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', LegalTaxCredit::TAXED_ON)],
            'income_amount' => ['sometimes', 'nullable', ...array_slice($this->figureRules(), 1)],
            'document_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }
}
