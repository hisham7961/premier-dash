<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Builder;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Connect\Build\Builder;
use App\Domain\Connect\Build\WrittenManifests;
use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Connecting\BuilderTold;
use App\Http\Controllers\Controller;
use App\Models\ConnectManifest;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder as Query;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Versions of connectors written here: what waits for approval, what is in force, what was before it, and what another company shares. */
final class VersionsController extends Controller
{
    use SaysWhyNotBuilt;

    public function __construct(private readonly EnterpriseScope $scope, private readonly Builder $builder, private readonly BuilderTold $told, private readonly WrittenManifests $written) {}

    public function index(Request $request): JsonResponse
    {
        $company = (int) $this->scope->company()->id;
        $holds = static fn (string $right): bool => CompanyAuthority::holdsForEntity($request->user(), $right, $company);
        $page = $this->written->among($company, static fn (Query $its): LengthAwarePaginator => $its->with(['writer', 'decider'])->orderByRaw("state = 'waiting' desc, state = 'in_force' desc")->orderBy('key')->orderByDesc('version')->paginate(100));

        return response()->json([
            'data' => array_map(fn (ConnectManifest $one): array => $this->told->version($one, $request->user(), $company), $page->items()),
            'meta' => ['page' => $page->currentPage(), 'pages' => $page->lastPage(), 'all' => $page->total(), 'sees_writing' => $holds(Permissions::ENTERPRISE_BUILD_CONNECTORS) || $holds(Permissions::ENTERPRISE_APPROVE_CONNECTORS), 'may_write' => $holds(Permissions::ENTERPRISE_BUILD_CONNECTORS)],
        ]);
    }

    public function show(Request $request, int $entity, int $version): JsonResponse
    {
        return $this->whole($this->written->among((int) $this->scope->company()->id, static fn (Query $its): ConnectManifest => $its->with(['writer', 'decider'])->findOrFail($version)), $request);
    }

    public function withdraw(Request $request, int $entity, ConnectManifest $version): JsonResponse
    {
        return $this->done($request, fn (): ConnectManifest => $this->builder->withdraw($version, $request->user()));
    }

    public function goBack(Request $request, int $entity, ConnectManifest $version): JsonResponse
    {
        return $this->done($request, fn (): ConnectManifest => $this->builder->goBack($version, $request->user()));
    }

    public function stop(Request $request, int $entity, ConnectManifest $version): JsonResponse
    {
        return $this->done($request, fn (): ConnectManifest => $this->builder->stop($version, $request->user()));
    }

    public function share(Request $request, int $entity, ConnectManifest $version): JsonResponse
    {
        return $this->done($request, fn (): ConnectManifest => $this->builder->share($version, true, $request->user()));
    }

    public function keep(Request $request, int $entity, ConnectManifest $version): JsonResponse
    {
        return $this->done($request, fn (): ConnectManifest => $this->builder->share($version, false, $request->user()));
    }

    /** @param  Closure(): ConnectManifest  $does */
    private function done(Request $request, Closure $does): JsonResponse
    {
        return $this->unlessNotBuilt(fn (): JsonResponse => $this->whole($does(), $request));
    }

    private function whole(ConnectManifest $one, Request $request): JsonResponse
    {
        return response()->json(['data' => $this->told->wholeVersion($one->loadMissing(['writer', 'decider']), $request->user(), (int) $this->scope->company()->id)]);
    }
}
