<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Runs;

use App\Domain\Connect\Runs\Health;
use App\Domain\Connect\Runs\InWords;
use App\Http\Controllers\Controller;
use App\Models\ConnectAccount;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;

/** How an account does, what that is concluded from, and the one next step. */
final class HealthController extends Controller
{
    public function show(Health $health, int $entity, ConnectAccount $account): JsonResponse
    {
        $its = $health->of($account);

        return response()->json(['data' => [
            'account_id' => (int) $account->id, 'state' => InWords::of('health', $its->state), 'why' => InWords::why($its->why), 'next' => $its->next === null ? null : InWords::of('next', $its->next),
            'evidence' => array_map(static fn (mixed $one): mixed => $one instanceof DateTimeInterface ? $one->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z') : $one, $its->evidence),
        ]]);
    }
}
