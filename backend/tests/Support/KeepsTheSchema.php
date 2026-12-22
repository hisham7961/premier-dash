<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;

/**
 * A test database that these same migrations built is used as it stands.
 *
 * Two hundred migrations take longer than most test files, and almost no run changes one. It is off
 * unless `TEST_SCHEMA_KEPT` is set, so the pipeline and a whole run build theirs from nothing.
 *
 * What built the database is written on the database itself: the migrations, the classes they take
 * their lists from, and how many rows, columns and rules stood in it when they were done. Anything
 * else, a row that a test left behind included, and it is built again.
 */
trait KeepsTheSchema
{
    protected function setUpTraits()
    {
        if (RefreshDatabaseState::$migrated || ! env('TEST_SCHEMA_KEPT', false)
            || ! in_array(RefreshDatabase::class, class_uses_recursive(static::class), true)) {
            return parent::setUpTraits();
        }

        // On a connection of its own: a test's is inside the transaction it takes back at its end.
        $beside = DB::connectUsing('schema-kept', DB::connection()->getConfig(), true);
        $built = self::whatBuildsIt();
        $written = $beside->scalar("select shobj_description(oid, 'pg_database') from pg_database where datname = current_database()");
        RefreshDatabaseState::$migrated = $written === $built.' '.self::whatStandsIn($beside);
        $mustBuild = ! RefreshDatabaseState::$migrated;

        $uses = parent::setUpTraits();

        if ($mustBuild) {
            $beside->statement("comment on database \"{$beside->getDatabaseName()}\" is '{$built} ".self::whatStandsIn($beside)."'");
        }

        DB::purge('schema-kept');

        return $uses;
    }

    /** The migrations, and the classes they read their lists from, two steps deep. */
    private static function whatBuildsIt(): string
    {
        $files = glob(database_path('migrations/*.php')) ?: [];
        $read = [];

        for ($step = 0; $step < 3; $step++) {
            $next = [];

            foreach ($files as $file) {
                $read[$file] = (string) file_get_contents($file);
                preg_match_all('/^use App\\\\([\w\\\\]+);/m', $read[$file], $named);

                foreach ($named[1] as $class) {
                    $path = app_path(str_replace('\\', '/', $class).'.php');
                    if (! isset($read[$path]) && is_file($path)) {
                        $next[$path] = $path;
                    }
                }
            }

            $files = $next;
        }

        ksort($read);

        return sha1(implode("\n", $read));
    }

    private static function whatStandsIn(ConnectionInterface $database): string
    {
        $tables = $database->table('pg_class')->whereRaw("relkind = 'r' and relnamespace = 'public'::regnamespace")->orderBy('relname')->pluck('relname')->all();
        $rows = array_map(static fn (string $table): int => $database->table($table)->count(), $tables);
        $rules = $database->selectOne(<<<'SQL'
            select (select count(*) from pg_attribute a join pg_class c on c.oid = a.attrelid where c.relnamespace = 'public'::regnamespace and a.attnum > 0 and not a.attisdropped) as columns,
                   (select count(*) from pg_constraint where connamespace = 'public'::regnamespace) as constraints,
                   (select count(*) from pg_trigger) as triggers
            SQL);

        return sha1(json_encode([$tables, $rows, $rules], JSON_THROW_ON_ERROR));
    }
}
