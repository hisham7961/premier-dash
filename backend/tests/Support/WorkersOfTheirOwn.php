<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two processes of the operating system, each with its own connection, that begin at the same moment.
 *
 * What they are to see has to be written for good, so a test with this trait keeps nothing back in a
 * transaction, and the next one finds the database built again.
 */
trait WorkersOfTheirOwn
{
    use RefreshDatabase;

    /** The bar they all wait at. */
    private const BAR = 730_001;

    /** @return list<string|null> */
    protected function connectionsToTransact(): array
    {
        return [];
    }

    /**
     * The next one finds nothing and builds it again. Emptied table by table: one statement for all of them
     * holds a lock on each table, index and rule at once, and a server as it comes has no room for so many.
     */
    protected function tearDownWorkersOfTheirOwn(): void
    {
        RefreshDatabaseState::$migrated = false;

        foreach (Schema::getTableListing('public', schemaQualified: false) as $table) {
            DB::statement('drop table if exists "'.$table.'" cascade');
        }
    }

    /**
     * @param  class-string  $of  a class with a static `work(string ...$with): array`
     * @param  list<list<string>>  $each  what each worker is given
     * @return list<array<string, mixed>> what each came back with
     */
    private function atOnce(string $of, array $each): array
    {
        DB::select('select pg_advisory_lock(?)', [self::BAR]);
        $workers = [];

        foreach ($each as $with) {
            $process = proc_open([PHP_BINARY, '-r', 'require $argv[1]; exit((new class { use \\Tests\\Support\\WorkersOfTheirOwn; })::begin(array_slice($argv, 2)));', '--', base_path('vendor/autoload.php'), base_path(), $of, ...$with],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), ['DB_DATABASE' => DB::getDatabaseName(), 'APP_ENV' => 'testing', 'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync'] + getenv());
            self::assertIsResource($process);
            $workers[] = [$process, $pipes];
        }

        // Nobody is let go before all of them stand at the bar.
        for ($tries = 0; $tries < 600 && (int) DB::scalar("select count(*) from pg_locks where locktype = 'advisory' and objid = ? and not granted", [self::BAR]) < count($each); $tries++) {
            usleep(50_000);
        }

        DB::select('select pg_advisory_unlock(?)', [self::BAR]);
        $came = [];

        foreach ($workers as [$process, $pipes]) {
            [$said, $wrong] = [stream_get_contents($pipes[1]), stream_get_contents($pipes[2])];
            self::assertSame(0, proc_close($process), $said.$wrong);
            $came[] = json_decode((string) $said, true, 16, JSON_THROW_ON_ERROR);
        }

        return $came;
    }

    /** @param  list<string>  $given  where the application stands, whose work it is, and what it is given */
    public static function begin(array $given): int
    {
        [$base, $of] = $given;
        $app = require $base.'/bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();
        DB::select('select pg_advisory_lock_shared(?)', [self::BAR]);
        echo json_encode($of::work(...array_slice($given, 2)), JSON_THROW_ON_ERROR);

        return 0;
    }
}
