<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\WhatIf;

use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\WhatIf\Compared;
use App\Domain\Enterprise\WhatIf\Desk;
use App\Domain\Enterprise\WhatIf\Refused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\WhatIf\KeepScenarioRequest;
use App\Http\Resources\Enterprise\ScenarioResource;
use App\Models\WhatIfScenario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Scenarios that were kept: one is opened, worked out again, laid beside others or before the board, and never changed. */
final class ScenariosController extends Controller
{
    public function __construct(private readonly EnterpriseScope $scope, private readonly Desk $desk) {}

    public function store(KeepScenarioRequest $request): JsonResponse
    {
        $follows = $request->validated('follows') === null ? null : $this->open($request, $request->integer('follows'));
        $tried = $this->desk->try($request->validated('model'), $request->asked($this->scope), $request->said());
        $one = $this->desk->keep($tried, $request->validated('ground'), $request->validated('name'), $request->validated('description'), $request->boolean('shared'), $follows, $request->user());

        return ScenarioResource::make($one->load('user:id,name'))->withWhatItHolds()->response()->setStatusCode(201);
    }

    public function show(Request $request, int $scenario): JsonResponse
    {
        return ScenarioResource::make($this->find($request, $scenario))->withWhatItHolds()->response();
    }

    public function compare(Request $request): JsonResponse
    {
        $ids = array_values(array_unique(array_map(intval(...), $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer', 'min:1']])['ids'])));

        return response()->json(['data' => ['blocks' => Compared::of(array_map(fn (int $id): ?WhatIfScenario => $this->desk->find($id, $request->user()), $ids), $request->user())]]);
    }

    public function again(Request $request, int $scenario): JsonResponse
    {
        return response()->json(['data' => ['said' => $this->desk->again($this->open($request, $scenario))]]);
    }

    public function board(Request $request, int $scenario): JsonResponse
    {
        $one = $this->open($request, $scenario);
        // The board is one of a company: of the one that is asked for, or of the only one it is about.
        $company = $this->scope->companies->first(static fn ($its): bool => (int) $its->id === $request->integer('company', $one->companies[0]) && in_array((int) $its->id, $one->companies, true)) ?? abort(404);
        $this->desk->ask($one, $company, $request->user());

        return ScenarioResource::make($one->refresh()->load('user:id,name'))->withWhatItHolds()->response();
    }

    public function destroy(Request $request, int $scenario): JsonResponse
    {
        $this->desk->forget($this->find($request, $scenario), $request->user());

        return response()->json(null, 204);
    }

    private function find(Request $request, int $id): WhatIfScenario
    {
        return $this->desk->find($id, $request->user()) ?? abort(404);
    }

    private function open(Request $request, int $id): WhatIfScenario
    {
        $one = $this->find($request, $id);

        return Desk::isOpenTo($one, $request->user()) ? $one : throw Refused::of('closed', status: 403);
    }
}
