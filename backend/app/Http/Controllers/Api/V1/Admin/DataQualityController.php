<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Access\CompanyContext;
use App\Domain\Intelligence\FigureNames;
use App\Domain\Quality\Finding;
use App\Domain\Quality\KeptFindings;
use App\Domain\Quality\QualityCenter;
use App\Domain\Quality\QualityRegistry;
use App\Domain\Quality\QualityScope;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * V3 §30's Data Quality Center, in three views that are one code path.
 *
 * `GET data-quality` with no arguments is the global view: every condition over every company the
 * reader holds. Add `connection_id` for the per-connection view, `company_ids` for an independent
 * company view. §30 asks for all three and they differ only in the scope handed to the checks, so
 * there is no second query path that could resolve the boundary differently from the first.
 *
 * Nothing here calls Odoo. The checks read the mirror and the records the sync and the
 * reconciliation wrote down, so opening this page costs the owner's ERP nothing at all — which is
 * what makes it safe to be the page an owner refreshes when a figure looks wrong.
 */
final class DataQualityController extends Controller
{
    public function __construct(private readonly CompanyContext $companies) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            // One of theirs. Whether there is an account with another number is not said.
            'connection_id' => ['sometimes', 'integer', Rule::in($this->companies->administeredConnectionIds())],
            'checks' => ['sometimes', 'array'],
            'checks.*' => [Rule::in(QualityRegistry::keys())],
        ]);

        $user = $request->user();

        // The scope is the one the middleware already resolved from `?companies=`, read and not
        // recomputed. Resolving it again here would be the same call with one check missing: a
        // direct `resolve()` intersects with the user's grants but never asks ScopeSelection
        // whether this reader may combine companies at all, so a second spelling of the scope
        // would be a way around §8's permission for anyone holding `admin.view_sync_health`.
        $scope = QualityScope::of($user, $this->companies->ids(), isset($data['connection_id']) ? (int) $data['connection_id'] : null);
        $report = QualityCenter::make()->report($scope, $data['checks'] ?? null);

        // The figures a finding spoils go by the names they have on every page, and never by their ids.
        foreach (['confirmed', 'warnings', 'unknowns', 'healthy'] as $group) {
            $report[$group] = array_map(static fn (Finding $finding): array => [
                ...$finding->jsonSerialize(), 'affected_figures' => FigureNames::listed($finding->affectedMetrics),
            ], $report[$group]);
        }

        return response()->json([
            'data' => $report,
            'meta' => [
                'conditions' => QualityRegistry::conditions(),
                'note' => 'Every condition listed here is evaluated against the mirror and the '
                    .'records the synchronisation and the reconciliation wrote down. Odoo is not '
                    .'contacted, and no quality percentage is published — see methodology.',
                // Both languages, like every other note this API returns. Without the Arabic the
                // screen printed an English paragraph at the foot of an Arabic page, which is
                // the one place on it a reader was told how the page works.
                'note_ar' => 'تُقيَّم كل حالة مدرجة هنا مقابل المرآة والسجلات التي كتبتها '
                    .'المزامنة والمطابقة. ولا يُتصل بأودو، ولا تُنشر نسبة جودة — انظر المنهجية.',
            ],
        ]);
    }

    /**
     * Work the findings out now, for whoever may see them, one turn at a time.
     *
     * Asking while a turn is under way starts no second one, and is no mistake: the answer says that it is
     * under way.
     */
    public function again(Request $request, KeptFindings $kept): JsonResponse
    {
        $data = $request->validate([
            'connection_id' => ['sometimes', 'integer', Rule::in($this->companies->administeredConnectionIds())],
        ]);
        $scope = QualityScope::of($request->user(), $this->companies->ids(), isset($data['connection_id']) ? (int) $data['connection_id'] : null);

        $kept->again($scope);

        return response()->json(['data' => $kept->standing($scope)], 202);
    }
}
