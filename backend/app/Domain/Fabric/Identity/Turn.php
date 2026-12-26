<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Identity;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Whose turn it is with the things of one kind in one company. The rules look at all of them at once and go alone;
 * people decide beside each other, held apart by the rows they decide on.
 */
final class Turn
{
    /** Waited too long for somebody else, or each for the other. */
    private const NOT_NOW = ['55P03', '40P01'];

    public static function forTheRules(int $company, string $kind): void
    {
        DB::statement('select pg_advisory_xact_lock(hashtextextended(?, 0))', [self::name($company, $kind)]);
    }

    /** For the rest of the transaction nothing a person decides waits longer than a page would. */
    public static function forAPerson(int $company, string $kind): void
    {
        DB::statement("set local lock_timeout = '5s'");
        DB::statement('select pg_advisory_xact_lock_shared(hashtextextended(?, 0))', [self::name($company, $kind)]);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public static function orRefused(Closure $work): mixed
    {
        try {
            return $work();
        } catch (QueryException $late) {
            throw in_array((string) $late->getCode(), self::NOT_NOW, true) ? new DecisionRefused('being_looked_at', 409) : $late;
        }
    }

    private static function name(int $company, string $kind): string
    {
        return "fabric.things.{$company}.{$kind}";
    }
}
