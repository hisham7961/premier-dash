<?php

declare(strict_types=1);

namespace App\Domain\Connect\Manifest;

use App\Domain\Fabric\Datasets\Dataset;
use App\Domain\Fabric\Datasets\Datasets;

/** How one dataset is read: what is asked, how pages are turned, how far back, and which place goes into which field. */
final readonly class Reads
{
    public const HISTORY = 365;

    /**
     * @param  array<string, mixed>  $pages
     * @param  array<string, mixed>  $by
     * @param  array<string, mixed>  $map
     * @param  array<string, list<mixed>>  $keepIf
     * @param  array<string, array<string, mixed>>  $with  children, each with `rows`, `map` and its own `keep_if`
     * @param  array<string, array{ask: Asked, only_if: ?string, pages: ?array<string, mixed>, size: ?int}>  $then
     * @param  array<string, string>  $gaps
     */
    private function __construct(
        public string $dataset,
        public Asked $ask,
        public array $pages,
        public array $by,
        public int $daysBack,
        public ?int $daysAtOnce,
        public int $size,
        public int $everyLeast,
        public int $everyUsual,
        public bool $isWhole,
        public string $zone,
        public array $map,
        public array $keepIf,
        public array $with,
        public array $then,
        public ?Asked $one,
        public ?string $shape,
        public ?string $report,
        public array $gaps,
        public string $decimal,
        public string $thousands,
    ) {}

    /** @param  array<string, mixed>  $told */
    public static function read(string $dataset, array $told): self
    {
        $ask = (array) ($told['ask'] ?? []);
        $then = [];

        foreach ((array) ($told['then'] ?? []) as $name => $one) {
            $then[$name] = ['ask' => Asked::read("{$dataset}.{$name}", (array) $one, (array) $one + ['rows' => '']), 'only_if' => $one['only_if'] ?? null, 'pages' => isset($one['pages']) ? (array) $one['pages'] : null, 'size' => isset($one['size']) ? (int) $one['size'] : null];
        }

        return new self(
            $dataset,
            Asked::read($dataset, $ask, $told),
            (array) ($told['pages'] ?? ['kind' => 'none']),
            (array) ($told['by'] ?? ['kind' => 'none']),
            (int) ($told['days']['back'] ?? self::HISTORY),
            isset($told['days']['at_once']) ? (int) $told['days']['at_once'] : (($told['pages']['kind'] ?? null) === 'days' ? 1 : null),
            (int) ($ask['size'] ?? 100),
            (int) ($told['every_minutes']['least'] ?? 60),
            (int) ($told['every_minutes']['usual'] ?? 1_440),
            (bool) ($told['whole'] ?? false),
            (string) ($told['zone'] ?? 'source'),
            (array) ($told['map'] ?? []),
            (array) ($told['keep_if'] ?? []),
            (array) ($told['with'] ?? []),
            $then,
            isset($told['one']) ? Asked::read("{$dataset}.one", (array) $told['one'], (array) $told['one']) : null,
            isset($told['shape']) ? (string) $told['shape'] : null,
            isset($told['report']) ? (string) $told['report']['kind'] : null,
            array_map(strval(...), (array) ($told['gaps'] ?? [])),
            (string) ($ask['table']['decimal'] ?? '.'),
            (string) ($ask['table']['thousands'] ?? ''),
        );
    }

    public function dataset(): Dataset
    {
        return Datasets::get($this->dataset);
    }

    /** @return list<string> the fields of the dataset this source says nothing of */
    public function untold(): array
    {
        return array_values(array_diff(array_keys($this->dataset()->fields), array_keys($this->map)));
    }
}
