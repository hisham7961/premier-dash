<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Keep;

use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use Closure;
use Illuminate\Http\JsonResponse;

trait UnlessRefused
{
    /** Asked for at each request and not kept: a controller may outlive the question it answered. */
    private function company(): LegalEntity
    {
        return app(EnterpriseScope::class)->company();
    }

    /** @param  Closure(): array<array-key, mixed>  $does */
    private function unlessRefused(Closure $does, int $status = 200): JsonResponse
    {
        try {
            return response()->json(['data' => $does()], $status);
        } catch (DecisionRefused $not) {
            return $not->status === 404 ? Refusal::notFound('enterprise_keep', 'problems.'.$not->why) : Refusal::because([$not->why], 'enterprise_keep', $not->status);
        }
    }
}
