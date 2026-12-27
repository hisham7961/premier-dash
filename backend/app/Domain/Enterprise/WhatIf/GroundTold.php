<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\WhatIf\Models\Supposed;
use App\Domain\Strategy\Said;

/** What the facts tell for a model: a value for each lever they know, the parts there are, and what to know of it. */
final readonly class GroundTold
{
    /**
     * @param  array<string, Present>  $whole
     * @param  array<string, array{name: string, values: array<string, Present>, is_learned?: bool}>  $parts
     * @param  list<Said>  $notes
     * @param  list<array{key: string, options: list<array{value: string, title: Said|string}>, value: ?string}>  $choices
     * @param  list<array<string, mixed>>  $twice  amounts two areas told of, of `FromAreas`
     * @param  ?DateRange  $days  the days its figures are of, where they are not those that were asked for
     */
    public function __construct(public array $whole, public array $parts = [], public array $notes = [], public array $choices = [], public array $twice = [], public ?DateRange $days = null) {}

    public function supposed(): Supposed
    {
        $as = static fn (array $of): array => array_map(static fn (Present $one): array => Supposed::value($one->value, Supposed::READ, $one->value), array_filter($of, static fn (Present $one): bool => $one->value !== null));

        return new Supposed($as($this->whole), array_map(static fn (array $part): array => ['name' => $part['name'], 'values' => $as($part['values']), ...(($part['is_learned'] ?? false) ? ['is_learned' => true] : [])], $this->parts));
    }

    /** @return list<string> every right that something in it rests on, for whoever reads it later */
    public function needs(): array
    {
        $needs = [];

        foreach ([$this->whole, ...array_column($this->parts, 'values')] as $of) {
            foreach ($of as $one) {
                $needs = $one->value === null ? $needs : [...$needs, ...$one->needs];
            }
        }

        sort($needs);

        return array_values(array_unique($needs));
    }

    /** @return array<string, mixed> */
    public function toKept(): array
    {
        $as = static fn (array $of): array => array_map(static fn (Present $one): array => $one->toKept(), $of);

        return ['whole' => $as($this->whole), 'parts' => array_map(static fn (array $part): array => ['name' => $part['name'], 'values' => $as($part['values'])] + (($part['is_learned'] ?? false) ? ['is_learned' => true] : []), $this->parts), 'notes' => Said::allToKept($this->notes), 'twice' => $this->twice];
    }

    /** One word for all of it: another figure anywhere is another ground. */
    public function digest(): string
    {
        return hash('sha256', (string) json_encode($this->supposed()->toKept(), JSON_THROW_ON_ERROR));
    }
}
