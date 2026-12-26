<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Facts;

use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Fabric\Keep\Forget;
use App\Domain\Fabric\Keep\Limit;
use App\Domain\Fabric\Keep\Retention;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\ChooseKeepingRequest;
use App\Http\Requests\Enterprise\ForgetPersonRequest;
use Illuminate\Http\JsonResponse;

/** For how long one company keeps what its sources told, and forgetting somebody who asked for it. */
final class KeepingController extends Controller
{
    public function __construct(private readonly EnterpriseScope $scope, private readonly Retention $retention) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => array_map(self::told(...), $this->retention->limits((int) $this->scope->company()->id))]);
    }

    public function choose(ChooseKeepingRequest $request): JsonResponse
    {
        $dataset = (string) $request->route('dataset');
        abort_unless(isset(Datasets::all()[$dataset]), 404);
        $company = $this->scope->company();
        $days = $request->validated('days');
        $this->retention->choose($company, $dataset, $days === null ? null : (int) $days, $request->validated('why'), $request->user());

        return response()->json(['data' => self::told($this->retention->limit((int) $company->id, $dataset))]);
    }

    /** Nothing of whom it was about is in the answer, and nothing of it is kept. */
    public function forget(ForgetPersonRequest $request, Forget $forget): JsonResponse
    {
        return response()->json(['data' => ['rows' => $forget->person($this->scope->company(), $request->validated('kind'), $request->validated('value'), $request->user())]]);
    }

    /** @return array<string, mixed> */
    private static function told(Limit $limit): array
    {
        return [
            'dataset' => $limit->dataset,
            'name' => (string) __('enterprise_facts.datasets.'.$limit->dataset, [], 'en'),
            'name_ar' => (string) __('enterprise_facts.datasets.'.$limit->dataset, [], 'ar'),
            // Empty is without an end.
            'days' => $limit->days,
            'whose' => $limit->whose,
            'chosen' => $limit->own,
            'chosen_by' => $limit->setBy,
            'chosen_at' => $limit->setAt?->toIso8601String(),
        ];
    }
}
