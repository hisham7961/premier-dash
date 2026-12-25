<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Domain\Access\LegalEntityContext;
use App\Models\ExpansionStudy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * An expansion study is visible to whoever reaches the legal entity it is about, and a study about
 * no entity to the person who wrote it.
 *
 * Two branches and never a third. {@see ExpansionStudy} is the one legal record whose entity may be
 * absent, because where to form a company is a question asked before there is one; "no entity" is
 * therefore answered by authorship and not read as "everybody". The owner reaches those too, as the
 * owner reaches every entity.
 *
 * Fails closed: with no reader resolved, and with no entity in reach, nothing matches.
 */
final class ExpansionStudyScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(LegalEntityContext::class);

        if ($context->isUnscoped()) {
            return;
        }

        $table = $model->getTable();
        $entities = $context->ids();
        $reader = $context->user();

        $builder->where(function (Builder $outer) use ($table, $entities, $reader): void {
            $outer->whereRaw('1 = 0');

            if ($entities !== []) {
                $outer->orWhereIn($table.'.legal_entity_id', $entities);
            }

            if ($reader !== null) {
                $outer->orWhere(function (Builder $prospect) use ($table, $reader): void {
                    $prospect->whereNull($table.'.legal_entity_id');

                    if (! $reader->actsAsOwner()) {
                        $prospect->where($table.'.created_by', '=', $reader->id);
                    }
                });
            }
        });
    }
}
