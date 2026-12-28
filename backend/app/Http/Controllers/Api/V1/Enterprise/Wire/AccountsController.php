<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Wire;

use App\Domain\Connect\Life\AccountDesk;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Runs\Health;
use App\Domain\Connect\Runs\InWords;
use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Wire\AccountRequest;
use App\Http\Requests\Enterprise\Wire\ConsentRequest;
use App\Http\Requests\Enterprise\Wire\SecretsRequest;
use App\Http\Resources\Enterprise\ConnectAccountResource;
use App\Models\ConnectAccount;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** The accounts of one company at its providers: described, given the right to read, looked into. */
final class AccountsController extends Controller
{
    use SaysWhyNot;

    public function __construct(private readonly AccountDesk $desk, private readonly EnterpriseScope $scope, private readonly Manifests $manifests) {}

    public function index(Health $health): AnonymousResourceCollection
    {
        $accounts = ConnectAccount::query()->with(ConnectAccountResource::WITH)->orderBy('provider')->orderBy('name')->orderBy('id')->paginate(50);
        $stand = $health->ofAll($accounts->getCollection());
        $accounts->getCollection()->each(static fn (ConnectAccount $one) => $one->setRelation('stands', InWords::of('health', $stand[$one->id]->state)));

        return ConnectAccountResource::collection($accounts);
    }

    public function show(int $entity, ConnectAccount $account): JsonResponse
    {
        return self::told($account);
    }

    public function store(AccountRequest $request): JsonResponse
    {
        $origin = $this->manifests->originOf($request->validated('provider'), (int) $this->scope->company()->id) ?? ConnectAccount::SHIPPED;

        return $this->unlessRefused(fn (): JsonResponse => self::told($this->desk->draft($this->scope->company(), $request->validated('provider'), $request->validated('name'), $request->settings() ?? [], $request->user(), $origin), 201));
    }

    public function update(AccountRequest $request, int $entity, ConnectAccount $account): JsonResponse
    {
        return $this->unlessRefused(fn (): JsonResponse => self::told($this->desk->change($account, $request->validated('name'), $request->settings(), $request->integer('lock_version'), $request->user())));
    }

    public function giveSecrets(SecretsRequest $request, int $entity, ConnectAccount $account): JsonResponse
    {
        $endsAt = $request->validated('ends_at');

        return $this->unlessRefused(fn (): JsonResponse => self::told($this->desk->giveSecrets($account, $request->validated('secrets'), $endsAt === null ? null : CarbonImmutable::parse($endsAt), $request->integer('lock_version'), $request->user())));
    }

    public function takeBackSecrets(Request $request, int $entity, ConnectAccount $account): JsonResponse
    {
        return $this->unlessRefused(fn (): JsonResponse => self::told($this->desk->takeBackSecrets($account, $request->user())));
    }

    /** Where the person goes to give the right on the provider's own page. */
    public function beginConsent(Request $request, int $entity, ConnectAccount $account): JsonResponse
    {
        return $this->unlessRefused(fn (): JsonResponse => response()->json(['data' => ['address' => $this->desk->consentPage($account, $request->user())]])->withHeaders(['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']));
    }

    public function endConsent(ConsentRequest $request, int $entity, ConnectAccount $account): JsonResponse
    {
        return $this->unlessRefused(fn (): JsonResponse => self::told($this->desk->consented($account, $request->validated('state'), $request->validated('code'), $request->user())));
    }

    /** Asked at the provider now: how far the right reaches and what stands in the account. */
    public function findSources(Request $request, int $entity, ConnectAccount $account): JsonResponse
    {
        return $this->unlessRefused(function () use ($request, $account): JsonResponse {
            $found = $this->desk->findSources($account, $request->user());

            return self::told($found['account'], more: ['look' => ['name' => $found['name'], 'found' => $found['found'], 'with_other_companies' => $found['elsewhere'], 'reach' => $found['reach']]]);
        });
    }

    /** @param  array<string, mixed>  $more */
    private static function told(ConnectAccount $account, int $status = 200, array $more = []): JsonResponse
    {
        return (new ConnectAccountResource($account->fresh(ConnectAccountResource::WITH)))->whole()->additional($more)->response()->setStatusCode($status);
    }
}
