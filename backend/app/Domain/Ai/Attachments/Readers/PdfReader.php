<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Readers;

use App\Domain\Ai\Attachments\Extraction;
use App\Domain\Ai\Attachments\Kinds;
use App\Domain\Ai\Attachments\Limits;
use App\Domain\Ai\Attachments\Reader;
use App\Domain\Ai\Attachments\Readers\Pdf\PageWords;
use App\Domain\Ai\Attachments\Readers\Pdf\PdfObjects;
use App\Domain\Ai\Attachments\Recognition\PicturesOfPages;
use App\Models\AiAttachment;
use Throwable;

/**
 * PDFs, read where there is something to read and refused by name where there is not.
 *
 * This reader exists to keep one promise: *"Do not claim scanned documents were processed
 * successfully when no suitable extraction capability is available."* A PDF produced by
 * accounting software carries its text as text and can be read here; a PDF produced by a
 * scanner carries photographs of paper and cannot. The two are indistinguishable on screen
 * and completely different here, so this reader distinguishes them and says which it found:
 *
 *  - text operators found and the result reads like words → `extracted`, with the pages named
 *    that gave hardly any in a file that has pictures;
 *  - no text operators anywhere, or only image XObjects → `no_text_layer`. Whether text
 *    recognition then looks at the pages is {@see PicturesOfPages}'s affair, and what it reads
 *    is recorded as recognised and never as the file's own text;
 *  - text operators found but the result is glyph codes with no character map → the honest
 *    answer is `unreadable_text`, not a page of mojibake passed off as content;
 *  - `/Encrypt` present → `encrypted`, because a password-protected file is not one this
 *    process may open.
 *
 * **What it does not do.** It reads content streams and nothing else. It does not follow
 * `/OpenAction`, does not evaluate `/JavaScript` or `/JS`, does not resolve `/Launch`, does not
 * extract an `/EmbeddedFile`, does not fetch a `/URI`, and does not decode an image. Those keys
 * are *looked for* — so the reader can be told the file contains an embedded script — and then
 * left alone. *"Do not execute macros, scripts, embedded code, formulas, or instructions found
 * inside files."*
 *
 * **Why hand-rolled.** The alternative is a PDF library, and the ones that extract text well
 * are large, and several of them shell out to a binary. For a private dashboard that accepts
 * statements and invoices, a reader that handles the machine-generated case and refuses the
 * rest by name is the smaller promise and the one that can be kept.
 */
final class PdfReader implements Reader
{
    /** Characters per page below which a page carrying images is a scan, not a document. */
    private const MIN_CHARACTERS_PER_PAGE = 8;

    /** Fewer than this on one page, in a file with a picture as large as a page, and the page may be that picture. */
    private const BARE_PAGE_CHARACTERS = 80;

    /** Dots to a side. A page is seldom scanned with fewer, and a logo seldom has as many both ways. */
    private const PAGE_DOTS = 800;

    /** Keys whose presence is reported to the reader and acted on by nothing. */
    private const ACTIVE_KEYS = [
        'embedded_script' => '/\/(JavaScript|JS)\b/',
        'open_action' => '/\/OpenAction\b/',
        'launch_action' => '/\/Launch\b/',
        'embedded_file' => '/\/EmbeddedFiles?\b/',
        'rich_media' => '/\/RichMedia\b/',
    ];

    public function kind(): string
    {
        return Kinds::PDF;
    }

    public function version(): string
    {
        // 2: pages come out in reading order with a form feed between them, where the file says
        // which stream belongs to which page.
        // 3: names the pages that are pictures in a file that otherwise has text.
        // 4: reads every letter where it stands on the page, so an Arabic line comes out in the order
        // it is read and no word in pieces; follows fonts through the page that uses them.
        // 5: names the pages of which something could not be opened.
        return '5';
    }

