<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Derived\ThresholdPosition;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Where one legal entity stands against each registration threshold in force — V4 §10.
 *
 * The engine is {@see ThresholdPosition}; this is the date, the permission and the sentences.
 *
 * ## No period, because a threshold has none
 *
 * {@see LegalTaxPositionController} takes a filing period and
 * refuses to default it, because a tax position is *of* a period. A threshold is not: each rule
 * states its own window — twelve rolling months, a fiscal year — and the only question a caller
 * could ask is *as at when*, which is today. So nothing is taken from the caller, and §4's
 * Control Tower is the precedent: an as-at-now figure that accepted a period would imply one it
 * does not have.
 *
 * ## Two grants, and the split is not the tax position's
 *
 * `legal.view` reaches the route **and the limits**, because an approved limit is public legal
 * knowledge: it is already readable through the rule registry, and a reader who may open the
 * compliance centre may see what the law says. The **figure** beside each limit is this
 * business's own turnover, which is a finance disclosure, so it costs `finance.view` — and
 * `crossed` goes with it, because a single bit saying *this business is over 375,000* is the same
 * disclosure in one character.
 *
 * That is deliberately a different split from the tax position's, which uses `finance.view_tax`:
 * there the recorded figure *is* posted tax, and here it is turnover. Each surface costs what the
 * figure it serves costs elsewhere, which is the whole point of §2's rule against a parallel
 * system.
 */
class LegalThresholdController extends Controller
{
    public function __construct(private readonly ThresholdPosition $thresholds) {}

    public function show(Request $request, LegalEntity $entity): JsonResponse
    {
        // `hasPermission`, which is how this platform asks: `can()` goes through Laravel's gate
        // and this codebase registers no ability by that name, so it would answer false for
        // everybody and withhold the figures from the readers entitled to them.
        $mayReadFigures = $request->user()?->hasPermission(Permissions::FINANCE_VIEW) === true;

        return response()->json([
            'data' => $this->thresholds->for($entity, CarbonImmutable::now(), $mayReadFigures),
            'meta' => [
                'crossing_note' => __('legal.threshold_crossing_is_not_an_obligation'),
                'no_forecast_note' => __('legal.threshold_has_no_forecast'),
                'may_read_figures' => $mayReadFigures,
                // What a curator may write a threshold against, so a screen can name a figure it
                // has never seen before without a dictionary entry per key.
                'figures' => DerivedFigure::catalogue(),
            ],
        ]);
    }
}
