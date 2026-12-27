<?php

declare(strict_types=1);

namespace App\Models\Scopes;

use App\Domain\Access\LegalEntityContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * A scenario that names a legal entity is open only to a reader who reaches it.
 *
 * Sharing one says that other people may open it, which used to be the whole question. The scenario
 * holds what somebody supposed about that entity, in their words, and neither sharing it nor having
 * written it is access to the entity. One that names none is governed by its author, as before.
 *
 * The question can name more entities than the one it is about, such as both sides of a move. Each
 * has to be in reach.
 */
final class LegalScenarioScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(LegalEntityContext::class);

        if ($context->isUnscoped()) {
            return;
        }

        $table = $model->getTable();
        $entities = $context->ids();
        $within = $entities === [] ? 'null' : implode(', ', array_fill(0, count($entities), '?'));

        $builder
            ->where(static function (Builder $about) use ($table, $entities): void {
                $about->whereNull($table.'.legal_entity_id')->orWhereIn($table.'.legal_entity_id', $entities);
            })
            ->whereRaw(
                "not exists (
                    select 1 from jsonb_each_text(case jsonb_typeof({$table}.legal_definition) when 'object' then {$table}.legal_definition else '{}' end) named
                    where named.key like '%legal\\_entity\\_id' and named.value <> '' and (named.value in ({$within})) is not true
                )",
                array_map(strval(...), $entities),
            )
            // One of a model holds figures. It is there for who reaches every company they are of.
            ->whereRaw("({$table}.companies is null or {$table}.companies <@ ?::jsonb)", [json_encode(array_values(array_map(intval(...), $entities)), JSON_THROW_ON_ERROR)]);
    }
}
