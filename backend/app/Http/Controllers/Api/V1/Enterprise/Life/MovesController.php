<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Life;

use App\Domain\Connect\Life\Moves;
use App\Domain\Connect\Life\Proof;
use App\Http\Controllers\Api\V1\Enterprise\Wire\SaysWhyNot;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Life\ConfirmRequest;
use App\Http\Requests\Enterprise\Life\MoveRequest;
use App\Http\Requests\Enterprise\Life\RightRequest;
use App\Http\Requests\Enterprise\Life\TryRequest;
use App\Http\Resources\Enterprise\ConnectAccountResource;
use App\Http\Resources\Enterprise\LifeOfAnAccount;
use App\Models\ConnectAccount;
use App\Models\ConnectChange;
use App\Models\ConnectSource;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/** An account tried, switched on, held, given a new right and ended. */
final class MovesController extends Controller
{
    use SaysWhyNot;

    public function __construct(private readonly Moves $moves, private readonly LifeOfAnAccount $life) {}

    /** What stands around the account: its versions, its proof, what it may cost, and what may be done with it now. */
    public function show(int $entity, ConnectAccount $account): JsonResponse
    {
        return $this->unlessRefused(fn (): JsonResponse => response()->json(['data' => $this->life->of($account, request()->user())]));
    }

    public function test(TryRequest $request, int $entity, ConnectAccount $account): JsonResponse
    {
        return $this->unlessRefused(function () use ($request, $account): JsonResponse {
            $source = $request->filled('source_id') ? ConnectSource::query()->where('connect_account_id', $account->id)->findOrFail($request->integer('source_id')) : null;
            $tried = $this->moves->test($account, $source, $request->validated('dataset'), $request->user());

            return $this->told($tried['account'], ['page' => $this->life->page($tried['account'], $tried['page'], $request->user()), 'change' => $tried['change']]);
        });
    }

    public function confirm(ConfirmRequest $request, Proof $proof, int $entity, ConnectAccount $account): JsonResponse
    {
        return $this->unlessRefused(function () use ($request, $proof, $account): JsonResponse {
            $proof->confirm($account, ConnectChange::query()->where('connect_account_id', $account->id)->findOrFail($request->integer('change')), $request->boolean('is_trial'), $request->user());

            return $this->told($account);
        });
    }

    public function activate(MoveRequest $request, int $entity, ConnectAccount $account): JsonResponse
    {
        return $this->unlessRefused(fn (): JsonResponse => $this->told($this->moves->activate($account, $request->integer('lock_version'), $request->user())));
    }

    public function pause(MoveRequest $request, int $entity, ConnectAccount $account): JsonResponse
    {
        return $this->unlessRefused(fn (): JsonResponse => $this->told($this->moves->pause($account, (string) $request->validated('why'), $request->integer('lock_version'), $request->user())));
    }

    public function resume(MoveRequest $request, int $entity, ConnectAccount $account): JsonResponse
    {
        return $this->unlessRefused(fn (): JsonResponse => $this->told($this->moves->resume($account, $request->integer('lock_version'), $request->user())));
    }

    public function rotate(RightRequest $request, int $entity, ConnectAccount $account): JsonResponse
    {
        return $this->unlessRefused(fn (): JsonResponse => $this->takenUp($request, $this->moves->rotate($account, $request->validated('secrets'), self::endsAt($request), $request->integer('lock_version'), $request->user())));
    }

    public function renew(RightRequest $request, int $entity, ConnectAccount $account): JsonResponse
    {
        return $this->unlessRefused(fn (): JsonResponse => $this->takenUp($request, $this->moves->renew($account, $request->validated('secrets'), self::endsAt($request), $request->integer('lock_version'), $request->user())));
    }

    /** What the right reaches more than somebody agreed to. The list said yes to is the one that was shown. */
    public function allow(MoveRequest $request, int $entity, ConnectAccount $account): JsonResponse
    {
        return $this->unlessRefused(fn (): JsonResponse => $this->told($this->moves->allow($account, array_values((array) $request->validated('rights')), $request->integer('lock_version'), $request->user())));
    }

    public function disconnect(MoveRequest $request, int $entity, ConnectAccount $account): JsonResponse
    {
        return $this->unlessRefused(fn (): JsonResponse => $this->told($this->moves->disconnect($account, (string) $request->validated('why'), $request->integer('lock_version'), $request->user()), ['at_the_provider' => $this->life->whatIsLeftToDoThere($account)]));
    }

    public function retire(MoveRequest $request, int $entity, ConnectAccount $account): JsonResponse
    {
        return $this->unlessRefused(function () use ($request, $account): JsonResponse {
            $with = $request->validated('goes_on_with');

            return $this->told($this->moves->retire($account, $with === null ? null : ConnectAccount::query()->findOrFail($with), $request->integer('lock_version'), $request->user()), ['at_the_provider' => $this->life->whatIsLeftToDoThere($account)]);
        });
    }

    /** @param  array{account: ConnectAccount, stopped: ?string, page: array<string, mixed>|null}  $taken */
    private function takenUp(RightRequest $request, array $taken): JsonResponse
    {
        return $this->told($taken['account'], [
            // The right was taken in. Where the account waits all the same, this is why.
            'stopped' => $taken['stopped'] === null ? null : LifeOfAnAccount::because($taken['stopped']),
            'page' => $taken['page'] === null ? null : $this->life->page($taken['account'], $taken['page'], $request->user()),
        ]);
    }

    /** @param  array<string, mixed>  $more */
    private function told(ConnectAccount $account, array $more = []): JsonResponse
    {
        return (new ConnectAccountResource($account->fresh(ConnectAccountResource::WITH)))->whole()->additional($more)->response()->setStatusCode(200);
    }

    private static function endsAt(RightRequest $request): ?CarbonImmutable
    {
        return $request->validated('ends_at') === null ? null : CarbonImmutable::parse($request->validated('ends_at'));
    }
}
