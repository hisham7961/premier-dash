<?php

declare(strict_types=1);

namespace Tests\Architecture;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use Tests\TestCase;

/**
 * Every column named in a constrained eager load exists on the table it is loaded from.
 *
 * `with('company:id,name,display_name')` is a select list, and Postgres answers an unknown
 * column with an error rather than with a null — so the whole request becomes a 500. There is
 * nothing in the string that a reader, a linter or the type checker can see is wrong, and the
 * column lists are short enough to look obviously right.
 *
 * `DashboardBuilderController` named `companies.display_name` in two eager loads. The real
 * column is `display_name_override`; `display_name` exists on `partners`, which is presumably
 * where it came from. `GET /dashboards` and `GET /dashboards/{id}` both answered 500 for any
 * dashboard whose company the reader held — the ordinary case, the one the builder's own
 * company selector produces — and no test touched it, because every dashboard fixture in the
 * suite left `company_id` null.
 *
 * The scan is deliberately narrow and deliberately honest: it reads the `with()`,
 * `load()` and `loadMissing()` calls under `app/Http`, resolves each relation name against the
 * models that declare it, and checks the columns against that model's table. Where a relation
 * name is declared on several models with different related tables, the name alone does not
 * say which one is meant, so the entry is recorded as unresolved rather than guessed at — and
 * the test asserts the unresolved list is empty too, so a new ambiguous relation is a thing
 * somebody has to look at rather than a silent gap.
 */
final class EagerLoadColumnTest extends TestCase
{
    use RefreshDatabase;

    private const HTTP = __DIR__.'/../../app/Http';

    private const MODELS = __DIR__.'/../../app/Models';

    #[Test]
    public function every_column_named_in_an_eager_load_under_app_http_exists(): void
    {
        $relations = $this->relationTargets();

        $missing = [];
        $unresolved = [];
        $checked = 0;

        foreach ($this->eagerLoads() as [$path, $line, $entry]) {
            [$relation, $columns] = explode(':', $entry, 2);

            // `company.currency:id,code` loads through a chain; the columns belong to the last
            // hop, which is the only one that carries a select list.
            $segments = explode('.', $relation);
            $name = (string) end($segments);

            $tables = $relations[$name] ?? [];

            if (count($tables) !== 1) {
                $unresolved[] = $path.':'.$line.'  '.$entry
                    .'  ('.($tables === [] ? 'no model declares this relation' : 'declared on: '.implode(', ', $tables)).')';

                continue;
            }

            $table = (string) $tables[0];

            foreach (array_filter(array_map('trim', explode(',', $columns))) as $column) {
                $checked++;

                if (! Schema::hasColumn($table, $column)) {
                    $missing[] = $path.':'.$line.'  '.$entry.'  — '.$table.'.'.$column.' does not exist';
                }
            }
        }

        self::assertGreaterThan(20, $checked, 'the scan found almost nothing, so it is not scanning');

        self::assertSame([], $missing, implode("\n", [
            'These eager loads name a column that does not exist on the table they load from.',
            'Postgres answers the select with an error, so the endpoint returns 500:',
            ...$missing,
        ]));

        self::assertSame([], $unresolved, implode("\n", [
            'These eager loads name a relation this test could not resolve to a single table,',
            'so their columns were not checked. Either the relation name is wrong, or it is',
            'declared on more than one model with different related tables — in which case give',
            'this test the help it needs rather than leaving the columns unchecked:',
            ...$unresolved,
        ]));
    }

    /**
     * Relation name → the distinct tables it can resolve to, across every model in app/Models.
     *
     * @return array<string, list<string>>
     */
    private function relationTargets(): array
    {
        $out = [];

        foreach (glob(self::MODELS.'/*.php') ?: [] as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');

            if (! class_exists($class) || ! is_subclass_of($class, Model::class)) {
                continue;
            }

            $reflection = new ReflectionClass($class);

            if ($reflection->isAbstract()) {
                continue;
            }

            /** @var Model $model */
            $model = new $class;

            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->getNumberOfParameters() > 0 || $method->isStatic()) {
                    continue;
                }

                $type = $method->getReturnType();

                if (! $type instanceof ReflectionNamedType
                    || $type->isBuiltin()
                    || ! is_a($type->getName(), Relation::class, true)) {
                    continue;
                }

                $related = $model->{$method->getName()}()->getRelated();

                $out[$method->getName()][] = $related->getTable();
            }
        }

        return array_map(
            static fn (array $tables): array => array_values(array_unique($tables)),
            $out,
        );
    }

    /**
     * Every `relation:col,col` entry inside a with()/load()/loadMissing() call under app/Http.
     *
     * @return list<array{0: string, 1: int, 2: string}>
     */
    private function eagerLoads(): array
    {
        $out = [];

        foreach ($this->sources() as $path => $source) {
            $matches = [];

            preg_match_all(
                '/->(?:with|load|loadMissing)\(\s*(\[.*?\]|\'[^\']*\')/s',
                $source,
                $matches,
                PREG_OFFSET_CAPTURE,
            );

            foreach ($matches[1] as [$body, $offset]) {
                $line = substr_count(substr($source, 0, (int) $offset), "\n") + 1;

                $entries = [];
                preg_match_all('/\'([a-zA-Z_][a-zA-Z_.]*:[a-zA-Z_0-9,\s]+)\'/', (string) $body, $entries);

                foreach ($entries[1] as $entry) {
                    $out[] = [$path, $line, trim((string) $entry)];
                }
            }
        }

        return $out;
    }

    /** @return array<string, string> */
    private function sources(): array
    {
        $out = [];
        $root = (string) realpath(self::HTTP);

        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $out[ltrim(str_replace($root, 'app/Http', (string) $file->getPathname()), '/')]
                    = (string) file_get_contents((string) $file->getPathname());
            }
        }

        ksort($out);

        return $out;
    }
}
