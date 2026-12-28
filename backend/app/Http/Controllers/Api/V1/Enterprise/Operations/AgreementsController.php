<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Operations;

use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Operations\Agreements;
use App\Domain\Enterprise\Operations\Processes;
use App\Domain\Enterprise\Operations\WorkTold;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Operations\ProposeProcessRequest;
use App\Http\Requests\Enterprise\Operations\ProposeTargetRequest;
use App\Models\EnterpriseProcess;
use App\Models\EnterpriseTarget;
use App\Models\EnterpriseTargetException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What a company agrees on how its work goes: how a process is meant to go, how long it may take and what it should come to. */
final class AgreementsController extends Controller
{
    use SaysWhyNot;

    public function __construct(private readonly EnterpriseScope $scope, private readonly Agreements $agreements, private readonly Processes $processes, private readonly WorkTold $told) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->told->page($this->scope->company(), $request->user())]);
    }

    public function propose(ProposeProcessRequest $request): JsonResponse
    {
        return $this->unlessRefused(fn (): array => WorkTold::version($this->agreements->process($this->scope->company(), $request->validated('process'), $request->validated('name'), $request->definition(), $request->validated('why'), $request->user())), 201);
    }

    public function end(Request $request, int $entity, int $version): JsonResponse
    {
        return $this->unlessRefused(function () use ($request, $version): array {
            $this->agreements->end($one = $this->mine(EnterpriseProcess::class, $version), $request->user());

            return WorkTold::version($one->refresh());
        });
    }

    public function target(ProposeTargetRequest $request): JsonResponse
    {
        return $this->unlessRefused(fn (): array => WorkTold::target($this->agreements->target($this->scope->company(), $request->validated('process'), $request->said(), $request->validated('why'), $request->user())), 201);
    }

    public function endTarget(Request $request, int $entity, int $target): JsonResponse
    {
        return $this->unlessRefused(function () use ($request, $target): array {
            $this->agreements->end($one = $this->mine(EnterpriseTarget::class, $target), $request->user());

            return WorkTold::target($one->refresh());
        });
    }

    public function except(Request $request, int $entity, int $target): JsonResponse
    {
        $asked = $request->validate(['from_day' => ['required', 'date_format:Y-m-d', 'after:2000-01-01'], 'until_day' => ['required', 'date_format:Y-m-d', 'after_or_equal:from_day', 'before:2100-01-01'], 'why' => ['required', 'string', 'max:300']]);

        return $this->unlessRefused(fn (): array => WorkTold::exception($this->agreements->except($this->mine(EnterpriseTarget::class, $target), $asked['from_day'], $asked['until_day'], $asked['why'], $request->user())), 201);
    }

    public function exceptNoMore(Request $request, int $entity, int $exception): JsonResponse
    {
        return $this->unlessRefused(function () use ($request, $exception): array {
            $this->agreements->exceptNoMore($one = $this->mine(EnterpriseTargetException::class, $exception), $request->user());

            return WorkTold::exception($one->refresh());
        });
    }
}
