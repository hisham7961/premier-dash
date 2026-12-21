<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
