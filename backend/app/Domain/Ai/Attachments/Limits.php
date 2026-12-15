<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments;

/**
 * How big, how many, how much.
 *
 * Every number here is a ceiling with a reason, and all of them are configurable because the
 * right value depends on the machine rather than on the design.
 *
 * The one worth explaining is `modelCharacters`. The stored text is capped generously — the
 * reader may want to see what was in their file. What goes to a model is capped much harder,
 * and when it is cut the answer says so. A 200,000-character spreadsheet quietly truncated to
 * its first page, with an answer drawn confidently from that page, is the sort of thing that
 * reads as a correct answer and is not one.
 */
final class Limits
{
    /** Largest single upload. */
    public static function bytes(): int
    {
        return (int) config('premier.ai.attachments.max_bytes', 10 * 1024 * 1024);
    }

    /** Most files one conversation may hold. */
    public static function perConversation(): int
    {
        return (int) config('premier.ai.attachments.max_per_conversation', 20);
    }

    /** Most files one question may carry. */
    public static function perQuestion(): int
    {
        return (int) config('premier.ai.attachments.max_per_question', 4);
    }

    /** Most extracted characters kept in the database. */
    public static function storedCharacters(): int
    {
        return (int) config('premier.ai.attachments.max_text_characters', 200000);
    }

    /** Most characters of one file handed to a model in one answer. */
    public static function modelCharacters(): int
    {
        return (int) config('premier.ai.attachments.max_model_characters', 12000);
    }

    /** Most rows read out of a workbook or a delimited file. */
    public static function rows(): int
    {
        return (int) config('premier.ai.attachments.max_rows', 5000);
    }

    /** Most columns read from any one row. */
    public static function columns(): int
    {
        return (int) config('premier.ai.attachments.max_columns', 64);
    }

    /** Most pages read out of a PDF. */
    public static function pages(): int
    {
        return (int) config('premier.ai.attachments.max_pages', 200);
    }

    /**
     * Most bytes one compressed stream inside a PDF may inflate to.
     *
     * A PDF stream is zlib data, and zlib compresses a run of identical bytes at better than
     * a thousand to one. A ten-megabyte upload — the largest this accepts — can therefore hold
     * a stream that inflates to ten gigabytes, which does not fail: it takes the worker with
     * it, and with the worker every other job on the queue (DOC-01).
     *
     * Thirty-two megabytes is generous for a page of text, including the operators around it,
     * and ruinous for nothing. A stream that exceeds it is treated the same as a stream in a
     * filter this reader does not understand: the page it belonged to is not read, and the
     * answer says so rather than quoting half of it.
     */
    public static function inflatedStreamBytes(): int
    {
        return (int) config('premier.ai.attachments.max_inflated_stream_bytes', 32 * 1024 * 1024);
    }
}
