<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Models\AccountingEntryLine;
use App\Models\Invoice;
use App\Models\LegalEntity;
use App\Models\Partner;
use App\Models\Payment;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Every column a search box matches with a leading wildcard has a GIN trigram index.
 *
 * `ILIKE '%term%'` cannot use a btree index — Postgres reads every row and tests the pattern —
 * so `partners_name_index` and its siblings do nothing for a search box. `pg_trgm` plus a GIN
 * index per searched column is what makes the predicate indexable, and
 * `2026_12_17_010000_trigram_indexes_for_global_search` created seventeen of them.
 *
 * Seventeen was the whole of `GlobalSearch::definitions()` and not the whole of the
 * application. Four record lists carry their own search box over eleven further columns, and
 * `partners` is the one that shows why a list is not a guard: the migration indexed
 * `display_name`, the ledger searches `name`, and the table looked covered. Measured on
 * 200,000 rows that is ~115 ms per keystroke-triggered query against ~0.1 ms for the invoice
 * list beside it, on the same instance the sync writes to, growing linearly with the mirror.
 *
 * So this test does not hold a list. It reads the `ilike` call sites out of the source, maps
 * each to the table its model or its query names, and asks `pg_indexes` whether that pair is
 * indexed. A search box added next year fails here rather than quietly scanning.
 */
