<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Datasets;

use App\Domain\Access\Permissions as P;
use App\Domain\Fabric\Contracts\Span;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The one way the facts of a dataset are asked for.
 *
 * It stays inside the companies the door let through, whatever companies are named. What is gone at the source and what
 * was only a test, or belongs to one of the same source, is left out unless somebody asks for it. The words of a bank are not among the columns.
 */
final readonly class Read
{
    /**
     * @param  list<int>  $companies
     * @param  ?Span  $days  by the day it counts for, both ends in it
     * @return Builder<covariant Model>
     */
    public static function of(string $dataset, array $companies, ?Span $days = null, bool $withGone = false, bool $withTests = false): Builder
    {
        $set = Datasets::get($dataset);
        $table = $set->table();
        $closed = array_keys(array_filter($set->fields, static fn (Field $field): bool => $field->type === 'private'));

        return $set->model()::query()
            ->select(array_map(static fn (string $column): string => $table.'.'.$column, array_values(array_diff(array_unique(['id', 'legal_entity_id', 'connect_source_id', 'key', 'revision', 'fabric_record_id', 'seen_at', 'taken_at', 'gone_at', 'on_day', ...array_keys($set->fields)]), $closed))))
            ->whereIn($table.'.legal_entity_id', $companies)
            ->when($days !== null, static fn (Builder $query): Builder => $query->whereBetween($table.'.on_day', [$days->from->toDateString(), $days->to->toDateString()]))
            ->unless($withGone, static fn (Builder $query): Builder => $query->whereNull($table.'.gone_at'))
            ->unless($withTests, static function (Builder $query) use ($dataset, $table): void {
                foreach (self::noTest($dataset, $table) as $condition) {
                    $query->whereRaw($condition);
                }
            });
    }

    /**
     * What leaves out what was only a test, for whoever asks for facts with a question of their own. What came back of a
     * payment or an order that was one is one too, although nothing in it says so.
     *
     * @param  string  $as  the name the table of the dataset has in the question
     * @return list<string> conditions in SQL
     */
    public static function noTest(string $dataset, string $as): array
    {
        $fields = Datasets::get($dataset)->fields;

        // Not told whether it was a test is not a test.
        if (isset($fields['is_test'])) {
            return ["({$as}.is_test is not true)"];
        }

        return array_values(array_map(static function (string $field, string $of) use ($as): string {
            $its = Datasets::get($of)->table();

            return "not exists (select 1 from {$its} tried where tried.connect_source_id = {$as}.connect_source_id and tried.key = {$as}.{$field} and tried.is_test)";
        }, array_keys($of = array_intersect_key(['charge_key' => 'charges', 'order_key' => 'orders'], $fields)), $of));
    }

    /**
     * What the bank wrote beside a movement, for whoever may open the details of an account.
     *
     * @param  list<int>  $companies
     * @param  list<int>  $movements
     * @return array<int, string> by the number of the movement
     */
    public static function wordsOfTheBank(array $companies, array $movements, User $reader): array
    {
        if (! $reader->hasPermission(P::ENTERPRISE_VIEW_BANK_DETAILS)) {
            throw new AuthorizationException;
        }

        return Datasets::get('movements')->model()::query()->whereIn('legal_entity_id', $companies)->whereKey($movements)->whereNotNull('about')->get(['id', 'about'])
            ->mapWithKeys(static fn (Model $movement): array => [(int) $movement->getKey() => (string) $movement->getAttribute('about')])->all();
    }
}
