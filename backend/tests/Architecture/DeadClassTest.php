<?php

declare(strict_types=1);

namespace Tests\Architecture;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Every model is named by something other than itself.
 *
 * `App\Models\SavedFilter` sat in the tree for a year with a docblock promising "a named filter
 * set the user can recall from the web tables" and no controller, route, resource, screen or
 * factory behind it; `saved_analyses` had replaced the idea before anything was built on it. The
 * cost is paid by whoever reads `app/Models` next and has to work out which of two saved-view
 * tables is the live one.
 *
 * Nothing scanned for this, so this does. A model whose short name appears in no file but its own
 * is reported, and the allow-list below takes a reason rather than a name.
 *
 * ## What this is not
 *
 * It is not a reachability proof. A model named once in a comment passes, and a model used only
 * by code nothing calls passes. What it catches is the thing it was written for — a class no
 * other file in the repository mentions at all.
 */
final class DeadClassTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Models that are deliberately named nowhere else, each with the reason.
     *
     * "Nothing uses it yet" is the finding, not the exemption: a model written ahead of the
     * feature that will use it belongs on the branch with that feature.
     *
     * @var array<string, string>
     */
    private const EXPECTED_UNREFERENCED = [
        // None at present. The entry that was here, SavedFilter, was deleted with its table.
    ];

    #[Test]
    public function no_model_is_unreferenced(): void
    {
        $models = self::modelFiles();

        self::assertNotEmpty($models, 'app/Models is empty, so this test asserts nothing');

        $unreferenced = [];

        foreach ($models as $shortName => $path) {
            if (array_key_exists($shortName, self::EXPECTED_UNREFERENCED)) {
                continue;
            }

            if (! self::isNamedOutside($shortName, $path)) {
                $unreferenced[] = $shortName;
            }
        }

        sort($unreferenced);

        self::assertSame(
            [],
            $unreferenced,
            "These models are named in no file but their own:\n  ".implode("\n  ", $unreferenced)
            ."\nEither something should use one, or it and its table belong in a migration that"
            ."\nwithdraws them. A model nobody calls is a promise the schema cannot keep.",
        );
    }

    #[Test]
    public function the_superseded_saved_views_table_is_gone(): void
    {
        /*
         * Named rather than left to the census: the census passes the moment anything mentions
         * `SavedFilter`, including a test like this one, and what actually matters is that the
         * table it described is not in the schema beside `saved_analyses`.
         */
        self::assertFalse(
            self::tableExists('saved_filters'),
            'saved_filters is back; saved_analyses is the live saved-view feature.',
        );

        self::assertTrue(
            self::tableExists('saved_analyses'),
            'saved_analyses has gone, which would make the assertion above meaningless.',
        );
    }

    /**
     * Every model class in `app/Models`, short name → absolute path.
     *
     * Concerns and scopes are excluded: a trait is not a model, and `app/Models/Scopes` is
     * covered by the architecture tests about scoping.
     *
     * @return array<string, string>
     */
    private static function modelFiles(): array
    {
        $found = [];

        foreach (glob(base_path('app/Models/*.php')) ?: [] as $path) {
            $found[basename($path, '.php')] = $path;
        }

        return $found;
    }

    /** Does any file outside this model's own name it? */
    private static function isNamedOutside(string $shortName, string $ownPath): bool
    {
        $own = realpath($ownPath);
        /*
         * And not this file. It names `SavedFilter` in the case below and in its own prose, and
         * counting that as a reference would make the census satisfy itself: a model deleted for
         * being unreferenced would be "referenced" by the test that found it.
         */
        $itself = realpath(__FILE__);

        $roots = [
            base_path('app'),
            base_path('routes'),
            base_path('config'),
            base_path('resources'),
            base_path('database'),
            base_path('tests'),
            base_path('../tools'),
        ];

        foreach ($roots as $root) {
            if (! is_dir($root)) {
                continue;
            }

            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($files as $file) {
                $real = realpath($file->getPathname());

                if (! $file->isFile() || $real === $own || $real === $itself) {
                    continue;
                }

                if (! in_array($file->getExtension(), ['php', 'js', 'vue', 'mjs'], true)) {
                    continue;
                }

                $contents = @file_get_contents($file->getPathname());

                if ($contents !== false && preg_match('/\b'.preg_quote($shortName, '/').'\b/', $contents) === 1) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function tableExists(string $table): bool
    {
        return DB::selectOne(
            'select 1 as present from information_schema.tables
             where table_schema = current_schema() and table_name = ?',
            [$table]
        ) !== null;
    }
}
