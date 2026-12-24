<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use App\Domain\Support\AccountVersion;
use App\Domain\Sync\Mappers\Mapper;
use App\Models\OdooConnection;
use App\Models\SyncJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Undoing one reconciliation pass, exactly and no more.
 *
 * A reconciliation marks every mirrored record Odoo did not return as gone. When the read was
 * narrowed rather than the records deleted — a changed domain, a permission taken off the
 * integration user, a company unticked, a saved filter left on — the mark is wrong, and until this
 * class existed the only way back was to fix the cause and run another full pass, which restores
 * the rows as a side effect of reading them again. That is slow, costs another full read of the
 * source, and does nothing at all if the cause cannot be fixed today.
 *
 * ## How a pass is named
 *
 * By the moment it marked. {@see SyncRunner::markRemoved()} writes `removed_at` from a single
 * `now()` for the whole statement, so every row one pass retired carries the same timestamp to the
 * microsecond and no two passes over one table share one. The timestamp is therefore the pass's
 * name, and an undo keyed on it touches that pass's rows and nothing else — not a row retired by
 * an earlier pass that was right, and not a row retired a second later by the next step.
 *
 * That is why there is no table of marks here. A journal of what each pass retired would be a
 * second copy of a fact the mirror already holds, and the two would eventually disagree.
 *
 * ## What it will not do
 *
 * It restores. It never marks, never deletes, and never writes to Odoo. Restoring a row that Odoo
 * really has deleted is a recoverable mistake — the next reconciliation retires it again, and the
 * ceiling in `SyncRunner` is what keeps *that* pass honest. Deleting a row is not recoverable, so
 * nothing here deletes.
 *
 * Every method takes the connection, because a pass belongs to one: a timestamp shared across two
 * connections by coincidence must not restore the other's rows.
 */
final class MirrorRepair
{
    /**
     * The tables a reconciliation can retire rows in: every mirror table with a `removed_at`.
     *
     * Read from the mapper registry rather than listed, so a step added to the mirror is repairable
     * on the day it is added. A table without the column records no absence and so has none to undo.
     *
     * @return list<string>
     */
    public static function tables(): array
    {
        $tables = [];

        foreach (MapperRegistry::steps() as $step) {
            /** @var Mapper $mapper */
            $mapper = app($step['mapper']);
            $table = $mapper->table();

            if (! in_array($table, $tables, true) && Schema::hasColumn($table, 'removed_at')) {
                $tables[] = $table;
            }
        }

        sort($tables);

        return $tables;
    }

    /**
     * Every retirement pass this connection's mirror still carries, newest first.
     *
     * One row per table per `removed_at`, with how many records it retired, which companies they
     * belong to, and the synchronisation job that was running when it happened. Reads only.
     *
     * The job is matched by time rather than by a stored id, because the mirror row holds no job
     * reference: the pass that retired these rows is the one that was running over this table at
     * that moment. Where two jobs over the same step overlap — which the connection lock prevents —
     * the match would be the earlier of them, and it is reported as a candidate rather than as a
     * certainty for that reason.
     *
     * @return list<array<string, mixed>>
     */
    public static function passes(OdooConnection $connection, ?string $table = null): array
    {
        $passes = [];

        foreach ($table === null ? self::tables() : [self::assertRepairable($table)] as $name) {
            // Two mirror tables hold no company — a unit of measure and a subscription plan
            // belong to the database, not to one of its companies — so the count is asked only
            // where there is something to count. Null rather than nought: "this table has no
            // company" and "these rows belong to no company" are different statements.
            $scoped = Schema::hasColumn($name, 'company_id');

            $rows = DB::table($name)
                ->where('odoo_connection_id', $connection->id)
                ->whereNotNull('removed_at')
                ->selectRaw('removed_at, count(*) as records'
                    .($scoped ? ', count(distinct company_id) as companies' : ''))
                ->groupBy('removed_at')
                ->orderByDesc('removed_at')
                ->get();

            foreach ($rows as $row) {
                $passes[] = [
                    'table' => $name,
                    'marked_at' => (string) $row->removed_at,
                    'records' => (int) $row->records,
                    'companies' => $scoped ? (int) $row->companies : null,
                    'sync_job_id' => self::jobAround($connection, $name, (string) $row->removed_at),
                ];
            }
        }

        usort($passes, static fn (array $a, array $b): int => strcmp($b['marked_at'], $a['marked_at']));

        return $passes;
    }

    /**
     * Restore the records one pass retired.
     *
     * `$apply` false — the default — counts and changes nothing, which is the dry run the owner's
     * own instruction asks for before a historical repair. True performs it. Either way the answer
     * is the same shape, so a caller reports the same sentence about what would happen and what
     * did.
     *
     * Idempotent in both directions: restoring a pass twice restores nothing the second time,
     * because its rows no longer carry that `removed_at`.
     *
     * @return array{table: string, marked_at: string, records: int, applied: bool}
     */
    public static function undo(
        OdooConnection $connection,
        string $table,
        string $markedAt,
        bool $apply = false,
    ): array {
        $name = self::assertRepairable($table);

        $matching = DB::table($name)
            ->where('odoo_connection_id', $connection->id)
            ->where('removed_at', $markedAt);

        $records = $apply
            // `update` answers how many rows it changed, which is the count and the act in one
            // statement — asking first and updating after would let a concurrent pass change the
            // answer between them.
            ? $matching->update(['removed_at' => null])
            : $matching->count();

        if ($apply && $records > 0) {
            AccountVersion::raise((int) $connection->id);
        }

        return [
            'table' => $name,
            'marked_at' => $markedAt,
            'records' => (int) $records,
            'applied' => $apply,
        ];
    }

    /**
     * The table, if a reconciliation could have retired rows in it.
     *
     * Every caller's table name reaches a query, so it is checked against the registry's own list
     * rather than quoted — a name from a console argument is a name a person typed.
     */
    private static function assertRepairable(string $table): string
    {
        if (! in_array($table, self::tables(), true)) {
            throw new \InvalidArgumentException(
                "'{$table}' is not a mirror table that records an absence. Repairable: "
                .implode(', ', self::tables()).'.',
            );
        }

        return $table;
    }

    /** The synchronisation job that was running over this table when the pass marked. */
    private static function jobAround(OdooConnection $connection, string $table, string $markedAt): ?int
    {
        $models = [];

        foreach (MapperRegistry::steps() as $step) {
            /** @var Mapper $mapper */
            $mapper = app($step['mapper']);

            if ($mapper->table() === $table) {
                $models[] = $step['model'];
            }
        }

        $id = SyncJob::query()
            ->where('odoo_connection_id', $connection->id)
            ->whereIn('model', $models)
            ->where('started_at', '<=', $markedAt)
            ->where(function ($query) use ($markedAt): void {
                $query->whereNull('finished_at')->orWhere('finished_at', '>=', $markedAt);
            })
            ->orderBy('started_at')
            ->value('id');

        return $id === null ? null : (int) $id;
    }
}