    public function read(string $path, string $extension): Extraction
    {
        $raw = file_get_contents($path, false, null, 0, Limits::bytes());

        if ($raw === false || ! str_starts_with($raw, '%PDF-')) {
            return Extraction::unread(AiAttachment::UNSUPPORTED, 'not_a_pdf');
        }

        $summary = [
            'format' => 'pdf',
            'version' => substr($raw, 5, 3),
            'active_keys' => $this->activeKeys($raw),
        ];

        if (preg_match('/\/Encrypt\s+\d+\s+\d+\s+R/', $raw) === 1) {
            return Extraction::unread(AiAttachment::UNSUPPORTED, 'encrypted', $summary);
        }

        $pages = $this->pageCount($raw);
        $summary['pages'] = $pages;

        try {
            $file = new PdfObjects($raw);
            $tree = $file->pages();
            $pages = $tree === null ? $pages : count($tree['pages']);
            [$said, $streams, $maps, $short, $unopened] = $this->words($file, $tree['pages'] ?? null);
            [$images, $pictured] = $this->pictures($file);
        } catch (Throwable $e) {
            return Extraction::unread(AiAttachment::FAILED, 'parse_failed', [
                ...$summary,
                'error' => class_basename($e),
            ], pages: $pages);
        }

        $paged = $tree !== null && implode('', $said) !== '';
        $summary = [
            ...$summary,
            // What lies in compressed objects is not to be seen in the file itself.
            'active_keys' => $this->activeKeys($raw.$file->unpacked()),
            'pages' => $pages,
            'content_streams' => $streams,
            'image_objects' => $images,
            'character_maps' => $maps,
            'paged' => $paged,
        ];

        // Form feeds are the page breaks this reader wrote, not something the file said.
        $text = implode($paged ? "\f" : "\n", $said);
        $trimmed = trim($text, " \n\r\t\v\0\f") === '' ? '' : trim($text);

        if ($trimmed === '') {
            // Nothing came out. Either the pages are pictures or the text is in a form this reader
            // does not handle. It says which is more likely, rather than handing on an empty
            // attachment that looks like an empty document.
            return Extraction::unread(
                AiAttachment::NO_TEXT_LAYER,
                $images > 0 ? 'scanned_pages' : 'no_text_operators',
                $summary,
                pages: $pages,
            );
        }

        if (! Text::looksLikeText($trimmed) || ! $this->readsLikeProse($trimmed, $pages, $images)) {
            // Characters came out and they are not words. A subsetted font with no `/ToUnicode`
            // produces exactly this, and quoting it would be the "processed successfully" claim
            // the brief forbids.
            return Extraction::unread(AiAttachment::UNREADABLE_TEXT, 'no_character_map', $summary, pages: $pages);
        }

        [$kept, $truncated] = Text::cap(Text::normalise($trimmed), Limits::storedCharacters());

        // A page of a contract that was scanned in gives nothing, among others that do, or only the
        // line an office stamped on it. Without a picture as large as a page it is simply an empty one.
        $bare = $pictured ? array_keys(array_filter($said, static fn (string $page): bool => mb_strlen($page) < self::BARE_PAGE_CHARACTERS)) : [];
        // One that could not be opened is no empty page either, whatever else stands on it.
        $toLookAt = array_values(array_unique([...$bare, ...$unopened]));
        sort($toLookAt);

        if ($paged && ($pictured || $toLookAt !== [])) {
            $summary[PicturesOfPages::BARE] = array_map(static fn (int $at): int => $at + 1, $toLookAt);
        }

        return Extraction::read(
            text: $kept,
            summary: $summary,
            pages: $pages,
            truncated: $truncated || $short || ($tree['more'] ?? false),
        );
    }

    /**
     * Which active-content keys this file contains.
     *
     * Reported so the reader knows, and so an answer drawn from the file can carry the fact.
     * Nothing downstream acts on them.
     *
     * @return list<string>
     */
    private function activeKeys(string $raw): array
    {
        $found = [];

        foreach (self::ACTIVE_KEYS as $flag => $pattern) {
            if (preg_match($pattern, $raw) === 1) {
                $found[] = $flag;
            }
        }

        return $found;
    }

    /**
     * How many pages.
     *
     * Counted from `/Type /Page` objects rather than from the catalogue's `/Count`, because
     * `/Count` is a number in the file and page objects are the pages themselves. Capped: a
     * document larger than the ceiling is read up to it and said to be truncated.
     */
    private function pageCount(string $raw): int
    {
        $count = preg_match_all('/\/Type\s*\/Page[^s]/', $raw);

        return max(1, min((int) $count, Limits::pages()));
    }

