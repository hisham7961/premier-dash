<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Forecast\LegalCostOutlook;
use App\Domain\Legal\ControlTower;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * §4's Control Tower, as figures rather than as a screen.
 *
 * Reading costs `legal.view`, on the group. The three money figures §4 names — estimated tax
 * liability, potential penalty exposure and the legal cost forecast — cost
 * `legal.view_financial_exposure` as well, and a reader without it gets `not_permitted` on those
 * three by name — never a silently shorter list, because a figure that vanishes reads as a figure
 * that is zero. The other unmeasured figures are not money and the permission does not reach them.
 *
 * ## Group and company are the same request
 *
 * §4 asks for "group and company views over the same legal data services". They are the same route:
 * the company selector already decides which companies are in scope, `LegalEntityScope` turns that
 * into which entities, and the figures are computed over whatever that leaves. `?companies=all` is
 * the group view and a single company is the company view, which is how every other read in this
 * platform already works. A second endpoint would be a second set of definitions to keep in step.
 *
 * ## Nothing here is cached
 *
 * A cached compliance figure is a stored one with a shorter life, and §4's rule is about what the
 * number *means*, not how fresh it is. The queries are counts and grouped counts over one tenant's
 * obligations; if that ever becomes slow the fix is an index, not a snapshot that can disagree with
 * the list it sits above.
 */
class LegalControlTowerController extends Controller
{
    public function __construct(
        private readonly ControlTower $tower,
        private readonly LegalCostOutlook $outlook,
    ) {}

    /**
     * Every §4 indicator, each with its state, its reason where it has none, and its denominator.
     */
    public function show(Request $request): JsonResponse
    {
        // `hasPermission`, which is how this platform asks — `can()` goes through Laravel's gate and
        // this codebase registers no ability by that name, so it would answer false for everybody and
        // the figures would be withheld from the readers entitled to them.
        $maySeeExposure = $request->user()?->hasPermission(Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE) === true;

        $figures = $this->tower->figures(
            null,
            $maySeeExposure,
            // R4.18's third figure. This action is the composition root: the Control Tower reads the
            // recorded spend and answers which currency and which months it covers, and the forecast
            // engine — which §2 does not let the Legal module import — fits the line here. The
            // projection comes back as its own `Metric` and is published under its own key, so the
            // two recorded figures and the estimate are never one number.
            $maySeeExposure ? $this->legalCostForecast() : null,
        );

        return response()->json([
            'data' => [
                'as_of' => $figures['as_of'],
                // Ahead of every figure and present when it is empty, so no client can print the
                // score without having been handed what the score does not say.
                'confirmed_critical' => $figures['confirmed_critical'],
                'scope' => $figures['scope'],
                'figures' => $figures['figures'],
            ],
            'meta' => [
                // The sentence §4 asks be published, on the screen rather than only in the tracker.
                'coverage_note' => __('legal.tower_no_coverage_is_not_compliance'),
                'score_note' => __('legal.tower_score_publishes_its_denominator'),
                'due_soon_days' => ControlTower::DUE_SOON_DAYS,
                'legal_cost_note' => __('legal.costs_are_never_one_number'),
            ],
        ]);
    }

    /**
     * The projection, or null where there is no single set of books to project.
     *
     * Null rather than an unavailable `Metric`: the Control Tower already holds the two sentences
     * that say which of the reasons applies, in both languages, beside the recorded figures it
     * withheld for the same cause. A second wording invented here would drift from those.
     */
    private function legalCostForecast(): ?Metric
    {
        $basis = $this->tower->legalCostHistory();

        if ($basis === null || $basis['history'] === []) {
            return null;
        }

        return $this->outlook->project(
            $basis['history'],
            $basis['currency'],
            3,
            $basis['months_without_a_rate'],
        );
    }
}
