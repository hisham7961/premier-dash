<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

use JsonSerializable;

/**
 * One way of cutting the numbers.
 *
 * A dimension knows, for each fact source that supports it, the SQL that produces the group's
 * key and the SQL that produces its human label, plus any join needed to reach the label. A
 * dimension that a source cannot support is absent from `$expressions`, and the engine refuses
 * the combination rather than returning a column of nulls.
 */
final class DimensionDefinition implements JsonSerializable
{
    /**
     * @param  array<string, array{key: string, label: string, joins?: list<array{alias: string, sql: string, bindings?: list<mixed>}>}>  $expressions
     *                                                                                                                                                  Keyed by fact source id.
     * @param  array{en: string, ar: string}|null  $unavailable
     *                                                           Why this dimension is offered but cannot be used yet, when the mirror lacks the field.
     * @param  array<string, array{en: string, ar: string}>  $valueLabels
     *                                                                     For a dimension whose groups are codes rather than names. Grouping by customer
     *                                                                     produces "Gulf Trading", which needs no translating; grouping by what Odoo
     *                                                                     recorded about a tax produces `zero_or_exempt`, which is not a word in either
     *                                                                     language. The words travel with the answer so that the screen, the phone, an
     *                                                                     export and anything else reading the same envelope all say the same thing,
     *                                                                     and so that the vocabulary stays defined in one place rather than three.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly string $labelAr,
        public readonly string $group,
        public readonly array $expressions,
        public readonly bool $multiSelect = true,
        public readonly ?array $unavailable = null,
        public readonly array $valueLabels = [],
    ) {}

    /**
     * The same division over more sources.
     *
     * @param  array<string, array<string, mixed>>  $more  source => how it is read there
     */
    public function with(array $more): self
    {
        return new self($this->id, $this->label, $this->labelAr, $this->group, $this->expressions + $more, $this->multiSelect, $this->unavailable, $this->valueLabels);
    }

    /** Whether nothing in the books can be divided by it: one the books cannot support yet is none of these. */
    public function isOnlyTold(): bool
    {
        return $this->expressions !== [] && array_all(array_keys($this->expressions), FactSource::isTold(...));
    }

    public function supports(string $source): bool
    {
        return $this->unavailable === null && isset($this->expressions[$source]);
    }

    /** @return array{key: string, label: string, joins?: list<array{alias: string, sql: string, bindings?: list<mixed>}>} */
    public function for(string $source): array
    {
        if (! $this->supports($source)) {
            throw new \InvalidArgumentException("Dimension '{$this->id}' cannot be read from fact source '{$source}'.");
        }

        return $this->expressions[$source];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        $payload = [
            'id' => $this->id,
            'label' => $this->label,
            'label_ar' => $this->labelAr,
            'group' => $this->group,
            'multi_select' => $this->multiSelect,
            'sources' => array_keys($this->expressions),
            'available' => $this->unavailable === null,
        ];

        if ($this->unavailable !== null) {
            $payload['unavailable_reason'] = $this->unavailable['en'];
            $payload['unavailable_reason_ar'] = $this->unavailable['ar'];
        }

        if ($this->valueLabels !== []) {
            $payload['value_labels'] = $this->valueLabels;
        }

        return $payload;
    }
}
