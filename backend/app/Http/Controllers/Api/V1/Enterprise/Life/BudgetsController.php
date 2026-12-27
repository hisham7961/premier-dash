<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Life;

use App\Domain\Connect\Life\Budgets;
use App\Http\Controllers\Api\V1\Enterprise\Wire\SaysWhyNot;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Life\BudgetRequest;
use App\Http\Resources\Enterprise\LifeOfAnAccount;
use App\Models\ConnectAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What asking an account may cost in a month: said by one person, approved by another, ended by either. */
final class BudgetsController extends Controller
{
    use SaysWhyNot;

    public function __construct(private readonly Budgets $budgets, private readonly LifeOfAnAccount $life) {}

    public function show(int $entity, ConnectAccount $account): JsonResponse
    {
        return $this->unlessRefused(fn (): JsonResponse => $this->told($account));
    }

    public function store(BudgetRequest $request, int $entity, ConnectAccount $account): JsonResponse
    {
        return $this->unlessRefused(function () use ($request, $account): JsonResponse {
            $this->budgets->propose($account, $request->validated('amount'), $request->validated('why'), $request->user());

            return $this->told($account, 201);
        });
    }

    /** What costs is not asked from now on. */
    public function destroy(Request $request, int $entity, ConnectAccount $account): JsonResponse
    {
        return $this->unlessRefused(function () use ($request, $account): JsonResponse {
            $this->budgets->end($account, $request->user());

            return $this->told($account);
        });
    }

    private function told(ConnectAccount $account, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->life->budget($account)], $status);
    }
}
