<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Sync\MapperRegistry;
use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The scope columns V4 §29 depends on, held against Postgres rather than against a convention.
 *
 * A global scope writes SQL from the model's assumptions about its own table. Where those
 * assumptions are wrong the query does not fail closed — it fails *loudly*, with a database error
 * about a column that does not exist, and a reader meets a 500 instead of their data. Worse, a
 * column that exists but is nullable fails closed for some rows and open for others, which is the
 * shape of leak nobody notices.
 *
 * So the assumptions are checked here, against the live schema, on every run.
 */
final class LegalSchemaScopeTest extends TestCase
{
    use RefreshDatabase;

    /** The day the first table of the centre was made. What the mirror gained since is taken out by name. */
    private const THE_CENTRE_BEGINS = '2026_12_30_090000';

    /** What the synchroniser writes on every row it copies, and nothing else in the platform has. */
    private const ONLY_THE_MIRROR_HAS = ['odoo_id', 'synced_at', 'odoo_write_date'];

    /** Words any register may use of itself. Sharing them makes no table a copy of another. */
    private const ORDINARY_COLUMNS = [
        'id', 'company_id', 'odoo_connection_id', 'created_at', 'updated_at', 'removed_at',
        'name', 'name_ar', 'code', 'country_code', 'currency_code', 'active', 'is_active', 'sequence', 'state', 'type', 'date', 'note', 'description',
    ];

    /**
     * Every model under `app/Models` using a trait, as class names.
     *
     * @return list<class-string<Model>>
     */
    private function modelsUsing(string $trait): array
    {
        $found = [];

        /** @var iterable<\SplFileInfo> $files */
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Models')));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $class = 'App\\Models\\'.$file->getBasename('.php');

            if (! class_exists($class)) {
                continue;
            }

            if (in_array($trait, class_uses_recursive($class), true)) {
                $found[] = $class;
            }
        }

        sort($found);

