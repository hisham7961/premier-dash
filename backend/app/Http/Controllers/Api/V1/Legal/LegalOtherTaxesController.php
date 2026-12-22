<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Tax\OtherTaxPosition;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxType;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use App\Providers\Legal\ProfitTaxStated;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Withholding, payroll, customs and corporate income over one period — V4 §10's other tax types.
 *
 * The engine is {@see OtherTaxPosition}; this is the period, the permission and the sentences.
 * The sales tax has its own route, because it has a recorded figure to compare its estimate
 * against and none of these has anything of the kind.
 *
 * ## Most of this endpoint's job is to say no clearly
 *
 * Payroll and customs cannot be measured from this platform's records at all, and the payload says
 * which record is missing rather than returning nought or omitting them. The second would be worse:
 * a tax absent from a payload reads as a tax with nothing owed, and §10 asks for the other tax
 * types precisely so that somebody can see where they stand on each. The tax on profit is worked
 * out from one set of books, by {@see ProfitTaxStated}.
 *
 * The rules in force are listed for every tax, measurable or not. "This jurisdiction states a
 * payroll rate and this platform cannot apply it" is a different sentence from "no payroll rule
 * exists", and the reader deciding whether to call an accountant needs the right one.
 *
 * ## The same two grants, for the same reasons
 *
 * `legal.view` reaches the route; the base costs `finance.view_tax` and the estimate
 * `legal.view_financial_exposure`, exactly as the sales-tax position charges for them. A reader
 * holding neither is refused rather than served a body of refusals.
 */
class LegalOtherTaxesController extends Controller
{
    public function __construct(
        private readonly OtherTaxPosition $position,
        private readonly ProfitTaxStated $onProfit,
    ) {}

    public function show(Request $request, LegalEntity $entity): JsonResponse
    {
        $disclosure = TaxDisclosure::visibleTo($request->user());

        if (! $disclosure->allowsAnything()) {
            return response()->json([
                'message' => __('legal.tax_position_needs_a_figure_permission'),
            ], 403);
        }

        $period = $this->period($request);
        $data = $this->position->for($entity, $period['from'], $period['to'], $disclosure);
        $data['taxes'][TaxType::CORPORATE_INCOME] = $this->onProfit->fill(
            $data['taxes'][TaxType::CORPORATE_INCOME], $entity, $period['from'], $period['to'], $request->user(),
        );

        return response()->json([
            'data' => $data,
            'meta' => [
                'estimate_note' => __('legal.other_taxes_estimate_is_not_a_filing'),
                // The sentence this endpoint exists to carry. Without it a reader sees most of
                // these reported as unavailable and concludes the sync is broken, which it is not.
                'unmeasured_note' => __('legal.other_taxes_some_bases_are_not_mirrored'),
                'withholding_note' => __('legal.other_taxes_residence_is_approximated_by_country'),
                'may_read_recorded' => $disclosure->recorded,
                'may_read_modelled' => $disclosure->modelled,
            ],
        ]);
    }

    /**
     * @return array{from: string, to: string}
     *
     * @throws ValidationException
     */
    private function period(Request $request): array
    {
        $validated = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $from = CarbonImmutable::parse($validated['from']);
        $to = CarbonImmutable::parse($validated['to']);

        if ($from->diffInDays($to) > 1096) {
            throw ValidationException::withMessages([
                'to' => __('legal.tax_position_period_is_too_long'),
            ]);
        }

        return ['from' => $validated['from'], 'to' => $validated['to']];
    }
}
