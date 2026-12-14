<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Definition;

use App\Domain\Intelligence\ValueType;
use JsonSerializable;

/**
 * One column of a record report, declared rather than inferred.
 *
 * A record report reads rows out of the mirror — orders, invoices, stock positions — so there
 * is no metric registry to ask what a column means. This is that answer: what it is called in
 * both languages, what kind of value it holds, which currency it is in, and whether a reader
 * needs an extra permission to see it at all.
 *
 * The permission lives on the column, not on the screen, because the same declaration drives
 * the table, the spreadsheet and the PDF. A column the reader may not see is dropped from the
 * header as well as from the rows: left in place and blank it would still disclose that the
 * figure exists.
 */
final class ReportColumn implements JsonSerializable
{
    /**
     * @param  string  $currencyFrom  For a money column: the row key holding that row's currency
     *                                code. A file with two currencies in one column and no way to tell which is which is
     *                                how a total gets added across them.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly string $labelAr,
        public readonly string $type = 'text',
        public readonly ?string $permission = null,
        public readonly ?string $currencyFrom = null,
        public readonly ?string $unit = null,
        public readonly bool $sortable = false,
        public readonly ?string $sortKey = null,
    ) {}

    public static function text(string $id, string $label, string $labelAr, bool $sortable = false, ?string $sortKey = null): self
    {
        return new self($id, $label, $labelAr, 'text', sortable: $sortable, sortKey: $sortKey);
    }

    public static function date(string $id, string $label, string $labelAr, bool $sortable = true, ?string $sortKey = null): self
    {
        return new self($id, $label, $labelAr, 'date', sortable: $sortable, sortKey: $sortKey);
    }

    public static function money(
        string $id,
        string $label,
        string $labelAr,
        string $currencyFrom = 'currency',
        ?string $permission = null,
        bool $sortable = false,
        ?string $sortKey = null,
    ): self {
        return new self($id, $label, $labelAr, ValueType::MONEY, $permission, $currencyFrom, sortable: $sortable, sortKey: $sortKey);
    }

    public static function quantity(string $id, string $label, string $labelAr, ?string $unit = null, bool $sortable = false, ?string $sortKey = null): self
    {
        return new self($id, $label, $labelAr, ValueType::QUANTITY, unit: $unit, sortable: $sortable, sortKey: $sortKey);
    }

    public static function count(string $id, string $label, string $labelAr, bool $sortable = false, ?string $sortKey = null): self
    {
        return new self($id, $label, $labelAr, ValueType::COUNT, sortable: $sortable, sortKey: $sortKey);
    }

    /** The column's sort identifier, which is its own id unless it maps to a different one. */
    public function sortsAs(): ?string
    {
        return $this->sortable ? ($this->sortKey ?? $this->id) : null;
    }

    /** @param  list<string>  $permissions */
    public function visibleTo(array $permissions, bool $isOwner): bool
    {
        return $this->permission === null || $isOwner || in_array($this->permission, $permissions, true);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'label_ar' => $this->labelAr,
            'type' => $this->type,
            'currency_from' => $this->currencyFrom,
            'unit' => $this->unit,
            'sortable' => $this->sortable,
            'sort' => $this->sortsAs(),
        ];
    }
}
