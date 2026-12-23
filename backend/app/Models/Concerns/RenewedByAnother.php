<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Statement;

/**
 * A paper with a last day, whose renewal is another paper recorded beside it.
 *
 * Nobody writes on the old one that it was renewed. It is, once another for the same thing reaches past
 * its last day and holds from the day after, or from a day that has come. Until then nothing covers the
 * days between the two, and the old one is what ran out. One with no last day on record gives way to
 * whichever was given after it.
 *
 * One that is only alike, from another authority or against another standard, renews nothing. A reminder
 * too many is put right by whoever reads it, and one too few by nobody.
 *
 * Each of these says it in SQL, with `@` for the paper it is about.
 */
trait RenewedByAnother
{
    /** @return list<string> what two papers for the same thing have in common */
    abstract protected static function forTheSame(): array;

    /** The day it holds from, where one is on record. */
    abstract protected static function firstDay(): string;

    abstract protected static function lastDay(): string;

    /** What has to be so for a paper to hold at all. */
    abstract protected static function holds(): string;

    /**
     * Leaving out those another one has taken over from by a day.
     *
     * @param  list<int>|null  $by  the only ones that may have, where the question is about fewer than are on record
     */
    public function scopeNotRenewed(Builder $query, CarbonImmutable $today, ?array $by = null): Builder
    {
        $old = $this->getTable();
        $of = static fn (string $said, string $paper): string => str_replace('@', $paper, $said);
        $begins = static fn (string $paper): string => 'coalesce('.$of(static::firstDay(), $paper).", '-infinity'::date)";
        [$until, $ended] = [$of(static::lastDay(), 'renewal'), $of(static::lastDay(), $old)];

        return $query->whereNotExists(static function (Statement $renewal) use ($of, $begins, $old, $until, $ended, $today, $by): void {
            $renewal->selectRaw('1')->from($old.' as renewal')->whereRaw(implode(' and ', [
                ...array_map(static fn (string $said): string => $of($said, 'renewal').' is not distinct from '.$of($said, $old), static::forTheSame()),
                $of(static::holds(), 'renewal'),
                "case when {$ended} is null then ({$begins('renewal')}, renewal.id) > ({$begins($old)}, {$old}.id) else {$until} is null or {$until} > {$ended} end",
                // Without a last day there is no day after it, and then only today counts.
                "{$begins('renewal')} <= greatest(?::date, {$ended} + 1)",
            ]), [$today->toDateString()]);

            $by === null ? static::takesOver($renewal) : $renewal->whereIn('renewal.id', $by);
        });
    }

    /** What else another one has to do before it has taken over from one of these. */
    protected static function takesOver(Statement $renewal): void {}

    /** Two ways of writing one name are one name. */
    protected static function plainly(string $column): string
    {
        return "lower(regexp_replace(btrim(coalesce({$column}, '')), '\\s+', ' ', 'g'))";
    }
}
