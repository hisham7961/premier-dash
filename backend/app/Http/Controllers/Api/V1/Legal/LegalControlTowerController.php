<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Forecast\LegalCostOutlook;
use App\Domain\Legal\ControlTower;
use App\Domain\Legal\Tower\MadeOf;
use App\Http\Controllers\Controller;
use App\Http\Support\AmountInWords;
use App\Models\LegalEntity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * How the companies in view stand with the law, in figures.
 *
 * Reading costs `legal.view`. The amounts cost `legal.view_financial_exposure` as well, and a reader
 * without it gets `not_permitted` on each of them by name: a figure that vanishes reads as nought.
 *
 * The group and one company are the same request. The company selector decides which companies are in
 * view and the figures are worked out over those, so there is one set of definitions and not two. A
 * place, `jurisdiction_id`, means that place and everything inside it.
 *
 * Nothing is kept between requests. A figure held back for an hour can disagree with the list it
 * stands above.
 */
class LegalControlTowerController extends Controller
{
    public function __construct(
        private readonly ControlTower $tower,
        private readonly LegalCostOutlook $outlook,
        private readonly AmountInWords $words,
    ) {}

    /** Every figure with its state, its reason where there is none, and what it was read from. */
    public function show(Request $request): JsonResponse
    {
        $place = self::place($request);
        $reader = $request->user();
        $maySeeExposure = self::seesExposure($request);

        return response()->json([
            'data' => $this->tower->figures(
                null,
                $maySeeExposure,
                // The legal module may not reach the forecast engine, so the line is fitted here and
                // handed in as a figure of its own. It never meets the two costs on record.
                $maySeeExposure ? $this->legalCostForecast($place) : null,
                $reader,
                $place,
            ),
            'meta' => [
                'coverage_note' => __('legal.tower_no_coverage_is_not_compliance'),
                'score_note' => __('legal.tower_score_publishes_its_denominator'),
                'due_soon_days' => ControlTower::DUE_SOON_DAYS,
                'legal_cost_note' => __('legal.costs_are_never_one_number'),
            ],
        ]);
    }

    /** What wants somebody, in a few lines, for a dashboard that is about something else. */
    public function brief(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->tower->inShort($request->user())]);
    }

    /**
     * What one amount of one company is made of: each part with the records it rests on, by the names
     * this reader may see and the page each is read on.
     */
    public function behind(Request $request, LegalEntity $entity, string $amount): JsonResponse
    {
        abort_unless(isset(MadeOf::AMOUNTS[$amount]), 404);

        return response()->json(['data' => $this->words->of(
            $this->tower->behind($amount, $entity, self::seesExposure($request), $request->user(), self::place($request)),
            $request->user(),
        )]);
    }

    private static function place(Request $request): ?int
    {
        $only = $request->validate(['jurisdiction_id' => ['sometimes', 'nullable', 'integer', 'min:1']]);

        return isset($only['jurisdiction_id']) ? (int) $only['jurisdiction_id'] : null;
    }

    private static function seesExposure(Request $request): bool
    {
        // Not `can()`: that asks Laravel's gate, which knows none of these permissions by name.
        return $request->user()?->hasPermission(Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE) === true;
    }

    /** Null where there is no one set of books to project: the tower says which reason applies. */
    private function legalCostForecast(?int $place): ?Metric
    {
        $basis = $this->tower->legalCostHistory(placeId: $place);

        return $basis === null || $basis['history'] === [] ? null : $this->outlook->project(
            $basis['history'],
            $basis['currency'],
            3,
            $basis['months_without_a_rate'],
        );
    }
}
