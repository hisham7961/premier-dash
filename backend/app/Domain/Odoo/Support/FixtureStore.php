<?php

declare(strict_types=1);

namespace App\Domain\Odoo\Support;

use App\Domain\Odoo\ModelRegistry;
use Illuminate\Support\Facades\File;

/**
 * Where the demo dataset lives.
 *
 * One JSON file per Odoo model, each holding records in Odoo's own wire shape (many2one as
 * [id, label], unset values as false). Written once by `premier:generate-demo` and read by
 * MockOdooProvider.
 *
 * Demo records live entirely in these files and in the local mirror produced by syncing
 * them — they are never written to any Odoo server, and real and demo data never share a
 * connection: demo data only ever arrives through a connection whose provider is 'mock'.
 */
final class FixtureStore
{
    /** @var array<string, list<array<string, mixed>>> */
    private array $memo = [];

    /** @var array<string, array<string, array<string,mixed>>>|null */
    private ?array $fieldCache = null;

    public function __construct(
        private readonly string $path,
    ) {}

    public static function default(): self
    {
        return new self(storage_path('app/demo'));
    }

    public function path(): string
    {
        return $this->path;
    }

    public function has(string $model): bool
    {
        return isset($this->memo[$model]) || File::exists($this->file($model));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function records(string $model): array
    {
        if (isset($this->memo[$model])) {
            return $this->memo[$model];
        }

        $file = $this->file($model);

        if (! File::exists($file)) {
            return $this->memo[$model] = [];
        }

        $decoded = json_decode(File::get($file), true);

        return $this->memo[$model] = is_array($decoded) ? array_values($decoded) : [];
    }

    /**
     * @param  list<array<string, mixed>>  $records
     */
    public function put(string $model, array $records): void
    {
        File::ensureDirectoryExists($this->path);
        File::put(
            $this->file($model),
            json_encode(array_values($records), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );

        $this->memo[$model] = array_values($records);
    }

    /**
     * Field metadata, in the shape fields_get returns. Derived from the fixture records
     * themselves plus the registry, so the mock's capability probe behaves like a real one.
     *
     * @return array<string, array<string, mixed>>
     */
    public function fields(string $model): array
    {
        $this->fieldCache ??= [];

        if (isset($this->fieldCache[$model])) {
            return $this->fieldCache[$model];
        }

        $records = $this->records($model);
        $sample = $records[0] ?? [];
        $fields = [];

        if ($sample === []) {
            // An installed model with no rows yet still has its fields. Describe the
            // registry's required ones so discovery does not mistake "empty" for "broken".
            foreach (ModelRegistry::get($model)['required'] ?? ['id'] as $name) {
                $fields[$name] = ['string' => $name, 'type' => 'char', 'required' => false, 'store' => true];
            }

            return $this->fieldCache[$model] = $fields;
        }

        foreach (ModelRegistry::allFields($model) as $name) {
            if (! array_key_exists($name, $sample)) {
                // Deliberately absent: lets demo mode exercise the "field not available"
                // path that a real deployment missing a module would take.
                continue;
            }

            $value = $sample[$name];

            $fields[$name] = [
                'string' => ucfirst(str_replace('_', ' ', $name)),
                'type' => match (true) {
                    is_array($value) && count($value) === 2 && is_int($value[0] ?? null) => 'many2one',
                    is_array($value) => 'one2many',
                    is_bool($value) => 'boolean',
                    is_int($value) => 'integer',
                    is_float($value) || (is_string($value) && is_numeric($value)) => 'float',
                    is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}( |$)/', $value) === 1 => 'datetime',
                    default => 'char',
                },
                'required' => $name === 'id',
                'store' => true,
            ];
        }

        return $this->fieldCache[$model] = $fields;
    }

    public function clear(): void
    {
        if (File::isDirectory($this->path)) {
            File::deleteDirectory($this->path);
        }

        $this->memo = [];
        $this->fieldCache = null;
    }

    /**
     * @return list<string>
     */
    public function models(): array
    {
        if (! File::isDirectory($this->path)) {
            return [];
        }

        return array_values(array_map(
            fn (string $f) => str_replace('__', '.', pathinfo($f, PATHINFO_FILENAME)),
            array_map(fn ($f) => basename($f), File::files($this->path)),
        ));
    }

    private function file(string $model): string
    {
        return $this->path.'/'.str_replace('.', '__', $model).'.json';
    }
}
