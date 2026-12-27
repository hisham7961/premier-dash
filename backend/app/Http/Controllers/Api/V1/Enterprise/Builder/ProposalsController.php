<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Builder;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Connect\Build\Builder;
use App\Domain\Connect\Build\NotBuilt;
use App\Domain\Connect\Build\OwnContracts;
use App\Domain\Connect\Build\WouldChange;
use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Connecting\BuilderTold;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Builder\BuilderRequest;
use App\Models\ConnectManifest;
use App\Models\ConnectProposal;
use App\Models\ConnectSource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Connectors being written: step by step, from a contract, a description or public pages, tried before anybody is asked to approve. */
final class ProposalsController extends Controller
{
    use SaysWhyNotBuilt;

    public function __construct(private readonly EnterpriseScope $scope, private readonly Builder $builder, private readonly BuilderTold $told) {}

    public function index(Request $request): JsonResponse
    {
        $company = (int) $this->scope->company()->id;

        return response()->json([
            'data' => ConnectProposal::query()->with(['creator', 'follows', 'became'])->whereIn('state', [ConnectProposal::OPEN, ConnectProposal::READING])->orderByDesc('updated_at')->limit(100)->get()->map(fn (ConnectProposal $one): array => $this->told->proposal($one, $request->user()))->all(),
            'meta' => ['may_write' => CompanyAuthority::holdsForEntity($request->user(), Permissions::ENTERPRISE_BUILD_CONNECTORS, $company)],
        ]);
    }

    /** What there is to begin with: the contracts for systems of one's own, and what a connector can tell. */
    public function beginnings(OwnContracts $contracts): JsonResponse
    {
        return response()->json(['data' => ['contracts' => $this->told->contracts($contracts->all()), 'datasets' => BuilderTold::whatCanBeTold()]]);
    }

    public function show(Request $request, int $entity, ConnectProposal $proposal): JsonResponse
    {
        return $this->whole($proposal, $request->user());
    }

    public function store(BuilderRequest $request): JsonResponse
    {
        return $this->unlessNotBuilt(function () use ($request): JsonResponse {
            $from = $request->validated('from');
            $made = $from !== null
                ? $this->builder->goOnFrom(ConnectManifest::query()->findOrFail($from), $request->user())
                : $this->builder->begin($this->scope->company(), $request->validated('name'), $request->validated('names'), $request->user(), $request->validated('contract'));

            return $this->whole($made, $request->user(), 201);
        });
    }

    public function step(BuilderRequest $request, int $entity, ConnectProposal $proposal, string $step): JsonResponse
    {
        return $this->unlessNotBuilt(fn (): JsonResponse => $this->whole($this->builder->put($proposal, $step, $request->part(), $request->seen(), $request->user()), $request->user()));
    }

    public function lines(BuilderRequest $request, int $entity, ConnectProposal $proposal): JsonResponse
    {
        return $this->unlessNotBuilt(fn (): JsonResponse => $this->whole($this->builder->answer($proposal, array_map(intval(...), $request->validated('take')), array_map(intval(...), $request->validated('leave')), $request->seen(), $request->user()), $request->user()));
    }

    public function describe(BuilderRequest $request, int $entity, ConnectProposal $proposal): JsonResponse
    {
        return $this->unlessNotBuilt(fn (): JsonResponse => $this->whole($this->builder->describe($proposal, $request->typed('text'), $request->seen(), $request->user()), $request->user()));
    }

    public function pages(BuilderRequest $request, int $entity, ConnectProposal $proposal): JsonResponse
    {
        return $this->unlessNotBuilt(fn (): JsonResponse => $this->whole($this->builder->lookUp($proposal, array_values($request->validated('addresses')), $request->seen(), $request->user()), $request->user(), 202));
    }

    public function match(BuilderRequest $request, int $entity, ConnectProposal $proposal): JsonResponse
    {
        return $this->unlessNotBuilt(fn (): JsonResponse => $this->whole($this->builder->match($proposal, $request->validated('dataset'), $request->typed('example'), $request->seen(), $request->user()), $request->user()));
    }

    public function example(BuilderRequest $request, int $entity, ConnectProposal $proposal): JsonResponse
    {
        return $this->unlessNotBuilt(fn (): JsonResponse => response()->json(['data' => $this->told->preview($this->builder->tryOut($proposal, $request->validated('dataset'), ['body' => $request->typed('body'), 'kind' => $request->validated('kind')], $request->source(), $request->user()))]));
    }

    /** Asked of the system itself, once, with a right that is typed for it and kept nowhere. */
    public function question(BuilderRequest $request, int $entity, ConnectProposal $proposal): JsonResponse
    {
        return $this->unlessNotBuilt(fn (): JsonResponse => response()->json(['data' => $this->told->preview($this->builder->askOnce($proposal, $request->validated('dataset'), (array) $request->validated('settings', []), (array) $request->validated('secrets', []), $request->source(), $request->user()))]));
    }

    /** What reading what is here already by this description would change. */
    public function changes(BuilderRequest $request, WouldChange $change, int $entity, ConnectProposal $proposal): JsonResponse
    {
        $source = ConnectSource::query()->findOrFail($request->validated('source'));

        return $this->unlessNotBuilt(fn (): JsonResponse => response()->json(['data' => $this->told->wouldChange($change->of($this->scope->company(), $source, $request->validated('dataset'), ['version' => 1] + $proposal->told), $request->user())]));
    }

    public function handIn(BuilderRequest $request, int $entity, ConnectProposal $proposal): JsonResponse
    {
        return $this->unlessNotBuilt(function () use ($request, $proposal): JsonResponse {
            $made = $this->builder->handIn($proposal, $request->validated('because'), $request->seen(), $request->user());

            return response()->json(['data' => $this->told->wholeVersion($made, $request->user(), (int) $made->legal_entity_id)], 201);
        });
    }

    public function destroy(Request $request, int $entity, ConnectProposal $proposal): JsonResponse
    {
        return $this->unlessNotBuilt(fn (): JsonResponse => $this->whole($this->builder->drop($proposal, $request->user()), $request->user()));
    }

    /** @throws NotBuilt */
    private function whole(ConnectProposal $one, User $reader, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->told->wholeProposal($one->load(['creator', 'follows', 'became']), $reader)], $status);
    }
}
