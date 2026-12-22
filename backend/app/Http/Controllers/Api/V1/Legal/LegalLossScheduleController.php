<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Tax\LossSchedule;
use App\Domain\Legal\Tax\TaxType;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A legal entity's tax losses, period by period — V4 §10, R10.17.
 *
 * The engine is {@see LossSchedule}. It is read and never written: there is no balance to correct
 * here, only the results it starts from, and those are on a register of their own
 * ({@see LegalTaxPeriodResultController}).
 */
class LegalLossScheduleController extends Controller
{
    public function __construct(private readonly LossSchedule $schedule) {}

    public function show(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate([
            'tax_type' => ['required', 'string', 'in:'.implode(',', TaxType::BEARS_LOSSES)],

            // The entity's own where it has one. A business that answers to two has a schedule in
            // each, and neither is the other's.
            'jurisdiction_id' => [
                $entity->jurisdiction_id === null ? 'required' : 'sometimes',
                'integer',
                'exists:jurisdictions,id',
            ],

            // Not defaulted to today: with nothing asked for, every recorded period is walked.
            'up_to' => ['sometimes', 'date_format:Y-m-d'],
        ]);

        return response()->json([
            'data' => $this->schedule->for(
                $entity,
                (int) ($asked['jurisdiction_id'] ?? $entity->jurisdiction_id),
                $asked['tax_type'],
                $asked['up_to'] ?? null,
            ),
            'meta' => [
                'is_estimate' => true,
                'schedule_note' => __('legal.loss_schedule_is_not_a_return'),
                'result_note' => __('legal.period_result_is_not_accounting_profit'),
                'tax_types' => TaxType::BEARS_LOSSES,
            ],
        ]);
    }
}
