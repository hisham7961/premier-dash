<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Marketing;

use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Marketing\ExperimentDesk;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Marketing\ReadExperimentRequest;
use App\Http\Requests\Enterprise\Marketing\StepRequest;
use App\Http\Requests\Enterprise\Marketing\WriteExperimentRequest;
use App\Http\Resources\Enterprise\ExperimentResource;
use App\Http\Support\Refusal;
use App\Models\EnterpriseExperiment;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** What a company tried in its advertising, one step after the other. */
final class ExperimentsController extends Controller
{
    public function __construct(private readonly EnterpriseScope $scope, private readonly ExperimentDesk $desk) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return ExperimentResource::collection($this->ours()->with(['writtenBy', 'readBy'])->when(in_array($request->query('state'), EnterpriseExperiment::STATES, true), static fn ($all) => $all->where('state', $request->query('state')))
            ->orderByRaw("array_position(array['running','ended','drafted','read'], state::text)")->orderByDesc('id')->paginate(25)->withQueryString());
    }

    public function store(WriteExperimentRequest $request): JsonResponse
    {
        return $this->unlessRefused(fn (): EnterpriseExperiment => $this->desk->write($this->scope->company(), $request->plan(), $request->user()), 201);
    }

    public function show(int $entity, EnterpriseExperiment $experiment): JsonResponse
    {
        return $this->told($experiment);
    }

    public function update(WriteExperimentRequest $request, int $entity, EnterpriseExperiment $experiment): JsonResponse
    {
        return $this->unlessRefused(fn (): EnterpriseExperiment => $this->desk->change($experiment, $request->plan(), $request->integer('lock_version'), $request->user()));
    }

    public function begin(StepRequest $request, int $entity, EnterpriseExperiment $experiment): JsonResponse
    {
        return $this->unlessRefused(fn (): EnterpriseExperiment => $this->desk->begin($experiment, $request->integer('lock_version'), $request->user()));
    }

    public function end(StepRequest $request, int $entity, EnterpriseExperiment $experiment): JsonResponse
    {
        return $this->unlessRefused(fn (): EnterpriseExperiment => $this->desk->end($experiment, $request->validated('last_day'), $request->integer('lock_version'), $request->user()));
    }

    public function read(ReadExperimentRequest $request, int $entity, EnterpriseExperiment $experiment): JsonResponse
    {
        return $this->unlessRefused(fn (): EnterpriseExperiment => $this->desk->read($experiment, $request->groups(), $request->validated('conclusion'), $request->validated('limits'), $request->integer('lock_version'), $request->user()));
    }

    public function board(StepRequest $request, int $entity, EnterpriseExperiment $experiment): JsonResponse
    {
        return $this->unlessRefused(fn (): EnterpriseExperiment => $this->desk->ask($experiment, $this->scope->company(), $request->integer('lock_version'), $request->user()));
    }

    /** @param  Closure(): EnterpriseExperiment  $does */
    private function unlessRefused(Closure $does, int $status = 200): JsonResponse
    {
        try {
            return $this->told($does(), $status);
        } catch (DecisionRefused $not) {
            return Refusal::because([$not->why], 'enterprise_marketing', $not->status);
        }
    }

    private function told(EnterpriseExperiment $experiment, int $status = 200): JsonResponse
    {
        abort_unless((int) $experiment->legal_entity_id === (int) $this->scope->company()->id, 404);

        return ExperimentResource::make($experiment->load(['writtenBy', 'readBy']))->withItsDecision()->response()->setStatusCode($status);
    }

    private function ours()
    {
        return EnterpriseExperiment::query()->where('legal_entity_id', $this->scope->company()->id);
    }
}
