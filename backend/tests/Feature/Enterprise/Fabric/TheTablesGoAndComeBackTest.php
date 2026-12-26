<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Fabric;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FabricWorld;
use Tests\TestCase;

/** An older release takes these tables away with their rows, and this one makes them again, whatever was in them. */
final class TheTablesGoAndComeBackTest extends TestCase
{
    use FabricWorld;
    use RefreshDatabase;

    #[Test]
    public function with_rows_in_them_the_tables_go_and_come_back_as_they_were_and_the_sources_stay(): void
    {
        $this->openTheFabric();
        $this->takeIn($this->shop, 'orders', $this->order());
        // Those of this release that make one, of whichever piece: a later one adds datasets.
        $files = array_filter(glob(database_path('migrations/2027_*.php')) ?: [], static fn (string $file): bool => preg_match("/dropIfExists\\((?:'fabric_|\\$)/", (string) file_get_contents($file)) === 1 && str_contains((string) file_get_contents($file), 'fabric_'));
        $steps = array_map(static fn (string $file): object => require $file, array_values($files));
        self::assertCount(7, array_filter($files, static fn (string $file): bool => str_contains($file, '/2027_08_02_')));
        $before = $this->shape();
        self::assertGreaterThan(400, count($before));

        foreach (array_reverse($steps) as $step) {
            $step->down();
        }

        self::assertSame([], $this->shape());
        self::assertFalse(Schema::hasTable('fabric_orders'));
        self::assertSame(2, DB::table('connect_sources')->where('legal_entity_id', $this->ours->id)->count());

        foreach ($steps as $step) {
            $step->up();
        }

        self::assertSame($before, $this->shape());
        $this->assertTaken(['fresh' => 1], $this->takeIn($this->shop, 'orders', $this->order()));
    }

    /** @return list<string> columns, rules, indexes and what watches over them */
    private function shape(): array
    {
        return array_column(DB::select(<<<'SQL'
            select said from (
                select table_name || '.' || column_name || ' ' || udt_name || ' ' || is_nullable as said from information_schema.columns where table_schema = current_schema() and table_name like 'fabric\_%'
                union all select conrelid::regclass || ' ' || conname || ' ' || pg_get_constraintdef(oid) from pg_constraint where conrelid::regclass::text like 'fabric\_%'
                union all select indexdef from pg_indexes where schemaname = current_schema() and tablename like 'fabric\_%'
                union all select tgrelid::regclass || ' ' || tgname from pg_trigger where not tgisinternal and tgrelid::regclass::text like 'fabric\_%'
            ) as all_of_it order by said
            SQL), 'said');
    }
}
