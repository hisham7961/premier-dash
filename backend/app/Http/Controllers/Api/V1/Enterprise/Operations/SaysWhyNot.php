<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Operations;

use App\Domain\Fabric\Identity\DecisionRefused;
use App\Http\Support\Refusal;
use Closure;
use Illuminate\Http\JsonResponse;

/** An answer, or in words why it is not done. */
trait SaysWhyNot
{
    /** @param  Closure(): array<string, mixed>  $does */
    private function unlessRefused(Closure $does, int $status = 200): JsonResponse
    {
        try {
            return response()->json(['data' => $does()], $status);
        } catch (DecisionRefused $not) {
            return $not->status === 404 ? Refusal::notFound('enterprise_ops', 'problems.'.$not->why) : Refusal::because([$not->why], 'enterprise_ops', $not->status);
        }
    }

    /**
     * One of the company asked about. That it exists elsewhere is not told.
     *
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  class-string<T>  $kind
     * @return T
     *
     * @throws DecisionRefused
     */
    private function mine(string $kind, int $id): mixed
    {
        $one = $kind::query()->where('legal_entity_id', $this->scope->company()->id)->find($id);
        $process = $one === null ? null : ($one->process ?? $one->target?->process);

        return $process !== null && isset($this->processes->openTo(request()->user(), $this->scope->company())[$process]) ? $one : throw new DecisionRefused('not_here', 404);
    }
}
