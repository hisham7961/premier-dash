<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Domain\Sync\SyncRunner;
use App\Models\Company;
use App\Models\Partner;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Sync\Support\Odoo19KeysetProvider;
use Tests\TestCase;

/**
 * The page boundary that lands inside one Odoo second.
 *
 * Odoo stores `write_date` with PostgreSQL microsecond precision and ORDER BY sorts on those
 * microseconds, but the value it puts on the wire is truncated to the second
 * (odoo/orm/fields_temporal.py:256-265). So a cursor built from the wire value cannot name a
 * position inside a second, and the ids inside one second are in no particular order relative
 * to the microseconds — a record written later in the second can carry a lower id than one
 * written earlier.
 *
 * Resuming on `write_date > W OR (write_date = W AND id > I)` therefore loses every record of
 * the boundary second whose id sorts below the cursor's, permanently: the checkpoint advances
 * past it and no later incremental window reaches back to it. Resuming on `write_date >= W AND
 * id > I` loses it too, for the same reason — the ids are not monotonic in the microseconds.
 *
 * `Odoo19KeysetProvider` reproduces exactly the two behaviours this rests on: microsecond
 * storage with second-precision serialisation, and the domain rewrites of
 * odoo/orm/domains.py:1617-1668. Fixture only; no live Odoo was contacted to build it.
 */
