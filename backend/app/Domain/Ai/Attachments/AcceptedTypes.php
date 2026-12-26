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
 *  - `no_text_recognition` — an image, on a question to the assistant, where no text recognition
 *    is connected. Its content cannot be read at all then, and a file nobody can read answers no
 *    question. Saying that at the door beats storing it and saying it afterwards. A legal
 *    document is the other case: the photograph of a notice is the notice, and it is kept as the
 *    original whether or not anything can read it. See `PICTURES`.
 *  - `picture_kind_not_read` — a kind of photograph text recognition cannot open.
 *  - `law_in_a_picture` — the photograph of a law, which is read as it is written or not at all.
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
     * Pictures of pages, accepted where the original is being kept as a record, and on a question where
     * the words on them can be recognised.
     *
     * On the same list and through the same byte-sniff as everything else, so a second allow list
     * never appears beside this one.
     */
    public const PICTURES = [
        'png' => Kinds::IMAGE,
        'jpg' => Kinds::IMAGE,
        'jpeg' => Kinds::IMAGE,
        'gif' => Kinds::IMAGE,
        'webp' => Kinds::IMAGE,
        'heic' => Kinds::IMAGE,
        'tif' => Kinds::IMAGE,
        'tiff' => Kinds::IMAGE,
        'bmp' => Kinds::IMAGE,
    ];

    /**
     * What a page that takes tables and statements of a bank reads, and nothing else does: it has a reader for each, and
     * what comes out are rows and never a text anybody is shown.
     */
    public const STATEMENTS = [
        'csv' => Kinds::DELIMITED, 'tsv' => Kinds::DELIMITED, 'txt' => Kinds::TEXT, 'xlsx' => Kinds::WORKBOOK, 'json' => Kinds::TEXT, 'jsonl' => Kinds::TEXT, 'ndjson' => Kinds::TEXT,
        'ofx' => Kinds::TEXT, 'qfx' => Kinds::TEXT, 'sta' => Kinds::TEXT, 'mt940' => Kinds::TEXT, '940' => Kinds::TEXT, 'swi' => Kinds::TEXT, 'fin' => Kinds::TEXT, 'xml' => Kinds::TEXT, 'camt' => Kinds::TEXT,
    ];

    /** Among them the kinds text recognition cannot open. */
    private const NOT_RECOGNISED = ['heic'];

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
        // Each by name. `image/` would let an SVG through, which is a document that can carry a
        // script and only looks like a picture.
        Kinds::IMAGE => [
            'image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/heic', 'image/heif',
            'image/tiff', 'image/bmp', 'image/x-ms-bmp',
        ],
    ];

    /**
     * The extensions a reader may pick, for the client's own file dialogue.
     *
     * @param  bool  $picturesAreRead  whether text recognition is connected
     * @return list<string>
     */
    public static function extensions(bool $asRecord = false, bool $picturesAreRead = false): array
    {
        return array_keys([...self::ACCEPTED, ...self::pictures($asRecord, $picturesAreRead)]);
    }

    /** Which reader handles this extension, or null if none does. */
    public static function kindFor(string $extension, bool $asRecord = false, bool $picturesAreRead = false): ?string
    {
        $extension = mb_strtolower($extension);

        return self::ACCEPTED[$extension] ?? self::pictures($asRecord, $picturesAreRead)[$extension] ?? null;
    }

    /** Why this extension is refused, or null if it is not refused by name. */
    public static function refusalFor(string $extension, bool $asRecord = false, bool $picturesAreRead = false): ?string
    {
        return self::refused($asRecord, $picturesAreRead)[mb_strtolower($extension)] ?? null;
    }

    /**
     * Every extension refused by name, with why.
     *
     * @return array<string, string>
     */
    public static function refused(bool $asRecord = false, bool $picturesAreRead = false): array
    {
        $refused = array_diff_key(self::REFUSED, self::pictures($asRecord, $picturesAreRead));

        return $picturesAreRead
            ? [...$refused, ...array_intersect_key(array_fill_keys(self::NOT_RECOGNISED, 'picture_kind_not_read'), $refused)]
            : $refused;
    }

    /** @return array<string, string> the pictures taken, with the kind that reads them */
    private static function pictures(bool $asRecord, bool $picturesAreRead): array
    {
        return match (true) {
            $asRecord => self::PICTURES,
            $picturesAreRead => array_diff_key(self::PICTURES, array_flip(self::NOT_RECOGNISED)),
            default => [],
        };
    }

    /** Whether a file is a table, as separated values or as a workbook, by its name and by its bytes. */
    public static function holdsATable(string $name, ?string $mime): bool
    {
        $kind = self::kindFor(pathinfo($name, PATHINFO_EXTENSION));

        return in_array($kind, [Kinds::DELIMITED, Kinds::WORKBOOK], true) && self::sniffMatches($kind, (string) $mime);
    }

    /**
     * Whether a file is text that can be read line by line into rows, by its name and by its bytes.
     *
     * For a page that takes in one list rather than any document. It asks here and keeps no list of
     * its own.
     */
    public static function holdsRows(string $name, ?string $mime): bool
    {
        $kind = self::kindFor(pathinfo($name, PATHINFO_EXTENSION));

        return in_array($kind, [Kinds::DELIMITED, Kinds::TEXT], true) && self::sniffMatches($kind, (string) $mime);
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
