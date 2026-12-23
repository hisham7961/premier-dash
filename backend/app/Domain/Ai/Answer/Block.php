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

    /** A report the Reports Centre ran, and what the reader may do with it. */
    public const REPORT = 'report';

    /** A file the reader may have made, which nothing has made yet. */
    public const OFFER = 'offer';

    public const TYPES = [self::PARAGRAPH, self::LIST, self::FIGURES, self::TABLE, self::NOTE, self::REPORT, self::OFFER];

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
     * @param  ?string  $title  what the table holds, where one answer draws more than one
     * @return array{type: string, title: ?string, columns: list<array{key: string, label: string, kind: string}>, rows: list<array<string, mixed>>, total_rows: int|null}
     */
    public static function table(array $columns, array $rows, ?int $totalRows = null, ?string $title = null): array
    {
        return [
            'type' => self::TABLE,
            'title' => $title,
            'columns' => array_values($columns),
            'rows' => array_values($rows),
            // How many rows there were, not merely that there were more. A reader deciding
            // on five customers is in a different position depending on whether the sixth
            // exists or the two thousandth does, and "some rows are hidden" does not say
            // which. Null where the count is unknown; never a guess.
            'total_rows' => $totalRows,
        ];
    }

    /**
     * A report that was actually run, with the offers attached to it.
     *
     * Everything here was put in by `ReportTool` from the catalogue's own definition: the key,
     * the label, the application's own route, the formats this reader may ask for, and the
     * parameters the report ran under. The model names a report; it does not compose a link, a
     * format list or a permission, and the clients render this by type rather than by following
     * anything the model wrote.
     *
     * The buttons a client draws from it call the existing export and saved-report endpoints as
     * the reader's own request, so `reports.export`, the throttle and the audit row all still
     * apply. Nothing is produced by showing this block.
     *
     * @param  array<string, mixed>  $report  The `report` key of the tool's payload.
     * @return array<string, mixed>
     */
    public static function report(array $report): array
    {
        $formats = array_values(array_filter(
            (array) ($report['formats'] ?? []),
            static fn (mixed $format): bool => is_string($format),
        ));

        return [
            'type' => self::REPORT,
            'key' => (string) ($report['key'] ?? ''),
            'label' => (string) ($report['label'] ?? ''),
            'label_ar' => (string) ($report['label_ar'] ?? ''),
            'category' => (string) ($report['category'] ?? ''),
            'kind' => (string) ($report['kind'] ?? ''),
            'href' => (string) ($report['href'] ?? ''),
            'formats' => $formats,
            'can_export' => (bool) ($report['can_export'] ?? false) && $formats !== [],
            // The permission a file of it takes and this reader lacks, said where the buttons would be.
            'file_needs' => is_array($report['file_needs'] ?? null) ? $report['file_needs'] : null,
            'can_save' => (bool) ($report['can_save'] ?? false),
            'methodology' => (string) ($report['methodology'] ?? ''),
            'methodology_ar' => (string) ($report['methodology_ar'] ?? ''),
            // What it ran under, so the button opens the same report the answer describes and
            // not the Reports Centre's defaults.
            'parameters' => is_array($report['parameters'] ?? null) ? $report['parameters'] : [],
        ];
    }

    /**
     * A file somebody may ask for, with the one route that makes it.
     *
     * As with a report, every part of it was put in by the tool from the application's own registry.
     * The button calls the route as the reader, who is refused there if they may not have it.
     *
     * @param  array<string, mixed>  $offer
     * @return array<string, mixed>
     */
    public static function offer(array $offer): array
    {
        $both = static fn (mixed $said): ?array => is_array($said) ? ['en' => (string) ($said['en'] ?? ''), 'ar' => (string) ($said['ar'] ?? '')] : null;

        return [
            'type' => self::OFFER,
            'key' => (string) ($offer['key'] ?? ''),
            'label' => $both($offer['label'] ?? null),
            'about' => (string) ($offer['about'] ?? ''),
            'holds' => array_values(array_filter(array_map($both, (array) ($offer['holds'] ?? [])))),
            'path' => (string) ($offer['path'] ?? ''),
            'parameters' => is_array($offer['parameters'] ?? null) ? $offer['parameters'] : [],
            'can_make' => (bool) ($offer['can_make'] ?? false),
            'why_not' => $both($offer['why_not'] ?? null),
        ];
    }

    /** @return array{type: string, tone: string, text: string} */
    public static function note(string $text, string $tone = 'info'): array
    {
        return ['type' => self::NOTE, 'tone' => $tone === 'warning' ? 'warning' : 'info', 'text' => $text];
    }
}