final class KeysetBoundaryTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Three records written in three different transactions inside one wall-clock second,
     * with their ids deliberately out of microsecond order: 9 at .100, 11 at .200, 3 at .300.
     *
     * @return list<array<string, mixed>>
     */
    private function boundaryRows(): array
    {
        return [
            ['id' => 9, 'name' => 'Nine', 'currency_id' => [1, 'KWD'], 'write_date_us' => '2026-12-01 08:00:00.100000'],
            ['id' => 11, 'name' => 'Eleven', 'currency_id' => [1, 'KWD'], 'write_date_us' => '2026-12-01 08:00:00.200000'],
            ['id' => 3, 'name' => 'Three', 'currency_id' => [1, 'KWD'], 'write_date_us' => '2026-12-01 08:00:00.300000'],
        ];
    }

    #[Test]
    public function every_record_of_a_second_that_straddles_a_page_boundary_is_read(): void
    {
        [$connection] = $this->seedCompanies();
        config(['odoo.overlap_minutes' => 10]);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-13 09:00:00'));

        $provider = new Odoo19KeysetProvider($this->boundaryRows(), pageSize: 1);
        $job = (new SyncRunner($connection, $provider))->run('companies', 'incremental');

        $mirrored = Company::query()->withoutGlobalScopes()
            ->where('odoo_connection_id', $connection->id)
            ->whereIn('odoo_id', [3, 9, 11])
            ->orderBy('odoo_id')
            ->pluck('odoo_id')
            ->all();

        self::assertSame([3, 9, 11], array_map(intval(...), $mirrored), implode("\n", [
            'Every record of the boundary second must reach the mirror. Calls made:',
            ...array_map(
                static fn (array $c): string => 'offset '.$c['offset'].' domain '.json_encode($c['domain']).' -> '.json_encode($c['returned']),
                $provider->calls,
            ),
        ]));

        self::assertSame('succeeded', $job->status);
        self::assertSame(0, (int) $job->records_skipped);
    }

    #[Test]
    public function a_reconcile_does_not_mark_a_record_it_skipped_as_removed(): void
    {
        [$connection] = $this->seedCompanies();

        // All three already mirrored, as they would be after an earlier successful import.
        foreach ([[9, 'Nine'], [11, 'Eleven'], [3, 'Three']] as [$id, $name]) {
            DB::table('partners')->insert([
                'odoo_connection_id' => $connection->id, 'odoo_id' => $id, 'name' => $name,
                'display_name' => $name, 'commercial_partner_odoo_id' => $id,
                'is_company' => true, 'is_customer' => true, 'active' => true,
                'created_at' => now(), 'updated_at' => now(), 'synced_at' => now(),
            ]);
        }

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-13 03:17:00'));

        $rows = [
            ['id' => 9, 'name' => 'Nine', 'write_date_us' => '2026-12-01 08:00:00.100000'],
            ['id' => 11, 'name' => 'Eleven', 'write_date_us' => '2026-12-01 08:00:00.200000'],
            ['id' => 3, 'name' => 'Three', 'write_date_us' => '2026-12-01 08:00:00.300000'],
        ];

        $job = (new SyncRunner($connection, new Odoo19KeysetProvider($rows, pageSize: 1)))->run('partners', 'reconcile');

        self::assertSame(0, (int) $job->records_removed, 'the nightly reconcile marked a record Odoo still has as removed');

        foreach ([9, 11, 3] as $odooId) {
            $row = DB::table('partners')
                ->where('odoo_connection_id', $connection->id)
                ->where('odoo_id', $odooId)
                ->first();

            self::assertNotNull($row);
            self::assertNull($row->removed_at, "partner {$odooId} exists in Odoo and must not be marked removed");
        }

        self::assertSame(0, Partner::query()->withoutGlobalScopes()->whereNotNull('removed_at')->count());
    }

    #[Test]
    public function a_second_wider_than_the_resume_id_limit_still_reads_every_record(): void
    {
        // Beyond the limit the resume cannot carry the ids of the second it is inside, so it
        // degrades to `write_date >= second` with an offset over that second's own records.
        // The walk must still terminate and still read every record exactly once.
        [$connection] = $this->seedCompanies();
        config(['odoo.overlap_minutes' => 10, 'odoo.resume_id_limit' => 2]);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-13 09:00:00'));

        $rows = [];

        foreach ([9, 11, 3, 7, 5] as $n => $id) {
            $rows[] = [
                'id' => $id,
                'name' => 'Row '.$id,
                'currency_id' => [1, 'KWD'],
                'write_date_us' => sprintf('2026-12-01 08:00:00.%06d', ($n + 1) * 100_000),
            ];
        }

        $provider = new Odoo19KeysetProvider($rows, pageSize: 1);
        (new SyncRunner($connection, $provider))->run('companies', 'incremental');

        $mirrored = Company::query()->withoutGlobalScopes()
            ->where('odoo_connection_id', $connection->id)
            ->whereIn('odoo_id', [3, 5, 7, 9, 11])
            ->orderBy('odoo_id')
            ->pluck('odoo_id')
            ->all();

        self::assertSame([3, 5, 7, 9, 11], array_map(intval(...), $mirrored));
        self::assertLessThan(12, count($provider->calls), 'the degraded resume must advance, not re-read the second forever');
    }

    #[Test]
    public function the_walk_crosses_from_one_second_into_the_next(): void
    {
        // The resume carries ids only for the second it is inside. Once the boundary second
        // moves on, the set must reset, or the domain grows without bound over a long walk.
        [$connection] = $this->seedCompanies();
        config(['odoo.overlap_minutes' => 10]);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-13 09:00:00'));

        $rows = [
            ['id' => 9, 'name' => 'Nine', 'currency_id' => [1, 'KWD'], 'write_date_us' => '2026-12-01 08:00:00.100000'],
            ['id' => 3, 'name' => 'Three', 'currency_id' => [1, 'KWD'], 'write_date_us' => '2026-12-01 08:00:00.300000'],
            ['id' => 11, 'name' => 'Eleven', 'currency_id' => [1, 'KWD'], 'write_date_us' => '2026-12-01 08:00:01.050000'],
            ['id' => 4, 'name' => 'Four', 'currency_id' => [1, 'KWD'], 'write_date_us' => '2026-12-01 08:00:01.900000'],
        ];

        $provider = new Odoo19KeysetProvider($rows, pageSize: 1);
        (new SyncRunner($connection, $provider))->run('companies', 'incremental');

        $mirrored = Company::query()->withoutGlobalScopes()
            ->where('odoo_connection_id', $connection->id)
            ->whereIn('odoo_id', [3, 4, 9, 11])
            ->orderBy('odoo_id')
            ->pluck('odoo_id')
            ->all();

        self::assertSame([3, 4, 9, 11], array_map(intval(...), $mirrored));

        $firstSecond = [9, 3];
        $secondSecond = [11, 4];
        $exclusions = [];

        foreach ($provider->calls as $call) {
            foreach ($call['domain'] as $leaf) {
                if (is_array($leaf) && ($leaf[0] ?? null) === 'id' && ($leaf[1] ?? null) === 'not in') {
                    $exclusions[] = array_values((array) $leaf[2]);
                }
            }
        }

        self::assertNotSame([], $exclusions);

        foreach ($exclusions as $excluded) {
            self::assertTrue(
                $excluded === array_values(array_intersect($firstSecond, $excluded))
                    || $excluded === array_values(array_intersect($secondSecond, $excluded)),
                'the resume must carry only the ids of the second it is inside, not '.json_encode($excluded),
            );
        }

        // And it did leave the first second behind rather than accumulating across both.
        self::assertContains([11], $exclusions);
    }
}
