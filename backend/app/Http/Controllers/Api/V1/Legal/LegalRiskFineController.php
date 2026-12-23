<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Modules\ProblemWords;
use App\Domain\Legal\Risk\FinePayments;
use App\Domain\Legal\Risk\RiskDisclosure;
use App\Domain\Legal\Risk\RiskFines;
use App\Domain\Legal\Risk\RiskProblems;
use App\Domain\Legal\Tax\FinesOnTaxes;
use App\Domain\Legal\Tax\TaxSettlementWords;
use App\Http\Controllers\Controller;
use App\Http\Support\NamedAsProof;
use App\Http\Support\RiskFineView;
use App\Http\Support\Words;
use App\Models\LegalCost;
use App\Models\LegalEntity;
use App\Models\LegalRisk;
use App\Models\LegalRiskFine;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What an authority decided about the fine of a risk, what was paid of it, and which tax it is on.
 *
 * All of it is a person putting on record what already happened. Nothing here pays a fine or answers an
 * authority. Less than what counts as imposed waits for a second person, on the approvals routes.
 */
final class LegalRiskFineController extends Controller
{
    public function __construct(
        private readonly FinesOnTaxes $decisions,
        private readonly RiskFines $fines,
        private readonly FinePayments $payments,
        private readonly RiskFineView $view,
        private readonly NamedAsProof $proof,
    ) {}

    /** What there is to choose from: books, taxes and places, penalties and payments no risk names yet. */
    public function show(Request $request, LegalEntity $entity, LegalRisk $risk): JsonResponse
    {
        $this->belongsTo($risk, $entity);
        $reader = $this->user($request);

        return response()->json(['data' => $this->view->offer($risk, RiskDisclosure::visibleTo($reader), $reader)]);
    }

    /** Record what was decided: how much, on which day, by which paper, and on which tax where it is on one. */
    public function store(Request $request, LegalEntity $entity, LegalRisk $risk): JsonResponse
    {
        $this->belongsTo($risk, $entity);

        // A penalty that is on a tax already has its amount and its day.
        $needed = ['required_without:legal_tax_liability_event_id', 'nullable'];
        $figures = LegalTaxSettlementController::liabilityRules($entity);
        $said = $request->validate([
            'amount' => [...$needed, ...array_diff($figures['amount'], ['required'])],
            'currency' => [...$needed, ...array_filter($figures['currency'], static fn (mixed $rule): bool => $rule !== 'required')],
            'decided_on' => [...$needed, 'date_format:Y-m-d'],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:160'],
            'reason' => ['required', 'string', 'min:12', 'max:4000'],
            'document_id' => ['nullable', 'integer'],
            'correspondence_id' => ['nullable', 'integer'],
            'paper' => ['nullable', 'string', 'max:255'],
            'legal_case_id' => ['nullable', 'integer'],
            ...self::taxRules($entity),
        ]);
        [$tax, $penalty] = self::owedOn($said);

        if (($tax !== null || $penalty !== null || $this->fines->standing($risk)?->on_tax_register === true) && ! $this->recordsOnTaxes($request)) {
            return self::refused(['not_the_tax_registers']);
        }

        $kept = [
            ...($this->proof->opensPaper($said['document_id'] ?? null) ? [] : ['unknown:document_id']),
            ...($this->proof->opensLetter($said['correspondence_id'] ?? null) ? [] : ['unknown:correspondence_id']),
        ];

        if ($kept !== []) {
            return self::refused($kept);
        }

        [$fine, $problems] = $this->decisions->decide($risk, $said, $tax, $penalty, $this->user($request));

        return $fine === null ? self::refused($problems) : $this->told($request, $risk, waits: $fine->state === LegalRiskFine::WAITING);
    }