        return $found;
    }

    #[Test]
    public function every_legal_scoped_model_has_the_column_its_scope_filters_on(): void
    {
        $models = $this->modelsUsing(LegalEntityScoped::class);

        $this->assertNotEmpty($models, 'no model uses LegalEntityScoped — this guard would be vacuous');

        $missing = [];

        foreach ($models as $class) {
            /** @var Model $model */
            $model = new $class;
            $column = method_exists($model, 'legalEntityScopeColumn')
                ? $model->legalEntityScopeColumn()
                : 'legal_entity_id';

            if (! $this->columnExists($model->getTable(), $column)) {
                $missing[] = $class.' expects '.$model->getTable().'.'.$column;
            }
        }

        $this->assertSame(
            [],
            $missing,
            "LegalEntityScope would write SQL naming a column that does not exist, which is a 500\n"
            .'rather than a closed door: '.implode('; ', $missing),
        );
    }

    #[Test]
    public function every_legal_scope_column_is_not_null(): void
    {
        $nullable = [];

        foreach ($this->modelsUsing(LegalEntityScoped::class) as $class) {
            /** @var Model $model */
            $model = new $class;
            $column = method_exists($model, 'legalEntityScopeColumn')
                ? $model->legalEntityScopeColumn()
                : 'legal_entity_id';

            if ($this->columnIsNullable($model->getTable(), $column)) {
                $nullable[] = $model->getTable().'.'.$column;
            }
        }

        $this->assertSame(
            [],
            $nullable,
            'A legal scope column is nullable: '.implode(', ', $nullable)."\n"
            ."A row with a null scope is matched by no `whereIn` and belongs to nobody, so it is\n"
            ."invisible to every reader including the owner — or, if a later session adds an\n"
            ."`IS NULL` branch to make it visible, visible to all of them. §29 has no nullable\n"
            .'case: a legal fact belongs to exactly one legal person.',
        );
    }

    #[Test]
    public function no_legal_scoped_model_declares_a_nullable_escape_hatch(): void
    {
        $offenders = [];

        foreach ($this->modelsUsing(LegalEntityScoped::class) as $class) {
            if (method_exists($class, 'legalEntityColumnIsNullable')) {
                $offenders[] = $class;
            }
        }

        $this->assertSame(
            [],
            $offenders,
            'A legal model declares a nullable-scope escape hatch: '.implode(', ', $offenders)."\n"
            ."`CompanyScoped` has one because Odoo shares contacts and products between the\n"
            ."companies of one database and leaves their company_id null. Nothing is shared between\n"
            .'legal entities, so this hatch has no legitimate use and LegalEntityScope ignores it.',
        );
    }

    /**
     * The trap on the company side, which has been live since V3 and had no guard.
     *
     * `CompanyScope` branches on `companyColumnIsNullable()`. When it is true the scope adds a
     * second predicate naming `<table>.odoo_connection_id` — and a model that declared itself
     * nullable without having that column would produce SQL referencing a column that does not
     * exist. Not a closed door: a database error on every query, for every caller, including the
     * owner.
     *
     * `CompanyScope` guards the *empty-set* case already ("a nullable-company model that did not
     * mirror Odoo would have no connection column, and failing closed on its shared rows is the
     * right answer to that") — but only when the connection set happens to be empty. With a
     * non-empty set, which is every ordinary request, the bad SQL is written. The pre-V4 reuse
     * inventory flagged this as the reader's hard trap; this is the assertion it asked for.
     */
    #[Test]
    public function every_nullable_company_model_has_the_connection_column_the_scope_will_name(): void
    {
        $models = $this->modelsUsing(CompanyScoped::class);

        $this->assertNotEmpty($models, 'no model uses CompanyScoped — this guard would be vacuous');

        $nullableModels = [];
        $missing = [];

        foreach ($models as $class) {
            /** @var Model $model */
            $model = new $class;

            if (! method_exists($model, 'companyColumnIsNullable') || ! $model->companyColumnIsNullable()) {
                continue;
            }

            $nullableModels[] = $class;

            if (! $this->columnExists($model->getTable(), 'odoo_connection_id')) {
                $missing[] = $class.' ('.$model->getTable().')';
            }
        }

        $this->assertNotEmpty(
            $nullableModels,
            'no model declares companyColumnIsNullable() — either the shared-row case has gone, in '
            .'which case CompanyScope can lose its branch, or this guard is reading the wrong thing',
        );

        $this->assertSame(
            [],
            $missing,
            "A model says its company_id is nullable but has no odoo_connection_id for CompanyScope\n"
            .'to pair it with: '.implode('; ', $missing),
        );
    }

    /**
     * Two accounts of Odoo number their records alike, so a number on its own names nothing.
     *
     * Evidence is therefore a key to the mirrored row, which carries the account it was read from, or one
     * of Odoo's own numbers in a row that has to say whose books it is out of. A record a person typed
     * claims neither, and has no empty column that looks as if it might.
     */
    #[Test]
    public function what_is_drawn_from_the_books_says_which_account_they_are_kept_in(): void
    {
        $numbers = 0;
        $keys = 0;
        $unplaced = [];

        foreach ($this->tablesOfTheCentre() as $table) {
            $foreign = Schema::getForeignKeys($table);

            foreach (Schema::getColumnListing($table) as $column) {
                if (str_ends_with($column, '_odoo_id')) {
                    $numbers++;

                    if (! $this->isRequired($table, 'company_id') && ! $this->isRequired($table, 'odoo_connection_id')
                        && ! $this->isRefusedWithoutThem($table, $column)) {
                        $unplaced[] = $table.'.'.$column.' is one of Odoo\'s numbers in a row that need not say whose books it is out of';
                    }
                }

                if ($column === 'odoo_connection_id' && ! $this->isRequired($table, $column)) {
                    $unplaced[] = $table.' names an account in some rows and leaves it out of others';
                }

                foreach (array_keys($this->mirroredTables()) as $mirror) {
                    if (! str_ends_with('_'.$column, '_'.Str::singular($mirror).'_id')) {
                        continue;
                    }

                    $keys++;
                    // To the mirrored row itself, or with it to a record of the centre held to the same.
                    $itsKeys = array_filter($foreign, static fn (array $key): bool => in_array($column, $key['columns'], true)
                        && ($key['foreign_table'] === $mirror || Schema::hasColumn($key['foreign_table'], $column)));

                    if ($itsKeys === []) {
                        $unplaced[] = $table.'.'.$column.' names a row of '.$mirror.' and is no key to it';
                    }
                }
            }
        }

        $this->assertGreaterThan(1, $numbers, 'no number of Odoo\'s was found, so half of this read nothing');
        $this->assertGreaterThan(50, $keys, 'no key to the mirror was found, so half of this read nothing');
        $this->assertSame([], $unplaced, implode("\n", $unplaced));
    }

    /** Whatever the books say is read where it was mirrored. A copy would be right until the next reading. */
    #[Test]
    public function no_table_of_the_centre_is_a_second_copy_of_a_mirrored_record(): void
    {
        $mirrored = $this->mirroredTables();
        $copies = [];

        foreach ($this->tablesOfTheCentre() as $table) {
            $columns = Schema::getColumnListing($table);

            foreach (array_intersect(self::ONLY_THE_MIRROR_HAS, $columns) as $column) {
                $copies[] = $table.' has '.$column.', which only a mirrored record has';
            }

            foreach ($mirrored as $mirror => $its) {
                if (self::isACopyOf($columns, $its)) {
                    $copies[] = $table.' repeats '.$mirror;
                }
            }
        }

        $this->assertSame([], $copies, implode("\n", $copies));

        // The reading above is worth something only if it would notice one.
        foreach (['invoices', 'products', 'partners', 'accounting_entry_lines'] as $mirror) {
            $this->assertTrue(self::isACopyOf(array_diff($mirrored[$mirror], self::ONLY_THE_MIRROR_HAS), $mirrored[$mirror]), $mirror);
        }
    }

    /**
     * @param  array<int, string>  $columns
     * @param  list<string>  $mirrored
     */
    private static function isACopyOf(array $columns, array $mirrored): bool
    {
        $its = array_diff($mirrored, self::ORDINARY_COLUMNS, self::ONLY_THE_MIRROR_HAS);
        $shared = count(array_intersect($its, $columns));

        return $shared >= 3 && $shared * 2 >= count($its);
    }

    /** @return array<string, list<string>> the columns of each mirrored table */
    private function mirroredTables(): array
    {
        static $found = [];

        if ($found === []) {
            foreach (MapperRegistry::steps() as $step) {
                $table = (new $step['mapper'])->table();
                $found[$table] ??= Schema::getColumnListing($table);
            }
        }

        return $found;
    }

    /** @return list<string> every table first made since the centre was begun, and still there */
    private function tablesOfTheCentre(): array
    {
        $made = [];
        $files = glob(database_path('migrations/*.php')) ?: [];
        sort($files);

        foreach ($files as $file) {
            preg_match_all('/Schema::create\(\s*[\'"](\w+)[\'"]/', (string) file_get_contents($file), $tables);

            foreach ($tables[1] as $table) {
                $made[$table] ??= basename($file);
            }
        }

        $its = array_keys(array_filter($made, static fn (string $file): bool => $file >= self::THE_CENTRE_BEGINS));
        // A table the synchroniser writes is the mirror itself, whenever it was made.
        $there = array_values(array_diff(array_intersect($its, array_column(Schema::getTables(), 'name')), array_keys($this->mirroredTables())));
        $this->assertGreaterThan(150, count($there), 'the tables of the centre were not found, so this is reading nothing');

        return $there;
    }

    private function isRequired(string $table, string $column): bool
    {
        return $this->columnExists($table, $column) && ! $this->columnIsNullable($table, $column);
    }

    /** Whether the database takes the number only in a row that says whose books it is out of. */
    private function isRefusedWithoutThem(string $table, string $column): bool
    {
        return DB::table('pg_constraint')
            ->where('contype', 'c')
            ->whereRaw('conrelid = ?::regclass', [$table])
            ->selectRaw('pg_get_constraintdef(oid) as says')
            ->pluck('says')
            ->contains(static fn (string $says): bool => preg_match(
                '/^CHECK \(\(\('.$column.' IS NULL\) OR \((?:company_id|odoo_connection_id) IS NOT NULL\)\)\)$/', $says,
            ) === 1);
    }

    private function columnExists(string $table, string $column): bool
    {
        return DB::table('information_schema.columns')
            ->where('table_schema', 'public')
            ->where('table_name', $table)
            ->where('column_name', $column)
            ->exists();
    }

    private function columnIsNullable(string $table, string $column): bool
    {
        $row = DB::table('information_schema.columns')
            ->where('table_schema', 'public')
            ->where('table_name', $table)
            ->where('column_name', $column)
            ->first(['is_nullable']);

        return $row !== null && $row->is_nullable === 'YES';
    }
}
