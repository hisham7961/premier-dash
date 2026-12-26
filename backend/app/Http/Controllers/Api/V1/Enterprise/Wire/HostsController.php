<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Wire;

use App\Domain\Connect\Life\HostDesk;
use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Wire\DecideHostRequest;
use App\Http\Requests\Enterprise\Wire\HostRequest;
use App\Http\Resources\Enterprise\ConnectHostResource;
use App\Models\ConnectHost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** The servers a company named itself. Nothing goes to one of them before a second person let it through. */
final class HostsController extends Controller
{
    use SaysWhyNot;

    public function __construct(private readonly HostDesk $desk, private readonly EnterpriseScope $scope) {}

    public function index(): AnonymousResourceCollection
    {
        return ConnectHostResource::collection(ConnectHost::query()->with(ConnectHostResource::WITH)->orderByRaw("state = 'asked' desc")->orderBy('host')->orderByDesc('id')->paginate(100));
    }

    public function store(HostRequest $request): JsonResponse
    {
        return $this->unlessRefused(fn (): JsonResponse => self::told($this->desk->ask($this->scope->company(), $request->validated('host'), $request->validated('why'), $request->user()), 201));
    }

    public function decide(DecideHostRequest $request, int $entity, ConnectHost $host): JsonResponse
    {
        return $this->unlessRefused(fn (): JsonResponse => self::told($this->desk->decide($host, $request->boolean('approve'), $request->user())));
    }

    public function takeBack(Request $request, int $entity, ConnectHost $host): JsonResponse
    {
        return $this->unlessRefused(fn (): JsonResponse => self::told($this->desk->takeBack($host, $request->user())));
    }

    private static function told(ConnectHost $host, int $status = 200): JsonResponse
    {
        return (new ConnectHostResource($host->loadMissing(ConnectHostResource::WITH)))->response()->setStatusCode($status);
    }
}
