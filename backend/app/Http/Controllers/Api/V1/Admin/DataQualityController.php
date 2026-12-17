<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Access\CompanyContext;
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
            'connection_id' => ['sometimes', 'integer', 'exists:odoo_connections,id'],
            'company_ids' => ['sometimes', 'array'],
            'company_ids.*' => ['integer'],
            'checks' => ['sometimes', 'array'],
            'checks.*' => [Rule::in(QualityRegistry::keys())],
        ]);

        $user = $request->user();
        $resolved = $this->companies->resolve($user, $data['company_ids'] ?? []);

        $scope = QualityScope::of($user, $resolved->ids(), $data['connection_id'] ?? null);
        $report = QualityCenter::make()->report($scope, $data['checks'] ?? null);

        return response()->json([
            'data' => $report,
            'meta' => [
                'conditions' => QualityRegistry::conditions(),
                'note' => 'Every condition V3 §30 names is evaluated here against the mirror and '
                    .'the records the synchronisation and the reconciliation wrote down. Odoo is '
                    .'not contacted, and no quality percentage is published — see methodology.',
            ],
        ]);
    }
}
