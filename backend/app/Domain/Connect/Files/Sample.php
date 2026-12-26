<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files;

use App\Domain\Connect\Files\Shapes\Shape;
use App\Domain\Fabric\Datasets\Datasets;
use App\Models\ConnectImport;

/** The first lines of a file as they will be taken in, read anew each time they are shown: nothing of them is kept. */
final readonly class Sample
{
    private const ROWS = 20;

    private const CELL = 80;

    public function __construct(private ForAWhile $files, private Readings $readings) {}

    /**
     * @param  bool  $withDetails  whether whoever looks may read what a bank wrote beside a movement
     * @return array{columns: list<string>, rows: list<array{line: int, values: array<string, string|null>}>}|null null where the file is gone or cannot be read yet
     */
    public function of(ConnectImport $import, bool $withDetails): ?array
    {
        if ($import->dataset === null || (! Format::isAStatement($import->format) && $import->connect_mapping_id === null)) {
            return null;
        }

        return $this->opened($import, function (string $path) use ($import, $withDetails): array {
            $fields = Datasets::get($import->dataset)->fields;
            $rows = [];
            $columns = [];

            foreach ($this->readings->of($import, $import->connectSource, $path, $import->connectMapping === null ? null : Shape::of($import->connectMapping->body))->rows() as $found) {
                if ($found->row === null || $found->dataset !== $import->dataset || $found->row->isGone) {
                    continue;
                }

                $values = [];

                foreach (array_filter($found->row->values, static fn (mixed $one): bool => $one !== null) as $field => $value) {
                    // A person is a digest already, and the words of a bank are for those who may read them.
                    $values[$field] = match (true) {
                        $fields[$field]->isAboutAPerson() || ($fields[$field]->type === 'private' && ! $withDetails) => null,
                        is_bool($value) => $value ? '1' : '0',
                        is_array($value) => mb_substr(implode(', ', $value), 0, self::CELL),
                        default => mb_substr((string) $value, 0, self::CELL),
                    };
                    $columns[$field] = true;
                }

                $rows[] = ['line' => $found->line, 'values' => $values];

                if (count($rows) === self::ROWS) {
                    break;
                }
            }

            return ['columns' => array_values(array_intersect(array_keys($fields), array_keys($columns))), 'rows' => $rows];
        });
    }

    /**
     * The table as it stands there, for whoever brought it and says what its columns mean. A column nothing is ever read
     * from is empty here too.
     *
     * @return array{headings: list<string>, rows: list<list<string>>}|null
     */
    public function raw(ConnectImport $import): ?array
    {
        if (Format::isAStatement($import->format)) {
            return null;
        }

        return $this->opened($import, static function (string $path) use ($import): array {
            $told = ['headings_at' => $import->found['headings_at'] ?? null, 'sheet' => $import->found['sheet'] ?? null];
            $headings = $import->found['headings'] ?? [];
            $never = array_flip($import->found['left_out'] ?? []);
            $rows = [];

            foreach (Format::reader($import->format, $told)->rows($path) as $cells) {
                $rows[] = array_map(static fn (string $heading): string => isset($never[$heading]) ? '' : mb_substr(Unwelcome::without((string) ($cells[$heading] ?? '')), 0, self::CELL), $headings);

                if (count($rows) === 8) {
                    break;
                }
            }

            return ['headings' => $headings, 'rows' => $rows];
        });
    }

    /** @param  callable(string): array<string, mixed>  $work */
    private function opened(ConnectImport $import, callable $work): ?array
    {
        if (! in_array($import->state, [ConnectImport::LOOKED, ConnectImport::STOPPED], true) || $import->file_path === null) {
            return null;
        }

        try {
            return $this->files->open($import, $work(...));
        } catch (FileRefused) {
            return null;
        }
    }
}
