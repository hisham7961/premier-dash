<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Models\LegalGuardrailPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * A guardrail record is visible to a reader who holds what it is about.
 *
 * The three branches {@see TaskScope} and {@see ApprovalScope} already use, for the reasons they
 * give: `scope_kind` says which column carries the scope, the database keeps the two in agreement,
 * and an empty selection matches nothing. A group policy is readable by anybody who may open the
 * centre, because it governs what they do and names no company.
 *
 * The engine itself does not read through this scope. A policy has to govern somebody who may not
 * read it, so `PolicyReader` asks for the exact companies and entities an attempt touches.
 */
final class GuardrailScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $companies = app(CompanyContext::class);

        if ($companies->isUnscoped()) {
            return;
        }

        $table = $model->getTable();
        $companyIds = $companies->ids();
        $entityIds = app(LegalEntityContext::class)->ids();

        $builder->where(function (Builder $outer) use ($table, $companyIds, $entityIds): void {
            $outer->where($table.'.scope_kind', '=', LegalGuardrailPolicy::SCOPE_GROUP);

            if ($companyIds !== []) {
                $outer->orWhere(function (Builder $inner) use ($table, $companyIds): void {
                    $inner->where($table.'.scope_kind', '=', LegalGuardrailPolicy::SCOPE_COMPANY)
                        ->whereIn($table.'.company_id', $companyIds);
                });
            }

            if ($entityIds !== []) {
                $outer->orWhere(function (Builder $inner) use ($table, $entityIds): void {
                    $inner->where($table.'.scope_kind', '=', LegalGuardrailPolicy::SCOPE_LEGAL_ENTITY)
                        ->whereIn($table.'.legal_entity_id', $entityIds);
                });
            }
        });
    }
}
