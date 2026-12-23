<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments;

use App\Models\AiAttachment;

/**
 * What a reader got out of one file.
 *
 * Always a state, sometimes text. The two named constructors say which: `read()` carries text
 * and counts, `unread()` carries a reason and nothing else. There is no way to build one that
 * claims success with no content, which is the mistake the brief warns about.
 */
final class Extraction
{
    /**
     * @param  array<string, mixed>  $summary  what the application itself described
     */
    private function __construct(
        public readonly string $state,
        public readonly ?string $text = null,
        public readonly ?string $failure = null,
        public readonly ?int $pages = null,
        public readonly ?int $rows = null,
        public readonly ?int $columns = null,
        public readonly ?int $sheets = null,
        public readonly array $summary = [],
        public readonly bool $truncated = false,
    ) {}

    /**
     * @param  array<string, mixed>  $summary
     */
    public static function read(
        string $text,
        array $summary = [],
        ?int $pages = null,
        ?int $rows = null,
        ?int $columns = null,
        ?int $sheets = null,
        bool $truncated = false,
    ): self {
        $trimmed = trim($text);

        if ($trimmed === '') {
            // A file that parsed and held nothing is not a file that was read. An empty
            // workbook would otherwise arrive at the model as an attachment with content.
            return self::unread(AiAttachment::EMPTY, 'no_content', $summary, $pages, $rows, $columns, $sheets);
        }

        return new self(
            state: AiAttachment::EXTRACTED,
            text: $trimmed,
            pages: $pages,
            rows: $rows,
            columns: $columns,
            sheets: $sheets,
            summary: $summary,
            truncated: $truncated,
        );
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    public static function unread(
        string $state,
        string $failure,
        array $summary = [],
        ?int $pages = null,
        ?int $rows = null,
        ?int $columns = null,
        ?int $sheets = null,
    ): self {
        return new self(
            state: $state,
            failure: $failure,
            pages: $pages,
            rows: $rows,
            columns: $columns,
            sheets: $sheets,
            summary: $summary,
        );
    }

    /**
     * The same extraction, naming the reader that produced it.
     *
     * In the summary rather than in a column of its own, because it is a statement about how the
     * file was read, and the summary is where those are kept.
     */
    public function readBy(string $reader, string $version): self
    {
        return new self(
            state: $this->state,
            text: $this->text,
            failure: $this->failure,
            pages: $this->pages,
            rows: $this->rows,
            columns: $this->columns,
            sheets: $this->sheets,
            summary: [...$this->summary, 'reader' => ['name' => $reader, 'version' => $version]],
            truncated: $this->truncated,
        );
    }

    /**
     * How reading it ended, as a stored file keeps it on its own row. The words go beside it.
     *
     * @param  list<string>  $flags  what the scan of the words found
     * @return array<string, mixed>
     */
    public function columns(array $flags): array
    {
        return [
            'state' => $this->state,
            'failure' => $this->failure,
            'pages' => $this->pages,
            'rows' => $this->rows,
            'columns' => $this->columns,
            'sheets' => $this->sheets,
            'truncated' => $this->truncated,
            'summary' => $this->summary === [] ? null : $this->summary,
            'flags' => $flags === [] ? null : $flags,
        ];
    }

    public function usable(): bool
    {
        return $this->state === AiAttachment::EXTRACTED;
    }
}
