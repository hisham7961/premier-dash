<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Files;

use App\Domain\Support\CharacterSet;

/**
 * Exactly what is to stand in a file whose layout somebody else decides, in the order it stands in.
 *
 * An XML tree, lines of text, or the rows of a sheet. Whoever puts it together has already written
 * every value the way it is asked for, and nothing is added to it, rounded or left out from here on.
 */
final readonly class LaidOut
{
    public const TREE = 'tree';

    public const LINES = 'lines';

    public const SHEET = 'sheet';

    public const WORKBOOK = 'workbook';

    /**
     * @param  array{name: string, attributes: array<string, string>, text: string, children: list<array<string, mixed>>}|null  $root
     * @param  array<string, string>  $namespaces  each address, by the prefix it is given
     * @param  list<string>  $lines
     * @param  list<list<string>>  $rows  with the headings first, where the file has any
     */
    private function __construct(
        public string $is,
        public ?array $root = null,
        public array $namespaces = [],
        public array $lines = [],
        public array $rows = [],
        public string $characters = CharacterSet::UTF_8,
        public string $lineEnd = "\n",
        public string $separator = ',',
        public string $sheet = '',
    ) {}

    /**
     * @param  array{name: string, attributes: array<string, string>, text: string, children: list<array<string, mixed>>}  $root
     * @param  array<string, string>  $namespaces
     */
    public static function tree(array $root, array $namespaces): self
    {
        return new self(self::TREE, root: $root, namespaces: $namespaces);
    }

    /** @param  list<string>  $lines */
    public static function lines(array $lines, string $characters, string $lineEnd): self
    {
        return new self(self::LINES, lines: $lines, characters: $characters, lineEnd: $lineEnd);
    }

    /** @param  list<list<string>>  $rows */
    public static function sheet(array $rows, string $separator, string $characters, string $lineEnd): self
    {
        return new self(self::SHEET, rows: $rows, characters: $characters, lineEnd: $lineEnd, separator: $separator);
    }

    /** @param  list<list<string>>  $rows */
    public static function workbook(array $rows, string $sheet): self
    {
        return new self(self::WORKBOOK, rows: $rows, sheet: $sheet);
    }
}
