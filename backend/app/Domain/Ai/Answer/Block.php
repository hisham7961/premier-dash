<?php

declare(strict_types=1);

namespace App\Domain\Ai\Answer;

/**
 * The closed vocabulary an answer is allowed to be made of.
 *
 * A model returns text. It never returns a block. Everything here is assembled by this
 * application: the prose is parsed into paragraphs and lists with every tag stripped, and the
 * figures and tables are built from what the tools themselves measured, never from what the
 * model wrote about them.
 *
 * That split is the point. *"Do not permit arbitrary executable HTML, JavaScript, or untrusted
 * model-generated chart code."* A vocabulary a client renders by `type` cannot carry a script,
 * because there is no block type that holds one.
 */
final class Block
{
    public const PARAGRAPH = 'paragraph';

    public const LIST = 'list';

    /** Figures the application measured, each with its own availability state. */
    public const FIGURES = 'figures';

    /** Rows a tool returned, with the columns the application named. */
    public const TABLE = 'table';

    /** Something the reader must know about the answer itself: staleness, a limit, a doubt. */
    public const NOTE = 'note';

    public const TYPES = [self::PARAGRAPH, self::LIST, self::FIGURES, self::TABLE, self::NOTE];

    /** @return array{type: string, text: string} */
    public static function paragraph(string $text): array
    {
        return ['type' => self::PARAGRAPH, 'text' => $text];
    }

    /**
     * @param  list<string>  $items
     * @return array{type: string, items: list<string>}
     */
    public static function list(array $items): array
    {
        return ['type' => self::LIST, 'items' => array_values($items)];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array{type: string, items: list<array<string, mixed>>}
     */
    public static function figures(array $items): array
    {
        return ['type' => self::FIGURES, 'items' => array_values($items)];
    }

    /**
     * @param  list<array{key: string, label: string, kind: string}>  $columns
     * @param  list<array<string, mixed>>  $rows
     * @return array{type: string, columns: list<array{key: string, label: string, kind: string}>, rows: list<array<string, mixed>>, total_rows: int|null}
     */
    public static function table(array $columns, array $rows, ?int $totalRows = null): array
    {
        return [
            'type' => self::TABLE,
            'columns' => array_values($columns),
            'rows' => array_values($rows),
            // How many rows there were, not merely that there were more. A reader deciding
            // on five customers is in a different position depending on whether the sixth
            // exists or the two thousandth does, and "some rows are hidden" does not say
            // which. Null where the count is unknown; never a guess.
            'total_rows' => $totalRows,
        ];
    }

    /** @return array{type: string, tone: string, text: string} */
    public static function note(string $text, string $tone = 'info'): array
    {
        return ['type' => self::NOTE, 'tone' => $tone === 'warning' ? 'warning' : 'info', 'text' => $text];
    }
}
