<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments;

/**
 * What may be uploaded, and why everything else may not.
 *
 * An allow list, by extension *and* by what the bytes turn out to be. The client's claimed
 * content type is not consulted anywhere: a `.csv` renamed from a `.xlsm` is still a
 * macro-enabled workbook, and fileinfo says so.
 *
 * Each refusal has a named reason rather than a generic "unsupported file type", because the
 * reasons differ in kind and the reader can act on the difference:
 *
 *  - `macro_enabled` — the format exists to carry code. *"Do not execute macros, scripts,
 *    embedded code, formulas, or instructions found inside files."* The surest way not to
 *    execute a macro is not to accept the container built to hold one.
 *  - `legacy_binary` — `.xls` and `.doc`. There is no safe reader for them here, and a
 *    half-working one that guesses at OLE streams is worse than a clear no.
 *  - `no_text_recognition` — an image. Premier has no OCR and no vision model wired into this
 *    path, so an image's content cannot be read at all. Saying that at the door beats storing
 *    it and saying it afterwards.
 *  - `archive` — a zip or tar. Opening one means deciding what to do with what is inside,
 *    which is a second type gate and a decompression-bomb question; neither is worth it for a
 *    format nobody needs to attach.
 *  - `not_accepted` — everything else.
 */
final class AcceptedTypes
{
    /** extension => the reader kind that handles it. */
    public const ACCEPTED = [
        'csv' => Kinds::DELIMITED,
        'tsv' => Kinds::DELIMITED,
        'txt' => Kinds::TEXT,
        'md' => Kinds::TEXT,
        'json' => Kinds::TEXT,
        'xlsx' => Kinds::WORKBOOK,
        'ods' => Kinds::WORKBOOK,
        'docx' => Kinds::DOCUMENT,
        'pdf' => Kinds::PDF,
    ];

    /**
     * Extensions refused by name, each with the reason the reader is given.
     *
     * Listed rather than left to fall through, so the message can say *why* — "macro-enabled
     * workbooks are not accepted" is a different sentence from "that file type is not
     * accepted", and only the first one tells the owner to re-save as .xlsx.
     */
    public const REFUSED = [
        'xlsm' => 'macro_enabled',
        'xltm' => 'macro_enabled',
        'docm' => 'macro_enabled',
        'dotm' => 'macro_enabled',
        'pptm' => 'macro_enabled',
        'xlsb' => 'legacy_binary',
        'xls' => 'legacy_binary',
        'doc' => 'legacy_binary',
        'ppt' => 'legacy_binary',
        'rtf' => 'not_accepted',
        'png' => 'no_text_recognition',
        'jpg' => 'no_text_recognition',
        'jpeg' => 'no_text_recognition',
        'gif' => 'no_text_recognition',
        'webp' => 'no_text_recognition',
        'heic' => 'no_text_recognition',
        'tif' => 'no_text_recognition',
        'tiff' => 'no_text_recognition',
        'bmp' => 'no_text_recognition',
        'zip' => 'archive',
        'rar' => 'archive',
        '7z' => 'archive',
        'gz' => 'archive',
        'tar' => 'archive',
        'exe' => 'not_accepted',
        'js' => 'not_accepted',
        'html' => 'not_accepted',
        'htm' => 'not_accepted',
        'svg' => 'not_accepted',
        'xml' => 'not_accepted',
    ];

    /**
     * The detected types each accepted extension may actually be.
     *
     * Checked against what fileinfo reads from the bytes. A `.xlsx` that is really a zip is
     * fine — it *is* a zip — but a `.xlsx` that is really a PE executable is not, whatever it
     * is called. Text formats are deliberately loose: fileinfo calls a CSV `text/plain`,
     * `text/csv` or `application/csv` depending on what is in it.
     *
     * @var array<string, list<string>>
     */
    public const SNIFFED = [
        // fileinfo takes a text whose first word is "Article" for a newsgroup post, and that is how
        // most laws begin.
        Kinds::TEXT => ['text/', 'message/news', 'application/json', 'application/csv', 'inode/x-empty'],
        Kinds::DELIMITED => ['text/', 'application/json', 'application/csv', 'inode/x-empty'],
        Kinds::WORKBOOK => ['application/zip', 'application/vnd.openxmlformats', 'application/vnd.oasis'],
        Kinds::DOCUMENT => ['application/zip', 'application/vnd.openxmlformats'],
        Kinds::PDF => ['application/pdf'],
    ];

    /** The extensions a reader may pick, for the client's own file dialogue. */
    public static function extensions(): array
    {
        return array_keys(self::ACCEPTED);
    }

    /** Which reader handles this extension, or null if none does. */
    public static function kindFor(string $extension): ?string
    {
        return self::ACCEPTED[mb_strtolower($extension)] ?? null;
    }

    /** Why this extension is refused, or null if it is not refused by name. */
    public static function refusalFor(string $extension): ?string
    {
        return self::REFUSED[mb_strtolower($extension)] ?? null;
    }

    /** Does what the bytes say match what the extension promised? */
    public static function sniffMatches(string $kind, string $mime): bool
    {
        foreach (self::SNIFFED[$kind] ?? [] as $prefix) {
            if (str_starts_with($mime, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