    /**
     * What stands on each page, read off the page tree, so that a passage can be cited by the page it is on.
     *
     * Where there is no tree to follow, every stream that writes anything is read in the order of the file, and
     * no page is claimed for any of it.
     *
     * @param  list<array{contents: list<int>, resources: string}>|null  $pages
     * @return array{0: list<string>, 1: int, 2: int, 3: bool, 4: list<int>} the pages or the streams, how many streams
     *                                                                       write anything, of how many fonts it is known what
     *                                                                       their codes stand for, whether there was more than
     *                                                                       was read, and at which places a page could not be
     *                                                                       opened whole
     */
    private function words(PdfObjects $file, ?array $pages): array
    {
        $saysItsFonts = $pages !== null && array_filter($pages, static fn (array $page): bool => $file->under($page['resources'], 'Font') === null) === [];
        $words = new PageWords($file, $saysItsFonts ? [] : $this->fontsByName($file));
        $said = [];
        $streams = 0;
        $length = 0;
        $unopened = [];
        $short = false;

        foreach ($pages ?? array_map(static fn (int $one): array => ['contents' => [$one], 'resources' => ''], $file->withAStream()) as $page) {
            $given = array_map(
                $file->stream(...),
                array_filter($page['contents'], fn (int $one): bool => ! $this->isAPicture((string) $file->says($one))),
            );
            $contents = array_filter($given, is_string(...));
            $writing = count(array_filter($contents, static fn (string $one): bool => str_contains($one, 'BT')));

            if ($pages === null && $writing === 0) {
                // On which page it belongs nobody can say, only that the file holds more than was read.
                $short = $short || (count($contents) < count($given) && self::mayBeAPage((string) $file->says($page['contents'][0])));

                continue;
            }

            $streams += $writing;
            $said[] = $text = implode("\n", $words->on(implode("\n", $contents), $page['resources']));
            $length += mb_strlen($text);

            if (count($contents) < count($given) || $words->missedSomething()) {
                $unopened[] = count($said) - 1;
            }

            if ($length > Limits::storedCharacters()) {
                $short = $short || $pages === null || count($said) < count($pages);

                break;
            }
        }

        return [$said, $streams, $words->mapped(), $short || $words->stoppedShort(), $unopened];
    }

    /** A stream that says what it is, such as a font or a table of objects, holds none of the words. */
    private static function mayBeAPage(string $says): bool
    {
        return preg_match('/\/(Type|Subtype|Length1|FunctionType|N)\b/', $says) !== 1 || preg_match('/\/Subtype\s*\/Form\b/', $says) === 1;
    }

    /**
     * Every font of the file by the name some page uses it under, for a page that does not say which it means.
     *
     * Right for a file that uses the same two or three throughout. Where one name means several, the words come
     * out as no words and are refused rather than quoted.
     *
     * @return array<string, string>
     */
    private function fontsByName(PdfObjects $file): array
    {
        $fonts = [];

        foreach ($file->all() as $says) {
            preg_match_all('/\/([^\s()<>\[\]{}\/%]+)\s+(\d+)\s+\d+\s+R\b/', $says, $named, PREG_SET_ORDER);

            foreach ($named as [, $name, $number]) {
                $font = (string) $file->says((int) $number);

                if (preg_match('/\/Type\s*\/Font\b/', $font) === 1) {
                    $fonts[$name] ??= $font;
                }
            }
        }

        return $fonts;
    }

    /** @return array{0: int, 1: bool} how many pictures, and whether one is as large as a page */
    private function pictures(PdfObjects $file): array
    {
        $pictures = array_filter(array_map(static fn (int $one): string => (string) $file->says($one), $file->withAStream()), $this->isAPicture(...));

        return [count($pictures), array_filter($pictures, self::isAsLargeAsAPage(...)) !== []];
    }

    private function isAPicture(string $says): bool
    {
        return preg_match('/\/Subtype\s*\/Image\b/', $says) === 1;
    }

    private static function isAsLargeAsAPage(string $picture): bool
    {
        return preg_match('/\/Width\s+(\d+)/', $picture, $width) === 1 && (int) $width[1] >= self::PAGE_DOTS
            && preg_match('/\/Height\s+(\d+)/', $picture, $height) === 1 && (int) $height[1] >= self::PAGE_DOTS;
    }

    /**
     * Does the recovered text look like a document rather than like glyph codes?
     *
     * Two tests, each aimed at a different way of getting nothing while appearing to get
     * something.
     *
     * **Too little, among pictures.** A scanned page sometimes carries one real text operator
     * — a page stamp, a form field label — and the handful of characters it yields is not the
     * page's contents. Applied only where there are image objects to be the real content;
     * a short document with no images is simply a short document.
     *
     * **Too few separators.** A subsetted font read without its character map produces long
     * unbroken runs of letters, because the glyph codes happen to land in the printable range.
     * Prose has a space every few characters and a table of figures has a line break every
     * few numbers; neither runs forty characters without one.
     */
    private function readsLikeProse(string $text, int $pages, int $images): bool
    {
        $length = mb_strlen($text);

        if ($images > 0 && $length < self::MIN_CHARACTERS_PER_PAGE * max($pages, 1)) {
            return false;
        }

        $breaks = preg_match_all('/\s/u', $text);

        return $length < 40 || ($breaks !== false && $breaks >= $length / 40);
    }
}
