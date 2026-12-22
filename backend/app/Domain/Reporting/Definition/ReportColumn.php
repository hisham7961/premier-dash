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
     * @param  bool  $localised  The cell is prose this platform wrote, not a value out of the
     *                           mirror, so the row carries `<id>_ar` beside `<id>` and every
     *                           surface picks by the reader's language. A coded value uses
     *                           `status` and a named set instead; this is for sentences.
     * @param  string  $note  A caveat about this figure, stated wherever the column appears and
     *                        nowhere else. It belongs on the column rather than on the report
     *                        because a reader who may not see the column must not be told what
     *                        the column would have said — a note naming a figure discloses that
     *                        the figure exists just as surely as a blank cell under its header.
     * @param  bool  $leads  What a row is called by, where there is room for one value: the
     *                       heading of its card on a phone. Without it the clients choose.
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
        public readonly ?string $note = null,
        public readonly ?string $noteAr = null,
        public readonly ?string $statusSet = null,
        public readonly bool $localised = false,
        public readonly bool $leads = false,
    ) {}

    public static function text(
        string $id,
        string $label,
        string $labelAr,
        bool $sortable = false,
        ?string $sortKey = null,
        bool $localised = false,
        bool $leads = false,
    ): self {
        return new self($id, $label, $labelAr, 'text', sortable: $sortable, sortKey: $sortKey, localised: $localised, leads: $leads);
    }

    /**
     * A cell of prose this platform wrote, in both languages.
     *
     * The row carries `<id>` and `<id>_ar`; the screen and the file each take the one their
     * reader asked for. Sorting is left off by design — ordering rows by a sentence in one
     * language would reorder them in the other.
     */
    public static function localisedText(string $id, string $label, string $labelAr, bool $leads = false): self
    {
        return self::text($id, $label, $labelAr, localised: true, leads: $leads);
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
        ?string $note = null,
        ?string $noteAr = null,
    ): self {
        return new self(
            $id, $label, $labelAr, ValueType::MONEY, $permission, $currencyFrom,
            sortable: $sortable, sortKey: $sortKey, note: $note, noteAr: $noteAr,
        );
    }

    public static function quantity(string $id, string $label, string $labelAr, ?string $unit = null, bool $sortable = false, ?string $sortKey = null): self
    {
        return new self($id, $label, $labelAr, ValueType::QUANTITY, unit: $unit, sortable: $sortable, sortKey: $sortKey);
    }

    /**
     * A coded value — an order state, a payment state, a document type.
     *
     * The cell still carries Odoo's own code, which is what the apps translate and what a
     * filter matches on. The set names the vocabulary so that an export, which has no app to
     * translate it, can write the word instead.
     */
    public static function status(string $id, string $label, string $labelAr, string $set, bool $sortable = false, ?string $sortKey = null): self
    {
        return new self($id, $label, $labelAr, 'status', sortable: $sortable, sortKey: $sortKey, statusSet: $set);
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
            'note' => $this->note,
            'note_ar' => $this->noteAr,
            'status_set' => $this->statusSet,
            'localised' => $this->localised,
            'leads' => $this->leads,
        ];
    }
}
