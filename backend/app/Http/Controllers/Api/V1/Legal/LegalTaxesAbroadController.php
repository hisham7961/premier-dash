<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Tax\TaxDisclosure;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use App\Models\User;
use App\Providers\Legal\TaxesAbroad;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What an entity's tax comes to in the other places where it is registered for one.
 *
 * Beside the position of its own country and never inside it. An entity registered nowhere else has an
 * empty list, which says that no such registration is on record and not that none is needed.
 */
final class LegalTaxesAbroadController extends Controller
{
    /** Three years. Longer is a mistyped year, and every document in it would be placed. */
    private const LONGEST = 1096;

    public function __invoke(Request $request, LegalEntity $entity, TaxesAbroad $abroad): JsonResponse
    {
        /** @var User $reader */
        $reader = $request->user();
        TaxDisclosure::demandedOf($reader);

        $asked = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.date('Y-m-d', (int) strtotime($request->string('from').' +'.self::LONGEST.' days'))],
        ], ['to.before_or_equal' => __('legal.tax_position_period_is_too_long')]);

        return response()->json([
            'data' => $abroad->of($entity, $asked['from'], $asked['to'], $reader),
            'meta' => ['note' => __('legal.taxes_abroad_note')],
        ]);
    }
}
