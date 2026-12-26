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
        $steps = array_map(static fn (string $file): object => require $file, glob(database_path('migrations/2027_08_02_*.php')) ?: []);
        self::assertCount(7, $steps);
        // Theirs alone: other parts of the fabric have tables and steps of their own.
        preg_match_all("/Schema::create\('(fabric_\w+)'/", implode('', array_map(file_get_contents(...), glob(database_path('migrations/2027_08_02_*.php')) ?: [])), $made);
        $before = $this->shape($made[1]);
        self::assertGreaterThan(400, count($before));

        foreach (array_reverse($steps) as $step) {
            $step->down();
        }

        self::assertSame([], $this->shape($made[1]));
        self::assertFalse(Schema::hasTable('fabric_orders'));
        self::assertSame(2, DB::table('connect_sources')->where('legal_entity_id', $this->ours->id)->count());

        foreach ($steps as $step) {
            $step->up();
        }

        self::assertSame($before, $this->shape($made[1]));
        $this->assertTaken(['fresh' => 1], $this->takeIn($this->shop, 'orders', $this->order()));
    }

    /**
     * @param  list<string>  $tables
     * @return list<string> columns, rules, indexes and what watches over them
     */
    private function shape(array $tables): array
    {
        $these = '{'.implode(',', $tables).'}';

        return array_column(DB::select(<<<'SQL'
            select said from (
                select table_name || '.' || column_name || ' ' || udt_name || ' ' || is_nullable as said from information_schema.columns where table_schema = current_schema() and table_name = any(?::text[])
                union all select conrelid::regclass || ' ' || conname || ' ' || pg_get_constraintdef(oid) from pg_constraint where conrelid::regclass::text = any(?::text[])
                union all select indexdef from pg_indexes where schemaname = current_schema() and tablename = any(?::text[]) and indexname not like '%\_of\_a\_thing'
                union all select tgrelid::regclass || ' ' || tgname from pg_trigger where not tgisinternal and tgrelid::regclass::text = any(?::text[])
            ) as all_of_it order by said
            SQL, [$these, $these, $these, $these]), 'said');
    }
}
