<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Life;

use App\Domain\Connect\Life\StorageDesk;
use App\Http\Controllers\Api\V1\Enterprise\Wire\SaysWhyNot;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Life\StorageRequest;
use App\Http\Resources\Enterprise\LifeOfAnAccount;
use App\Models\ConnectAccount;
use App\Models\ConnectStorage;
use Illuminate\Http\JsonResponse;

/** Where a provider laid the reports of an account, and whether they are fetched from there. */
final class StoragesController extends Controller
{
    use SaysWhyNot;

    public function decide(StorageRequest $request, StorageDesk $desk, LifeOfAnAccount $life, int $entity, ConnectAccount $account, ConnectStorage $storage): JsonResponse
    {
        return $this->unlessRefused(fn (): JsonResponse => response()->json(['data' => $life->of($desk->decide($account, $storage, $request->boolean('approve'), (string) $request->validated('host'), $request->user()), $request->user())]));
    }
}
