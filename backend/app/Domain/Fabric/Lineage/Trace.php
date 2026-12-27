<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Lineage;

use Carbon\CarbonImmutable;

/** From a figure to what a source said: its rule, the sources it asked, and the very records behind it. */
final readonly class Trace
{
    /**
     * @param  list<array{company: int, source: int, name: string, provider_kind: string, dataset: string, fact: string, from: ?string, to: ?string, version: ?int, counts: bool, facts: int, state: string, read_from: ?CarbonImmutable, read_to: ?CarbonImmutable, holes: list<array{from: CarbonImmutable, to: CarbonImmutable}>, kept_aside: int}>  $sources
     * @param  list<array{dataset: string, source: int, key: string, day: ?string, counts: string, currency: ?string, revision: ?int, states: int, seen_at: ?CarbonImmutable, taken_at: ?CarbonImmutable, read_by: ?string, mapping: ?int, mode: ?string, run: ?int}>  $records
     */
    public function __construct(public FigureReference $of, public FigureTold $figure, public array $sources, public array $records, public int $page, public int $pages, public int $all) {}
}
