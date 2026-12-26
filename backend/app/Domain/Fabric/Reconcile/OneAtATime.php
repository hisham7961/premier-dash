<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

use Illuminate\Support\Facades\DB;

/** Whose turn it is with the ties and cases of a company: rules and people, one after the other, until the transaction ends. */
final class OneAtATime
{
    public static function in(int $company): void
    {
        DB::statement('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["fabric.ties.{$company}"]);
    }

    /** A person does not wait longer than a page would. */
    public static function forAPerson(int $company): void
    {
        DB::statement("set local lock_timeout = '5s'");
        self::in($company);
    }
}
