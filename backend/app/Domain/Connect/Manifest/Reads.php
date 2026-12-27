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
     * @param  array<string, list<mixed>|array{not: list<mixed>}>  $keepIf
     * @param  array<string, array<string, mixed>>  $with  children, each with `rows`, `map` and its own `keep_if`
     * @param  array<string, array{ask: Asked, only_if: ?string, pages: ?array<string, mixed>, size: ?int}>  $then
     * @param  array<string, string>  $gaps
     * @param  array<string, array{ask: Asked, only_if: null, pages: ?array<string, mixed>, size: ?int, on: array<string, string>}>  $beside  what another question tells of the same rows
     * @param  list<self>  $parts  further questions whose rows belong to the same whole list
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
        public bool $keeps,
        public string $zone,
        public array $map,
        public array $keepIf,
        public array $with,
        public array $then,
        public ?Asked $one,
        public ?string $shape,
        public ?string $report,
        public ?Made $made,
        public array $gaps,
        public string $decimal,
        public string $thousands,
        public array $beside,
        public array $parts,
    ) {}

    /** One question for each month of the calendar, for a provider that keeps one file a month. */
    public const A_MONTH = 0;

    /** @param  array<string, mixed>  $told */
    public static function read(string $dataset, array $told, ?string $part = null): self
    {
        $of = $part === null ? $dataset : "{$dataset}.{$part}";
        $ask = (array) ($told['ask'] ?? []);
        $then = [];

        foreach ((array) ($told['then'] ?? []) as $name => $one) {
            $then[$name] = ['ask' => Asked::read("{$dataset}.{$name}", (array) $one, (array) $one + ['rows' => '']), 'only_if' => $one['only_if'] ?? null, 'pages' => isset($one['pages']) ? (array) $one['pages'] : null, 'size' => isset($one['size']) ? (int) $one['size'] : null];
        }

        [$beside, $parts] = [[], []];

        foreach ((array) ($told['beside'] ?? []) as $name => $one) {
            $beside[$name] = ['ask' => Asked::read("{$dataset}.{$name}", (array) $one, (array) $one), 'only_if' => null, 'pages' => isset($one['pages']) ? (array) $one['pages'] : null, 'size' => isset($one['size']) ? (int) $one['size'] : null, 'on' => (array) $one['on']];
        }

        // What a part does not say of itself is as in the first question.
        foreach ((array) ($told['parts'] ?? []) as $name => $one) {
            $parts[] = self::read($dataset, (array) $one + array_diff_key($told, ['parts' => 1, 'keep_if' => 1, 'with' => 1, 'shape' => 1, 'one' => 1, 'then' => 1, 'beside' => 1, 'gaps' => 1]), (string) $name);
        }

        return new self(
            $dataset,
            Asked::read($of, $ask, $told),
            (array) ($told['pages'] ?? ['kind' => 'none']),
            (array) ($told['by'] ?? ['kind' => 'none']),
            (int) ($told['days']['back'] ?? self::HISTORY),
            ($told['days']['at_once'] ?? null) === 'month' ? self::A_MONTH : (isset($told['days']['at_once']) ? (int) $told['days']['at_once'] : (($told['pages']['kind'] ?? null) === 'days' ? 1 : null)),
            (int) ($ask['size'] ?? 100),
            (int) ($told['every_minutes']['least'] ?? 60),
            (int) ($told['every_minutes']['usual'] ?? 1_440),
            (bool) ($told['whole'] ?? false),
            (bool) ($told['keeps'] ?? false),
            (string) ($told['zone'] ?? 'source'),
            (array) ($told['map'] ?? []),
            (array) ($told['keep_if'] ?? []),
            (array) ($told['with'] ?? []),
            $then,
            isset($told['one']) ? Asked::read("{$dataset}.one", (array) $told['one'], (array) $told['one']) : null,
            isset($told['shape']) ? (string) $told['shape'] : null,
            isset($told['report']) ? (string) $told['report']['kind'] : null,
            isset($told['made']) ? Made::read($dataset, (array) $told['made']) : null,
            array_map(strval(...), (array) ($told['gaps'] ?? [])),
            (string) ($ask['table']['decimal'] ?? '.'),
            (string) ($ask['table']['thousands'] ?? ''),
            $beside,
            $parts,
        );
    }

    /** From when on this question is about what is asked for: those of its rows that are older by this field need not be in the answer. Null where it is when something changed. */
    public function askedOn(): ?string
    {
        return isset($this->by['on']) ? (string) $this->by['on'] : null;
    }

    /**
     * What is the same in every row of a list.
     *
     * @param  array<string, mixed>  $map
     * @return array<string, scalar>
     */
    public static function constants(array $map): array
    {
        return array_map(static fn (array $one): mixed => $one['is'], array_filter($map, static fn (mixed $one): bool => is_array($one) && isset($one['is'])));
    }

    public function dataset(): Dataset
    {
        return Datasets::get($this->dataset);
    }

    /** @return list<string> the fields of the dataset this source says nothing of */
    public function untold(): array
    {
        return array_values(array_diff(array_keys($this->dataset()->fields), array_keys($this->map), ...array_map(static fn (self $part): array => array_keys($part->map), $this->parts)));
    }
}
