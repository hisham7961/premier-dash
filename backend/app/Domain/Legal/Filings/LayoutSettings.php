<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Support\CharacterSet;
use App\Models\LegalFormLayout;

/**
 * What is true of a whole file and not of one place in it: the namespaces of an XML file, the records
 * of a file of fixed width, how the columns of a sheet are kept apart, and its characters.
 */
final readonly class LayoutSettings
{
    /** Kept as what it is, with a name for its sheet and no characters or line ends to choose. */
    public const WORKBOOK = 'xlsx';

    public const SHEETS = ['csv', self::WORKBOOK];

    /** What ends a line. In some files nothing does: each record begins where the one before it ends. */
    public const LINE_ENDS = ['crlf' => "\r\n", 'lf' => "\n", 'none' => ''];

    /** What stands between two columns of a sheet that is text. */
    public const SEPARATORS = ['comma' => ',', 'semicolon' => ';', 'tab' => "\t", 'bar' => '|'];

    /**
     * @param  list<array{prefix: string, address: string}>  $namespaces
     * @param  list<array{key: string, name: string, type: string, length: ?int, each: list<string>}>  $records  in the order they stand in
     * @param  list<string>  $each  the kinds of field a sheet has a row for each of; without any it has one row
     */
    private function __construct(
        public array $namespaces,
        public array $records,
        public string $characters,
        public string $lineEnd,
        public string $file,
        public string $separator,
        public bool $headings,
        public string $sheet,
        public array $each,
    ) {}

    /** @param  array<string, mixed>  $row */
    public static function read(array $row): self
    {
        $text = static fn (array $of, string $key, string $else = ''): string => is_scalar($of[$key] ?? null) && trim((string) $of[$key]) !== '' ? trim((string) $of[$key]) : $else;
        $rows = static fn (string $key): array => array_values(array_filter((array) ($row[$key] ?? []), is_array(...)));

        return new self(
            namespaces: array_map(static fn (array $one): array => ['prefix' => $text($one, 'prefix'), 'address' => $text($one, 'address')], $rows('namespaces')),
            records: array_map(static fn (array $one): array => [
                'key' => $text($one, 'key'), 'name' => $text($one, 'name'), 'type' => $text($one, 'type'),
                'length' => is_numeric($one['length'] ?? null) ? (int) $one['length'] : null,
                'each' => LayoutPlace::kinds($one['each'] ?? []),
            ], $rows('records')),
            characters: $text($row, 'characters', CharacterSet::UTF_8),
            lineEnd: $text($row, 'line_end', 'crlf'),
            file: $text($row, 'file', self::SHEETS[0]),
            separator: $text($row, 'separator', 'comma'),
            headings: (bool) ($row['headings'] ?? true),
            sheet: $text($row, 'sheet', 'Sheet1'),
            each: LayoutPlace::kinds($row['each'] ?? []),
        );
    }

    /** @return array{key: string, name: string, type: string, length: ?int, each: list<string>}|null */
    public function record(?string $key): ?array
    {
        return array_column($this->records, null, 'key')[$key] ?? null;
    }

    /**
     * As it is kept, and so what is approved: only what a file of this kind has.
     *
     * @return array<string, mixed>
     */
    public function toArray(string $kind): array
    {
        return match ($kind) {
            LegalFormLayout::XML => ['namespaces' => $this->namespaces],
            LegalFormLayout::FIXED => ['records' => $this->records, 'characters' => $this->characters, 'line_end' => $this->lineEnd],
            default => [
                'file' => $this->file, 'headings' => $this->headings, 'each' => $this->each,
                ...($this->file === self::WORKBOOK ? ['sheet' => $this->sheet] : ['separator' => $this->separator, 'characters' => $this->characters, 'line_end' => $this->lineEnd]),
            ],
        };
    }
}
