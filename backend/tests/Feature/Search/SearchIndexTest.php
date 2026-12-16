<?php

declare(strict_types=1);

namespace Tests\Feature\Search;

use App\Models\Partner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Global search has to be able to use an index, and nothing else in the suite checks that.
 *
 * `GlobalSearch` searches with `ILIKE '%term%'`. A btree index cannot serve a leading
 * wildcard: PostgreSQL reads every row and tests the pattern on each. The mirror's btree
 * indexes on `partners.name`, `products.name` and the rest therefore did nothing for search,
 * which is easy to miss, because the query is correct and fast on a small database and
 * degrades quietly as the mirror fills.
 *
 * So this asks the planner, which is the only authority on whether an index is usable, with
 * sequential scans switched off for the statement. That is the question worth asking in a test:
 * *can* this predicate be answered from an index? Whether the planner prefers to is a function
 * of how many rows the table holds, and a test fixture holds far fewer than the mirror — a
 * suite that seeded enough rows to flip that choice would take minutes and would still be
 * asserting something about this machine rather than about the schema.
 *
 * The assertion is on the shape of the plan, never on a duration: a timing assertion in a test
 * suite measures the machine it ran on. Measured outside the suite on 200,000 rows with the
 * same predicate shape: 243.3 ms by sequential scan against 0.13 ms by bitmap index scan. That
 * figure lives in the migration's note.
 */
final class SearchIndexTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_planner_can_reach_a_partner_by_a_mid_word_match(): void
    {
        [$connection] = $this->seedCompanies();

        $rows = [];

        for ($i = 0; $i < 500; $i++) {
            $rows[] = [
                'odoo_connection_id' => $connection->id,
                'odoo_id' => 900000 + $i,
                'name' => 'Partner '.$i,
                'display_name' => 'Partner '.$i.' General Trading W.L.L.',
                'email' => 'partner'.$i.'@example.test',
                'phone' => '+965 2'.str_pad((string) $i, 6, '0', STR_PAD_LEFT),
                'is_customer' => true,
                'is_supplier' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        foreach (array_chunk($rows, 1000) as $chunk) {
            Partner::query()->insert($chunk);
        }

        // Without statistics the planner has nothing to prefer an index on.
        DB::statement('ANALYZE partners');

        $plan = $this->planFor(
            "SELECT id FROM partners
             WHERE display_name ILIKE '%3217 Gen%'
                OR email ILIKE '%3217 Gen%'
                OR phone ILIKE '%3217 Gen%'
                OR mobile ILIKE '%3217 Gen%'",
        );

        self::assertStringContainsString('Bitmap Index Scan', $plan, "The planner fell back to a scan:\n".$plan);
        self::assertStringContainsString('trgm_index', $plan, "No trigram index was used:\n".$plan);
        self::assertStringNotContainsString('Seq Scan on partners', $plan, "Still reading every row:\n".$plan);
    }

    /**
     * The plan PostgreSQL would use if it could not read the table sequentially.
     *
     * `enable_seqscan = off` does not forbid a sequential scan — PostgreSQL prices it
     * absurdly high and still falls back to it when nothing else can answer the predicate.
     * So a plan that comes back without one is proof that an index genuinely covers the
     * query, which is exactly the claim being tested.
     */
    private function planFor(string $sql): string
    {
        DB::statement('SET LOCAL enable_seqscan = off');

        return implode("\n", array_map(
            static fn (object $row): string => (string) $row->{'QUERY PLAN'},
            DB::select('EXPLAIN '.$sql),
        ));
    }
}
