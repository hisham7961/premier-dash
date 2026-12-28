<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Lineage;

use App\Domain\Analytics\Support\Metric;
use Closure;

/** A figure as whoever works it out knows it: its rule and version, what it came to, whom it asked and which facts it counts. */
final readonly class FigureTold
{
    /**
     * @param  array{en: string, ar: string}  $name
     * @param  array{en: string, ar: string}  $formula
     * @param  list<array{id: string, name: array{en: string, ar: string}, version: string, result: Metric}>  $parts  the figures it is worked out of
     * @param  list<array{dataset: string, fact: string, voices: list<array{company: int, source: int, from: ?string, to: ?string, version: ?int}>, beside: list<int>}>  $rests  what was read, who spoke and who was left out
     * @param  Closure(int $source, ?string $from, ?string $to): int  $counted  how many facts of a source are in it, of the days it is believed for
     * @param  Closure(int $page, int $size): array{rows: list<array{dataset: string, source: int, key: string, day: ?string, counts: string, currency: ?string}>, page: int, pages: int, all: int}  $facts
     */
    public function __construct(public string $id, public array $name, public array $formula, public string $version, public Metric $result, public array $parts, public array $rests, public Closure $counted, public Closure $facts) {}
}
