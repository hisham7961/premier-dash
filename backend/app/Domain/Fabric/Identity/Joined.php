<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Identity;

use App\Domain\Fabric\Contracts\Span;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * How the rows of a dataset are counted by the thing they are about: the fact sources of the figures join it here, and
 * ask how much of their money has no thing, which is told beside every figure by product, customer, campaign or project.
 *
 * A row whose key nobody linked stays in the answer without a thing. It is never left out and never put to another.
 */
final class Joined
{
    /**
     * Puts the thing beside each row: `<as>.fabric_entity_id`, empty where nobody linked it.
     *
     * @param  string  $row  what the table of the dataset is called in the question
     * @param  string  $as  what the join is called
     */
    public static function to(Builder $rows, string $kind, string $dataset, string $row, string $as = 'of_thing'): Builder
    {
        self::known($kind, $dataset);

        return $rows->leftJoin('fabric_entity_links as '.$as, static function ($on) use ($kind, $dataset, $row, $as): void {
            $on->on("{$as}.legal_entity_id", '=', "{$row}.legal_entity_id")->where("{$as}.kind", $kind)
                ->whereRaw("{$as}.origin = 'source:' || {$row}.connect_source_id")->whereRaw("{$as}.key = ".Keys::sql($kind, $dataset, $row))
                ->where("{$as}.state", 'linked')->whereNull("{$as}.valid_to");
        });
    }

    /**
     * How much of the money of a dataset is counted by a thing, by company and currency.
     *
     * @param  non-empty-list<int>  $companies
     * @param  string  $amount  a column of the dataset
     * @return list<array{company: int, currency: ?string, amount: string, without: string, rows: int, rows_without: int}>
     */
    public static function covered(array $companies, string $kind, string $dataset, string $amount, Span $days): array
    {
        self::known($kind, $dataset);

        if (preg_match('/^[a-z_]+$/', $amount) !== 1) {
            throw new InvalidArgumentException('An amount is a column of its dataset.');
        }

        // A line has neither a day nor a currency of its own: both are those of its order.
        $isLine = $dataset === 'order_lines';
        $rows = DB::table('fabric_'.$dataset.' as f')->when($isLine, static fn (Builder $some): Builder => $some->join('fabric_orders as o', 'o.id', '=', 'f.parent_id'));
        $of = $isLine ? 'o' : 'f';
        $hasTests = in_array($dataset, ['orders', 'order_lines', 'charges'], true);

        return self::to($rows, $kind, $dataset, 'f')->whereIn('f.legal_entity_id', $companies)->whereBetween($of.'.on_day', [$days->from->toDateString(), $days->to->toDateString()])->whereNull($of.'.gone_at')
            ->when($hasTests, static fn (Builder $some): Builder => $some->whereRaw("({$of}.is_test is not true)"))
            ->selectRaw("f.legal_entity_id as company, {$of}.currency as currency, coalesce(sum(f.{$amount}), 0) as amount, coalesce(sum(f.{$amount}) filter (where of_thing.id is null), 0) as without, count(*) as rows, count(*) filter (where of_thing.id is null) as rows_without")
            ->groupBy('f.legal_entity_id', $of.'.currency')->orderBy('f.legal_entity_id')->orderBy($of.'.currency')->get()
            ->map(static fn (object $one): array => ['company' => (int) $one->company, 'currency' => $one->currency, 'amount' => (string) $one->amount, 'without' => (string) $one->without, 'rows' => (int) $one->rows, 'rows_without' => (int) $one->rows_without])->all();
    }

    private static function known(string $kind, string $dataset): void
    {
        if (! Keys::names($kind, $dataset)) {
            throw new InvalidArgumentException("The rows of '{$dataset}' name no {$kind}.");
        }
    }
}
