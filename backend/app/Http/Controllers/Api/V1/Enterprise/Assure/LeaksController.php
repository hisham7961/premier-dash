<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Assure;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Assurance\LeakDesk;
use App\Domain\Enterprise\Assurance\LeakKinds;
use App\Domain\Enterprise\Assurance\LeakTold;
use App\Domain\Enterprise\Value\Causes;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Http\Controllers\Controller;
use App\Jobs\Enterprise\LookWhatCameOfIt;
use App\Models\EnterpriseImprovementLink;
use App\Models\EnterpriseLeak;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Money that seems to be missing: one of it, who follows it, and who lets it go. */
final class LeaksController extends Controller
{
    use WorksOnAnImprovement;

    public function __construct(private readonly LeakTold $tells, private readonly LeakDesk $desk) {}

    public function show(Request $request, int $entity, int $leak): JsonResponse
    {
        return $this->unlessRefused(fn (): array => $this->tells->one($this->leak($leak, $request), $request->user()));
    }

    /** A case of the money is followed the same way as a leak found here, and by the same improvement. */
    public function follow(Request $request): JsonResponse
    {
        $asked = $request->validate(['kind' => ['required', Rule::in(EnterpriseImprovementLink::MONEY)], 'id' => ['required', 'integer', 'min:1'], 'area' => ['required', Rule::in(Causes::AREAS)]]);

        return $this->unlessRefused(function () use ($asked, $request): array {
            CompanyAuthority::holdsForEntity($request->user(), Permissions::ENTERPRISE_VIEW_OPERATIONS, (int) $this->company()->id) || throw new DecisionRefused('not_permitted', 403);

            return $this->told($this->desk->follow($this->company(), $asked['kind'], (int) $asked['id'], $asked['area'], $request->user()));
        }, 201);
    }

    public function accept(Request $request, int $entity, int $leak): JsonResponse
    {
        return $this->unlessRefused(function () use ($leak, $request): array {
            $its = $this->leak($leak, $request);
            $asked = $request->validate(['lock_version' => ['required', 'integer', 'min:1'], 'why' => ['required', 'string', 'max:500']]);

            return $this->tells->one($this->desk->accept($its, (int) $asked['lock_version'], $asked['why'], $request->user()), $request->user());
        });
    }

    /** Looked for again, behind the scenes. */
    public function look(): JsonResponse
    {
        LookWhatCameOfIt::dispatch((int) $this->company()->id);

        return response()->json(['data' => ['queued' => true]], 202);
    }

    private function leak(int $id, Request $request): EnterpriseLeak
    {
        $its = EnterpriseLeak::query()->where('legal_entity_id', $this->company()->id)->find($id);
        $isOpen = $its !== null && array_all(LeakKinds::needsOf($its->kind), fn (string $one): bool => CompanyAuthority::holdsForEntity($request->user(), $one, (int) $this->company()->id));

        return $isOpen ? $its : throw new DecisionRefused('not_here', 404);
    }
}
