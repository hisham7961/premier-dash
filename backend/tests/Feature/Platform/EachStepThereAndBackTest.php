<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ADatabaseInUse;
use Tests\Support\WorkersOfTheirOwn;
use Tests\TestCase;

/**
 * From the release that has the legal center to this one, back, and forward again, on a database in use.
 *
 * Every migration there is after that release is taken, and every table, so one that comes later is held to
 * the same. `tools/upgrade/rehearse.sh` does it with invented records in every table.
 */
final class EachStepThereAndBackTest extends TestCase
{
    use ADatabaseInUse;
    use WorkersOfTheirOwn;

    /** The last migration of the release before this one. */
    private const BEFORE = '2027_04_19_090000_an_entry_may_carry_more_than_one_tax';

    #[Test]
    public function every_record_of_the_release_before_stays_as_it_was_on_the_way_back_and_forward_again(): void
    {
        $this->inUse();
        // What the older release has no word for goes with it, and is no record of its own.
        $gone = DB::table('tasks')->whereRaw("kind like '%.%'")->count();
        $this->assertGreaterThan(8, $gone);
        $before = $this->records();
        $migrations = $this->migrations();
        $this->assertGreaterThan(55, count($migrations));

        $this->take(array_reverse($migrations), 'down');

        $older = $this->records();
        $this->assertLessThan(count($before) - 100, count($older));
        $lost = $olderColumns = [];

        foreach ($older as $table => $rows) {
            $olderColumns[$table] = $this->columns($table);
            $columns = array_flip($olderColumns[$table]);
            // Permissions that came with this release go with it, and so do grants of them.
            $kept = array_map(static fn (array $row): array => array_intersect_key($row, $columns), $before[$table]);
            $missing = array_diff(array_map(json_encode(...), $rows), array_map(json_encode(...), $kept));
            $missing === [] || $lost[$table] = array_slice($missing, 0, 2);

            // So does whatever the older release would show by a bare name of one of the newer centers.
            $named = count(array_filter($before[$table], static fn (array $row): bool => preg_match('/^(workforce|enterprise)/', (string) ($row['operation'] ?? $row['type'] ?? '')) === 1));

            if (! in_array($table, ['permissions', 'permission_role', 'permission_user'], true)) {
                $this->assertCount(count($before[$table]) - ($table === 'tasks' ? $gone : $named), $rows, $table);
            }
        }

        $this->assertSame([], $lost);
        $this->assertSame([], array_filter(array_column($older['permissions'], 'key'), static fn (string $key): bool => preg_match('/^(workforce|enterprise)/', $key) === 1));

        $this->take($migrations, 'up');

        $after = $this->records();
        $this->assertEqualsCanonicalizing(array_keys($before), array_keys($after));

        foreach ($older as $table => $rows) {
            $of = array_flip($olderColumns[$table]);
            $now = array_map(static fn (array $row): string => (string) json_encode(array_intersect_key($row, $of)), $after[$table]);
            $this->assertSame([], array_values(array_diff(array_map(json_encode(...), $rows), $now)), $table);
        }
    }

    /** @return list<string> */
    private function columns(string $table): array
    {
        return array_column(DB::select('select column_name from information_schema.columns where table_schema = current_schema() and table_name = ?', [$table]), 'column_name');
    }

    /** @return list<Migration> */
    private function migrations(): array
    {
        $after = array_filter(glob(database_path('migrations/*.php')) ?: [], static fn (string $file): bool => basename($file, '.php') > self::BEFORE);

        return array_map(static fn (string $file): Migration => require $file, array_values($after));
    }

    /**
     * Each step is taken for good before the next, as an upgrade takes them. All of them in one transaction hold a
     * lock on everything there ever was, and a database server as it comes has no room for so many.
     *
     * @param  list<Migration>  $steps
     */
    private function take(array $steps, string $way): void
    {
        foreach ($steps as $one) {
            $one->withinTransaction ? DB::transaction(static fn () => $one->{$way}()) : $one->{$way}();
        }
    }
}
