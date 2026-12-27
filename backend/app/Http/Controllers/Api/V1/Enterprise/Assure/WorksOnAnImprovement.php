<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Assure;

use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Value\ImprovementTold;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Http\Support\Refusal;
use App\Models\EnterpriseImprovement;
use App\Models\LegalEntity;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;

/** What the acts on an improvement have in common: the record of this company or none, the answer as its page reads it, and why not. */
trait WorksOnAnImprovement
{
    /** Asked for at each request and not kept: a controller may outlive the question it answered. */
    private function company(): LegalEntity
    {
        return app(EnterpriseScope::class)->company();
    }

    /** That one exists elsewhere, or rests on what this reader may not see, is not told. */
    private function improvement(int $id): EnterpriseImprovement
    {
        return EnterpriseImprovement::query()->where('legal_entity_id', $this->company()->id)->find($id) ?? throw new DecisionRefused('not_here', 404);
    }

    /** @param  Closure(EnterpriseImprovement): EnterpriseImprovement  $does */
    private function on(int $id, Closure $does): JsonResponse
    {
        return $this->unlessRefused(fn (): array => $this->told($does($this->improvement($id))));
    }

    private function told(EnterpriseImprovement $one): array
    {
        return app(ImprovementTold::class)->one($one, $this->company(), request()->user());
    }

    private static function user(int $id): User
    {
        return User::query()->where('is_active', true)->find($id) ?? throw new DecisionRefused('may_not_open_it');
    }

    /** @param  Closure(): array<array-key, mixed>  $does */
    private function unlessRefused(Closure $does, int $status = 200): JsonResponse
    {
        try {
            return response()->json(['data' => $does()], $status);
        } catch (DecisionRefused $not) {
            return $not->status === 404 ? Refusal::notFound('enterprise_assure', 'problems.'.$not->why) : Refusal::because([$not->why], 'enterprise_assure', $not->status);
        }
    }
}