    /** Record what was paid of it, or say of a penalty among the legal costs that it paid this one. */
    public function pay(Request $request, LegalEntity $entity, LegalRisk $risk): JsonResponse
    {
        $this->belongsTo($risk, $entity);

        [$cost, $problems] = $this->payments->pay($risk, $request->validate([
            'legal_cost_id' => ['nullable', 'integer'],
            'amount' => ['required_without:legal_cost_id', 'nullable', 'string', 'max:32'],
            'paid_on' => ['required_without:legal_cost_id', 'nullable', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:160'],
        ]), $this->user($request));

        return $cost === null ? self::refused($problems) : $this->told($request, $risk);
    }

    /** What was put down as paying it paid something else. The cost stays where it is. */
    public function loosen(Request $request, LegalEntity $entity, LegalRisk $risk, LegalCost $cost): JsonResponse
    {
        $this->belongsTo($risk, $entity);
        abort_unless((int) $cost->legal_entity_id === (int) $entity->id, 404);

        [$loose, $problems] = $this->payments->loosen($risk, $cost, $this->user($request));

        return $loose === null ? self::refused($problems) : $this->told($request, $risk, 200);
    }

    /** It turns out to be a fine on a tax, so it is owed on the register of that tax from now on. */
    public function putOnItsTax(Request $request, LegalEntity $entity, LegalRisk $risk): JsonResponse
    {
        $this->belongsTo($risk, $entity);
        $rules = self::taxRules($entity);
        $rules['tax'] = ['required_without:legal_tax_liability_event_id', ...$rules['tax']];
        [$tax, $penalty] = self::owedOn($request->validate($rules));

        if (! $this->recordsOnTaxes($request)) {
            return self::refused(['not_the_tax_registers']);
        }

        [$fine, $problems] = $this->decisions->carry($risk, $tax, $penalty, $this->user($request));

        return $fine === null ? self::refused($problems) : $this->told($request, $risk);
    }

    /** @return array<string, list<mixed>> the tax a fine is on, or the penalty it already is there */
    private static function taxRules(LegalEntity $entity): array
    {
        $rules = ['legal_tax_liability_event_id' => ['nullable', 'integer'], 'tax' => ['nullable', 'array']];

        foreach (array_diff_key(LegalTaxSettlementController::liabilityRules($entity), ['amount' => 0, 'currency' => 0]) as $field => $asked) {
            $rules['tax.'.$field] = array_map(static fn (mixed $rule): mixed => match ($rule) {
                'required' => 'required_with:tax',
                'after_or_equal:period_from' => 'after_or_equal:tax.period_from',
                default => $rule,
            }, $asked);
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $said
     * @return array{0: array<string, mixed>|null, 1: int|null}
     */
    private static function owedOn(array $said): array
    {
        $penalty = $said['legal_tax_liability_event_id'] ?? null;

        return [$penalty === null && ($said['tax'] ?? []) !== [] ? $said['tax'] : null, $penalty === null ? null : (int) $penalty];
    }

    private function recordsOnTaxes(Request $request): bool
    {
        return $this->user($request)->hasPermission(Permissions::TAX_PREPARE_CALCULATIONS);
    }

    /** The fine as it is now. What waits for somebody else has changed nothing yet, and the answer says so. */
    private function told(Request $request, LegalRisk $risk, int $status = 201, bool $waits = false): JsonResponse
    {
        $reader = $this->user($request);

        return response()->json([
            'data' => $this->view->of($risk->refresh(), RiskDisclosure::visibleTo($reader), $reader),
            ...($waits ? ['meta' => ['waits' => Words::text('legal_matters.fine_waits')]] : []),
        ], $status);
    }

    private function belongsTo(LegalRisk $risk, LegalEntity $entity): void
    {
        abort_unless((int) $risk->legal_entity_id === (int) $entity->id, 404);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    /**
     * In the words of whichever register refused.
     *
     * @param  list<string>  $problems
     */
    private static function refused(array $problems): JsonResponse
    {
        return response()->json([
            'error' => 'unprocessable',
            'problems' => $problems,
            'details' => array_merge(...array_map(static fn (string $problem): array => match (true) {
                RiskProblems::knows($problem) => RiskProblems::explain([$problem]),
                TaxSettlementWords::knows($problem) => TaxSettlementWords::explain([$problem]),
                default => ProblemWords::explain([$problem]),
            }, $problems)),
        ], 422);
    }
}