final class SearchIndexCoverageTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The files that hold a search box.
     *
     * @var list<string>
     */
    private const SOURCES = [
        'app/Domain/Business/GlobalSearch.php',
        'app/Domain/Legal/Workspace/LegalSearch.php',
        'app/Domain/Legal/Workspace/Search/LawKinds.php',
        'app/Domain/Legal/Workspace/Search/RegisterKinds.php',
        'app/Domain/Legal/Workspace/Search/GroupKinds.php',
        'app/Domain/Legal/Workspace/Search/WorkKinds.php',
        'app/Domain/Legal/Workspace/Search/OutsideKinds.php',
        'app/Providers/Legal/FindingsInSearch.php',
        'app/Http/Controllers/Api/V1/Legal/LegalEntityController.php',
        'app/Http/Controllers/Api/V1/DeliveryController.php',
        'app/Http/Controllers/Api/V1/InventoryController.php',
        'app/Http/Controllers/Api/V1/InvoiceController.php',
        'app/Http/Controllers/Api/V1/LedgerController.php',
        'app/Http/Controllers/Api/V1/OrderController.php',
        'app/Http/Controllers/Api/V1/PaymentController.php',
        'app/Http/Controllers/Api/V1/ProductController.php',
        'app/Http/Controllers/Api/V1/PurchaseOrderController.php',
        'app/Http/Controllers/Api/V1/Admin/UserAdminController.php',
    ];

    /**
     * The parts of the global search. Each names a model per block, and all but the first are handed
     * their pattern by it, wildcards and all.
     *
     * @var list<string>
     */
    private const KINDS_OF_RECORD = [
        'GlobalSearch', 'LegalSearch', 'LawKinds', 'RegisterKinds', 'GroupKinds', 'WorkKinds', 'OutsideKinds', 'FindingsInSearch',
    ];

    /**
     * Tables whose search box is deliberately left to a sequential scan, and why.
     *
     * An exemption is a measurement, not an opinion: a GIN index costs every write to the
     * table and only pays for itself where the read it serves is over enough rows to notice.
     *
     * @var array<string, string>
     */
    private const UNINDEXED_BY_DECISION = [
        // The accounts of one business: the owner plus the readers they have delegated to.
        // Tens of rows, not thousands, and the only reader of this box is an administrator on
        // the user-admin screen. A seq scan over a table that fits in one heap page is faster
        // than the index lookup, and the index would be paid for on every password change.
        'users' => 'a bounded table — one business\'s own accounts, tens of rows',
    ];

    /**
     * The table each searched model writes to, for the call sites that search through a model
     * rather than naming a table.
     *
     * Resolved from the model rather than guessed, so a renamed table fails here.
     *
     * @var array<string, class-string>
     */
    private const MODELS = [
        'DeliveryController' => Shipment::class,
        'InvoiceController' => Invoice::class,
        'LegalEntityController' => LegalEntity::class,
        'LedgerController' => AccountingEntryLine::class,
        'OrderController' => SalesOrder::class,
        'PaymentController' => Payment::class,
        'ProductController' => Product::class,
        'PurchaseOrderController' => PurchaseOrder::class,
        'UserAdminController' => User::class,
    ];

    #[Test]
    public function every_leading_wildcard_search_column_has_a_gin_trigram_index(): void
    {
        $pairs = $this->searchedPairs();

        // Not vacuous. The record lists and the parts of the global search come to more than
        // ninety in all; a scan that found a handful has stopped reading the sources.
        self::assertGreaterThanOrEqual(
            90,
            count($pairs),
            'the source scan found too few ilike call sites to be reading the application',
        );

        $indexed = $this->trigramIndexedColumns();

        // And the inventory has to have found something, or every pair would "pass".
        self::assertNotEmpty($indexed, 'no GIN trigram index exists at all; is pg_trgm installed?');

        $missing = [];

        foreach ($pairs as $pair) {
            [$table, $column] = $pair;

            if (isset(self::UNINDEXED_BY_DECISION[$table])) {
                continue;
            }

            if (! isset($indexed[$table][$column])) {
                $missing[] = $table.'.'.$column;
            }
        }

        sort($missing);

        self::assertSame(
            [],
            $missing,
            "these columns are matched with ILIKE '%term%' and have no gin (… gin_trgm_ops) index, "
            ."so every keystroke reads the whole table:\n  ".implode("\n  ", $missing),
        );
    }

    /**
     * Two migrations that each index the same column under names of their own both succeed, and
     * from then on every write pays twice.
     */
    #[Test]
    public function no_column_carries_two_indexes_for_the_same_search(): void
    {
        $twice = DB::select(<<<'SQL'
            select t.relname || ': ' || string_agg(i.relname, ', ' order by i.relname) as said
            from pg_index x
            join pg_class t on t.oid = x.indrelid
            join pg_class i on i.oid = x.indexrelid
            join pg_namespace n on n.oid = t.relnamespace and n.nspname = current_schema()
            join pg_am m on m.oid = i.relam and m.amname = 'gin'
            group by t.relname, x.indrelid, x.indkey::text, x.indclass::text,
                pg_get_expr(x.indexprs, x.indrelid), pg_get_expr(x.indpred, x.indrelid)
            having count(*) > 1
            order by 1
            SQL);

        self::assertSame([], array_column($twice, 'said'));
    }

    #[Test]
    public function an_exempt_table_is_exempt_for_a_reason_that_is_still_true(): void
    {
        // An exemption that outlives its premise is how a list becomes wrong. `users` is
        // exempt because it is bounded by the number of people in one business; if the schema
        // ever makes it something else, this is where that is noticed.
        foreach (array_keys(self::UNINDEXED_BY_DECISION) as $table) {
            self::assertContains(
                $table,
                array_map(static fn (array $p): string => $p[0], $this->searchedPairs()),
                "{$table} is exempted from the index rule and nothing searches it any more; "
                .'remove the exemption.',
            );
        }
    }

    /**
     * Every (table, column) pair reached by a leading-wildcard `ilike`.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function searchedPairs(): array
    {
        $pairs = [];

        foreach (self::SOURCES as $relative) {
            $path = base_path($relative);
            self::assertFileExists($path, $relative.' is named as a search surface and is not there');

            $source = (string) file_get_contents($path);
            $class = basename($relative, '.php');

            // The leading wildcard is what makes a btree useless, so only those count. Every
            // search box in this application builds it the same way.
            if (! str_contains($source, "'%'.") && ! in_array($class, self::KINDS_OF_RECORD, true)) {
                continue;
            }

            preg_match_all(
                "/->(?:or)?[wW]here(?:Has)?\(\s*'([A-Za-z_.]+)'\s*,\s*'ilike'/",
                $source,
                $matches,
                PREG_OFFSET_CAPTURE,
            );

            foreach ($matches[1] as [$reference, $at]) {
                $pairs[] = $this->resolve($class, $source, $reference, $at);
            }

            // `orWhereHas('partner', fn ($p) => $p->where('name', 'ilike', …))` searches the
            // related table, not this one. Matched separately because the column and the
            // relation are in different argument positions.
            preg_match_all(
                "/orWhereHas\(\s*'([A-Za-z_]+)'.{0,120}?->where\(\s*'([A-Za-z_]+)'\s*,\s*'ilike'/s",
                $source,
                $related,
            );

            foreach ($related[1] as $index => $relation) {
                $pairs[] = [$this->tableOfRelation($relation), $related[2][$index]];
            }
        }

        // Unique, preserving the list shape.
        $unique = [];

        foreach ($pairs as $pair) {
            $unique[$pair[0].'.'.$pair[1]] = $pair;
        }

        return array_values($unique);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolve(string $class, string $source, string $reference, int $at): array
    {
        // `products.name` names its table outright — a joined query.
        if (str_contains($reference, '.')) {
            [$table, $column] = explode('.', $reference, 2);

            return [$table, $column];
        }

        // The parts of the global search name a model per block; the controllers have one each.
        if (in_array($class, self::KINDS_OF_RECORD, true)) {
            return [$this->tableAbove($source, $at, $reference), $reference];
        }

        // The lots endpoint is the one controller that searches a second model.
        if ($class === 'InventoryController') {
            return ['inventory_lots', $reference];
        }

        $model = self::MODELS[$class] ?? null;
        self::assertNotNull($model, $class.' searches with ilike and names no model here');

        return [(new $model)->getTable(), $reference];
    }

    /**
     * Which block of a search registry a column belongs to: the model queried nearest above it, or
     * the one its rows are presented as where the block is handed its query by another class.
     *
     * By where the column stands, not by its name. Looked up by name, `title` on six registers was
     * six questions about the first of them.
     */
    private function tableAbove(string $source, int $at, string $column): string
    {
        $block = (int) strrpos(substr($source, 0, $at), "'query' =>");
        preg_match_all('/([A-Za-z]+)::query\(\)/', substr($source, $block, $at - $block), $models);

        if ($models[1] === []) {
            preg_match('/->map\((?:static )?fn \(([A-Za-z]+) \$/', substr($source, $at), $presented);
            $models[1] = array_slice($presented, 1);
        }

        self::assertNotEmpty($models[1], 'nothing says whose column '.$column.' is in the search registry');

        $class = 'App\\Models\\'.end($models[1]);
        self::assertTrue(class_exists($class), $class.' does not exist');

        return (new $class)->getTable();
    }

    private function tableOfRelation(string $relation): string
    {
        // Only one relation is searched this way, and naming it rather than reflecting over
        // every model keeps the failure readable.
        self::assertSame('partner', $relation, 'a new searched relation needs a table here');

        return (new Partner)->getTable();
    }

    /**
     * Every column carrying a GIN trigram index, as the database reports it.
     *
     * @return array<string, array<string, true>>
     */
    private function trigramIndexedColumns(): array
    {
        $rows = DB::select(
            "select tablename, indexdef from pg_indexes
             where schemaname = current_schema() and indexdef ilike '%gin_trgm_ops%'",
        );

        $indexed = [];

        foreach ($rows as $row) {
            if (preg_match('/\(\s*([A-Za-z_]+)\s+gin_trgm_ops\s*\)/', (string) $row->indexdef, $m) === 1) {
                $indexed[(string) $row->tablename][$m[1]] = true;
            }
        }

        return $indexed;
    }
}
