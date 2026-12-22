<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Domain\Access\CompanyContext;
use App\Models\LegalGuardrailPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * A policy version is visible exactly when its policy is.
 *
 * The version carries no scope columns of its own, because a second copy could come to disagree
 * with the first. So it is reached through the policy, by a subquery that carries the policy's own
 * scope and therefore closes when that one does.
 */
final class ThroughGuardrailPolicyScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (app(CompanyContext::class)->isUnscoped()) {
            return;
        }

        $builder->whereIn(
            $model->getTable().'.legal_guardrail_policy_id',
            LegalGuardrailPolicy::query()->select('legal_guardrail_policies.id'),
        );
    }
}
