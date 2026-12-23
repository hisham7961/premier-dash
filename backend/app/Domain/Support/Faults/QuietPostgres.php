<?php

declare(strict_types=1);

namespace App\Domain\Support\Faults;

use Closure;
use Illuminate\Database\PostgresConnection;
use PDOException;

/**
 * A connection whose faults name what was refused and not what was in it.
 *
 * PostgreSQL quotes the row it turns away: "Key (name)=(…) already exists", "Failing row contains (…)".
 * What it says is written to the log, kept with a failed job, listed among the faults and sent to
 * whoever watches them, and none of those has the readers of the record. So the values are left out
 * where the fault begins, and no place that keeps one has to remember it. Which rule was broken, of
 * which table and over which columns, stays, and is what a fault is looked into with.
 *
 * What the query was asked with is left out by `mask_bindings_in_exception_messages`, in the
 * configuration of the connection.
 */
final class QuietPostgres extends PostgresConnection
{
    protected function runQueryCallback($query, $bindings, Closure $callback)
    {
        return parent::runQueryCallback($query, $bindings, static function ($query, $bindings) use ($callback): mixed {
            try {
                return $callback($query, $bindings);
            } catch (PDOException $fault) {
                throw new DatabaseFault($fault);
            }
        });
    }
}
