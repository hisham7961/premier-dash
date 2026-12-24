<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring;

use App\Domain\Legal\Fetch\FetchOutcome;
use App\Domain\Support\Reading\SourceDigest;
use App\Models\AiAttachment;
use App\Models\LegalSource;
use App\Models\LegalSourceCheck;
use App\Models\LegalSourceText;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The words a source has said, one row for each time they were different.
 *
 * Three ways in and no fourth: read from the authorised address, uploaded as a file, or typed by a
 * person. None of them takes words from a model, and there is no method here that could.
 */
final readonly class SourceTexts
{
    public function __construct(private ReadsSourceText $reader) {}

    /** The words of what came back, before anything is kept. */
    public function readingOf(FetchOutcome $outcome): ?SourceReading
    {
        // The shared reader has read it already, and says by its digest what the words were where it keeps none.
        if ($outcome->pageVersionId !== null) {
            return SourceReading::shown($outcome->body);
        }

        return $outcome->ok && $outcome->body !== null
            ? $this->reader->read($outcome->body, $outcome->contentType)
            : null;
    }

    /**
     * The last copy a new one can be compared with.
     *
     * A typed text is often one article, so a whole document is compared only with another whole one.
     */
    public function lastComparable(LegalSource $source, string $cameFrom): ?LegalSourceText
    {
        return LegalSourceText::query()
            ->where('legal_source_id', $source->id)
            ->whereIn('state', LegalSourceText::COMPARABLE)
            ->when($cameFrom === LegalSourceText::TYPED,
                fn ($q) => $q->where('came_from', LegalSourceText::TYPED),
                fn ($q) => $q->where('came_from', '!=', LegalSourceText::TYPED))
            ->orderByDesc('id')
            ->first();
    }

    public function keepFetched(LegalSource $source, LegalSourceCheck $check, FetchOutcome $outcome, SourceReading $reading): LegalSourceText
    {
        if ($outcome->pageVersionId !== null) {
            // The words stay where they were read, once for the whole platform and for as long as they may be kept.
            return LegalSourceText::query()->create([
                'legal_source_id' => $source->id,
                'came_from' => LegalSourceText::FETCHED,
                'legal_source_check_id' => $check->id,
                'research_page_version_id' => $outcome->pageVersionId,
                'obtained_at' => $check->checked_at,
                'bytes' => $outcome->bytes,
                'state' => LegalSourceText::NOT_KEPT,
                'file_digest' => $outcome->digest,
                'normalised_digest' => $outcome->digest,
            ]);
        }

        return $this->keep($source, $reading, [
            'came_from' => LegalSourceText::FETCHED,
            'legal_source_check_id' => $check->id,
            'obtained_at' => $check->checked_at,
            'content_type' => $outcome->contentType,
            'bytes' => $outcome->bytes,
            'file_digest' => SourceDigest::content((string) $outcome->body),
        ]);
    }

    /**
     * A file that came through the one uploader, already read, screened and checked there.
     *
     * @return array{0: ?LegalSourceText, 1: list<string>}
     */
    public function keepUploaded(LegalSource $source, AiAttachment $file, User $by): array
    {
        if (! $source->text_is_permitted) {
            return [null, ['text_not_permitted_for_this_source']];
        }

        if ((int) $file->legal_source_id !== (int) $source->id) {
            return [null, ['not_this_sources_file']];
        }

        return [$this->keep($source, $this->reader->ofFile($file), [
            'came_from' => LegalSourceText::UPLOADED,
            'ai_attachment_id' => $file->id,
            'obtained_at' => CarbonImmutable::now(),
            'obtained_by' => $by->id,
            'original_name' => $file->original_name,
            'content_type' => $file->mime,
            'bytes' => $file->bytes,
            'file_digest' => $file->sha256,
        ]), []];
    }

    /** @return array{0: ?LegalSourceText, 1: list<string>} */
    public function keepTyped(LegalSource $source, string $words, User $by): array
    {
        if (! $source->text_is_permitted) {
            return [null, ['text_not_permitted_for_this_source']];
        }

        $reading = $this->reader->screen($words);

        if ($reading->words === null) {
            return [null, ['the_text_is_'.$reading->state]];
        }

        return [$this->keep($source, $reading, [
            'came_from' => LegalSourceText::TYPED,
            'obtained_at' => CarbonImmutable::now(),
            'obtained_by' => $by->id,
            'content_type' => 'text/plain',
            'bytes' => strlen($words),
            'file_digest' => SourceDigest::content($words),
        ]), []];
    }

    /** Words made safe, for a text recorded directly on a version. */
    public function screened(string $words): SourceReading
    {
        return $this->reader->screen($words);
    }

    /** @param  array<string, mixed>  $origin */
    private function keep(LegalSource $source, SourceReading $reading, array $origin): LegalSourceText
    {
        $mayKeepWords = (bool) $source->text_is_permitted;
        $wasRead = $reading->state === LegalSourceText::READ;

        return LegalSourceText::query()->create([
            ...$origin,
            'legal_source_id' => $source->id,
            'state' => $wasRead && ! $mayKeepWords ? LegalSourceText::NOT_KEPT : $reading->state,
            'body' => $mayKeepWords ? $reading->words : null,
            'body_digest' => $mayKeepWords && $reading->words !== null ? SourceDigest::content($reading->words) : null,
            'normalised_digest' => $reading->words === null ? null : SourceDigest::normalised($reading->words),
            'flags' => $reading->flags,
            'truncated' => $reading->truncated,
            'pages' => $reading->pages,
            'picture_pages' => $reading->pictures === [] ? null : $reading->pictures,
        ]);
    }
}
