<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Trust;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Enterprise\Trust\TrustDesk;
use App\Domain\Enterprise\Trust\WhatItWouldChange;
use App\Domain\Fabric\Authority\Authorities;
use App\Domain\Fabric\Authority\NotSettled;
use App\Domain\Fabric\Trust\Targets;
use App\Domain\Fabric\Trust\Trust;
use App\Domain\Strategy\Said;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Trust\ProposeAuthorityRequest;
use App\Http\Requests\Enterprise\Trust\ProposeTargetRequest;
use App\Models\FabricTrustTarget;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Who is believed for each fact of a company, and what is expected of what it is told. Asked for here, decided in the approval center. */
final class AuthoritiesController extends Controller
{
    use SettlesTrust;

    public function __construct(private readonly EnterpriseScope $scope, private readonly TrustDesk $desk, private readonly Authorities $authorities, private readonly WhatItWouldChange $changes, private readonly Targets $targets, private readonly Trust $trust) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->desk->facts((int) $this->scope->company()->id, $request->user())]);
    }

    /** What the figures of a month are and what they would be. Nothing is kept and nobody is asked. */
    public function preview(ProposeAuthorityRequest $request): JsonResponse
    {
        return $this->unlessNotSettled(function () use ($request): array {
            $asked = $request->asked((int) $this->scope->company()->id);
            $problems = $this->authorities->whyNot($asked);
            $problems === [] || throw new NotSettled($problems);
            $month = $request->month();

            return ['month' => $month, ...WhatItWouldChange::shownTo($request->user(), $this->changes->in($asked, $month, $this->currency()))];
        });
    }

    public function propose(ProposeAuthorityRequest $request): JsonResponse
    {
        return $this->unlessNotSettled(function () use ($request): array {
            $asked = $request->asked((int) $this->scope->company()->id);
            $problems = $this->authorities->whyNot($asked);
            $problems === [] || throw new NotSettled($problems);
            $proposed = $this->authorities->propose($asked, $request->string('because')->toString(), $request->user(), $request->month(), $this->changes->in($asked, $request->month(), $this->currency()));

            return TrustDesk::authority($proposed->refresh()->load(['voices', 'proposedBy:id,name']), $request->user());
        }, 201);
    }

    public function targets(Request $request): JsonResponse
    {
        $company = (int) $this->scope->company()->id;
        $told = array_keys($this->trust->of($company));

        return response()->json(['meta' => [
            'datasets' => array_map(static fn (string $one): array => ['value' => $one, 'title' => Said::of('enterprise_facts.datasets.'.$one)], $told),
            'may_propose' => CompanyAuthority::holdsForEntity($request->user(), Permissions::ENTERPRISE_SET_AUTHORITY, $company),
        ], 'data' => FabricTrustTarget::query()->where('legal_entity_id', $company)->with(['proposedBy:id,name', 'decidedBy:id,name'])->orderBy('dataset')->orderByDesc('id')->limit(200)->get()->map(TrustDesk::target(...))->all()]);
    }

    public function expect(ProposeTargetRequest $request): JsonResponse
    {
        return $this->unlessNotSettled(fn (): array => TrustDesk::target(
            $this->targets->propose((int) $this->scope->company()->id, $request->string('dataset')->toString(), $request->expected(), $request->string('because')->toString(), $request->user())->refresh()->load('proposedBy:id,name'),
        ), 201);
    }

    private function currency(): string
    {
        return FigureNow::currencyOf($this->scope->company());
    }
}
