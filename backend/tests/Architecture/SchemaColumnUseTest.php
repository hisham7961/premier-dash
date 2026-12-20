<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Odoo\ModelRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Every column in the schema is named somewhere other than the migration that created it.
 *
 * A column nobody reads is not a neutral spare part. It is a sentence in the schema, and the
 * schema is the first thing the next engineer reads: `products.image_checksum` told them that
 * product images are mirrored and verified when no code anywhere fetches, stores or hashes one.
 * Four columns were created by the first migration batch for an image-mirroring feature that was
 * never built and stayed in the tree for a year, all null in every row.
 *
 * So the census is permanent. It reads the migrated schema from the database rather than parsing
 * the migrations — a column added by a later `ALTER` and a column in a `CREATE` are the same
 * column to a reader — and asks whether its name appears anywhere in the application, the
 * clients, the tools or the tests.
 *
 * ## What this can and cannot catch
 *
 * It is a name search, not a reachability proof: a column named once in a comment passes, and a
 * column named in code that nothing calls passes. What it catches is the thing it was written
 * for — a column that no file outside `database/migrations` mentions at all, which is as close
 * to dead as a schema can be read statically. Narrow and cheap, and it holds the line against
 * the next one.
 *
 * The one thing it must not do is satisfy itself: this file is excluded from the search, so a
 * column named in the exclusion lists below is not thereby "used".
 */
final class SchemaColumnUseTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Tables that belong to the framework or to a package, not to this product.
     *
     * Their columns are read by Laravel, Sanctum and the queue, in `vendor/`, which is not part
     * of the search. Listing the tables rather than the columns is deliberate: a new column on
     * one of these is somebody else's decision either way.
     */
    private const FRAMEWORK_TABLES = [
        'migrations',
        'jobs',
        'job_batches',
        'failed_jobs',
        'cache',
        'cache_locks',
        'sessions',
        'password_reset_tokens',
        'personal_access_tokens',
    ];

    /**
     * Columns Eloquent resolves by convention, so no file has to name them.
     *
     * Each is read by framework code from a convention rather than by this codebase from a
     * string: a pivot's foreign keys are inferred from the relationship's class names, and
     * `deleted_at` is `SoftDeletes`' own column. Anything added here needs that kind of reason —
     * "nothing uses it yet" is the finding, not the exemption.
     */
    private const INFERRED_BY_ELOQUENT = [
        // The `ai_attachments` side of the `ai_message_attachments` pivot. `belongsToMany`
        // derives it from the related model's name; the other side, `ai_message_id`, is named
        // in code and is not exempt.
        'ai_message_attachments.ai_attachment_id',
        // `SoftDeletes` on the User model.
        'users.deleted_at',
    ];

    #[Test]
    public function every_column_is_named_outside_the_migrations(): void
    {
        $haystack = self::codeAndTests();

        $unnamed = [];

        foreach (self::columns() as $table => $columns) {
            if (in_array($table, self::FRAMEWORK_TABLES, true)) {
                continue;
            }

            foreach ($columns as $column) {
                if (in_array("{$table}.{$column}", self::INFERRED_BY_ELOQUENT, true)) {
                    continue;
                }

                if (! isset($haystack[$column])) {
                    $unnamed[] = "{$table}.{$column}";
                }
            }
        }

        sort($unnamed);

        self::assertSame(
            [],
            $unnamed,
            "These columns exist in the schema and are named nowhere outside database/migrations.\n"
            ."Either something should read them, or the migration that created them was a promise\n"
            ."that should be withdrawn:\n  ".implode("\n  ", $unnamed),
        );
    }

    #[Test]
    public function the_four_image_columns_are_gone(): void
    {
        /*
         * Named here rather than left to the census above, because the census would pass if
         * somebody re-added one *and* mentioned it in a comment. These four were an
         * image-mirroring feature that was never built; `image_checksum` in particular promised
         * an integrity mechanism that exists nowhere. If V4 mirrors images, the columns come
         * back with a mapper, a disk and a retention story beside them.
         */
        foreach ([
            ['companies', 'logo_path'],
            ['product_brands', 'logo_path'],
            ['products', 'image_path'],
            ['products', 'image_checksum'],
        ] as [$table, $column]) {
            self::assertFalse(
                array_key_exists($column, array_flip(self::columns()[$table] ?? [])),
                "{$table}.{$column} is back; it needs a writer and a reader, not a column.",
            );
        }
    }

    #[Test]
    public function nothing_asks_odoo_for_a_company_logo(): void
    {
        // The other half of the same decision: `res.company`'s optional field list asked for
        // `logo` — a base64 image on every company read — and the mapper discarded it.
        self::assertNotContains(
            'logo',
            ModelRegistry::all()['res.company']['optional'],
            'res.company asks Odoo for an image nothing stores.',
        );
    }

    /**
     * The migrated schema, table → columns.
     *
     * @return array<string, list<string>>
     */
    private static function columns(): array
    {
        $rows = DB::select(
            'select table_name, column_name
             from information_schema.columns
             where table_schema = current_schema()
             order by table_name, ordinal_position'
        );

        $byTable = [];

        foreach ($rows as $row) {
            $byTable[(string) $row->table_name][] = (string) $row->column_name;
        }

        return $byTable;
    }

    /**
     * Every identifier appearing in the application, the clients, the tools and the tests.
     *
     * Returned as a set keyed by identifier so the assertion above is a hash lookup per column
     * rather than a substring scan of the whole tree per column — 1,500 columns against a few
     * megabytes of source is otherwise minutes rather than a second.
     *
     * `docs/` is deliberately NOT searched. A column described in a document and used by nothing
     * is precisely the defect: the schema's promise written down twice.
     *
     * @return array<string, true>
     */
    private static function codeAndTests(): array
    {
        $roots = [
            base_path('app'),
            base_path('routes'),
            base_path('config'),
            base_path('resources'),
            base_path('database/factories'),
            base_path('database/seeders'),
            base_path('tests'),
            base_path('../mobile/lib'),
            base_path('../mobile/test'),
            base_path('../tools'),
        ];

        $identifiers = [];
        // This file names columns in its own exclusion lists; counting them as uses would make
        // the census satisfy itself.
        $itself = realpath(__FILE__);

        foreach ($roots as $root) {
            if (! is_dir($root)) {
                continue;
            }

            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($files as $file) {
                if (! $file->isFile() || realpath($file->getPathname()) === $itself) {
                    continue;
                }

                $contents = @file_get_contents($file->getPathname());

                if ($contents === false) {
                    continue;
                }

                if (preg_match_all('/[A-Za-z_][A-Za-z0-9_]*/', $contents, $words) > 0) {
                    foreach ($words[0] as $word) {
                        $identifiers[$word] = true;
                    }
                }
            }
        }

        return $identifiers;
    }
}
