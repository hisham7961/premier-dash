<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Readers;

use App\Domain\Ai\Attachments\Extraction;
use App\Domain\Ai\Attachments\Kinds;
use App\Domain\Ai\Attachments\Limits;
use App\Domain\Ai\Attachments\Reader;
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
        return '3';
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
            $maps = $this->characterMaps($raw);
            [$text, $streams, $images, $paged, $pictured] = $this->text($raw, $maps);
        } catch (Throwable $e) {
            return Extraction::unread(AiAttachment::FAILED, 'parse_failed', [
                ...$summary,
                'error' => class_basename($e),
            ], pages: $pages);
        }

        $summary['content_streams'] = $streams;
        $summary['image_objects'] = $images;
        $summary['character_maps'] = count($maps);
        $summary['paged'] = $paged;

        // Form feeds are the page breaks this reader wrote, not something the file said.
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
        if ($paged && $pictured) {
            $bare = array_filter(explode("\f", $text), static fn (string $page): bool => mb_strlen(trim($page)) < self::BARE_PAGE_CHARACTERS);
            $summary[PicturesOfPages::BARE] = array_map(static fn (int $at): int => $at + 1, array_keys($bare));
        }

        return Extraction::read(
            text: $kept,
            summary: $summary,
            pages: $pages,
            truncated: $truncated,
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
     * Every `/ToUnicode` map in the file, by the font resource name that reaches it.
     *
     * A PDF names fonts per page — `/F1`, `/F2` — and each name points at a font object which
     * may carry a `/ToUnicode` stream translating glyph codes to characters. Resolving that
     * properly means walking each page's resource dictionary; this walks the file instead and
     * builds one table per name, which is right for the documents that matter here (a
     * statement or an invoice uses the same two or three fonts throughout) and wrong only for
     * a document that reuses `/F1` for different fonts on different pages. When it is wrong
     * the result fails `readsLikeProse()` and is refused rather than quoted.
     *
     * @return array<string, array<int, string>> font name => code => character
     */
    private function characterMaps(string $raw): array
    {
        $byObject = [];

        // Each `/ToUnicode N 0 R` reference, resolved to the stream it names.
        if (preg_match_all('/\/ToUnicode\s+(\d+)\s+\d+\s+R/', $raw, $references) === false) {
            return [];
        }

        foreach (array_unique($references[1]) as $objectNumber) {
            $stream = $this->objectStream($raw, (int) $objectNumber);

            if ($stream === null) {
                continue;
            }

            $map = $this->parseCmap($stream);

            if ($map !== []) {
                $byObject[(int) $objectNumber] = $map;
            }
        }

        if ($byObject === []) {
            return [];
        }

        // Tie the maps to the resource names that reach them: `/F1 5 0 R` inside a `/Font`
        // dictionary, where object 5 carries the `/ToUnicode` that was just decoded.
        $byName = [];

        if (preg_match_all('/\/([A-Za-z0-9_.+-]+)\s+(\d+)\s+\d+\s+R/', $raw, $pairs, PREG_SET_ORDER) !== false) {
            foreach ($pairs as [, $name, $object]) {
                $fontObject = $this->fontObjectFor($raw, (int) $object);

                if ($fontObject !== null && isset($byObject[$fontObject])) {
                    $byName[$name] ??= $byObject[$fontObject];
                }
            }
        }

        // Anything left over is still usable as a fallback for a stream whose font name was
        // not resolved: one map in a one-font document is the common case.
        $byName['*'] = reset($byObject);

        return $byName;
    }

    /** The `/ToUnicode` object number a font object points at, if it has one. */
    private function fontObjectFor(string $raw, int $objectNumber): ?int
    {
        $body = $this->objectBody($raw, $objectNumber);

        if ($body === null) {
            return null;
        }

        return preg_match('/\/ToUnicode\s+(\d+)\s+\d+\s+R/', $body, $m) === 1 ? (int) $m[1] : null;
    }

    /**
     * Parse a CMap's `beginbfchar` and `beginbfrange` sections into code => character.
     *
     * The two forms that matter:
     *   `<0041> <0061>`                    one code to one character
     *   `<0041> <0043> <0061>`             a run of codes starting at a character
     *   `<0041> <0043> [<0061> <0062> …]`  a run of codes to a list of characters
     *
     * @return array<int, string>
     */
    private function parseCmap(string $cmap): array
    {
        $map = [];

        if (preg_match_all('/beginbfchar(.*?)endbfchar/s', $cmap, $sections) !== false) {
            foreach ($sections[1] ?? [] as $section) {
                if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]*)>/', $section, $pairs, PREG_SET_ORDER) !== false) {
                    foreach ($pairs as [, $code, $value]) {
                        $map[hexdec($code)] = $this->utf16be($value);
                    }
                }
            }
        }

        if (preg_match_all('/beginbfrange(.*?)endbfrange/s', $cmap, $sections) !== false) {
            foreach ($sections[1] ?? [] as $section) {
                // The list form first, so its brackets are consumed before the scalar form
                // reads the same line as a pair.
                if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*\[(.*?)\]/s', $section, $lists, PREG_SET_ORDER) !== false) {
                    foreach ($lists as [$whole, $from, , $values]) {
                        $section = str_replace($whole, '', $section);
                        $start = (int) hexdec($from);

                        if (preg_match_all('/<([0-9A-Fa-f]*)>/', $values, $each) !== false) {
                            foreach ($each[1] as $offset => $value) {
                                $map[$start + $offset] = $this->utf16be($value);
                            }
                        }
                    }
                }

                if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]*)>/', $section, $ranges, PREG_SET_ORDER) !== false) {
                    foreach ($ranges as [, $from, $to, $value]) {
                        $start = (int) hexdec($from);
                        $end = (int) hexdec($to);
                        $base = (int) hexdec($value === '' ? '0' : $value);

                        // A range with a thousand entries is ordinary; one with a million is a
                        // malformed file, and expanding it would be the whole of the attack.
                        for ($code = $start; $code <= min($end, $start + 65535); $code++) {
                            $map[$code] = mb_convert_encoding(
                                pack('n', $base + ($code - $start)),
                                'UTF-8',
                                'UTF-16BE',
                            );
                        }
                    }
                }
            }
        }

        return $map;
    }

    /** A hex string of UTF-16BE code units, as UTF-8. */
    private function utf16be(string $hex): string
    {
        if ($hex === '' || strlen($hex) % 2 !== 0) {
            return '';
        }

        $bytes = @hex2bin($hex);

        if ($bytes === false) {
            return '';
        }

        return (string) mb_convert_encoding($bytes, 'UTF-8', 'UTF-16BE');
    }

    /**
     * The decoded contents of one indirect object's stream.
     */
    private function objectStream(string $raw, int $objectNumber): ?string
    {
        if (preg_match(
            '/(?:^|[^0-9])'.$objectNumber.'\s+\d+\s+obj\b(.*?)stream\r?\n(.*?)endstream/s',
            $raw,
            $m,
        ) !== 1) {
            return null;
        }

        return $this->decode($m[1], $m[2]);
    }

    /** One indirect object's dictionary, without its stream. */
    private function objectBody(string $raw, int $objectNumber): ?string
    {
        return preg_match(
            '/(?:^|[^0-9])'.$objectNumber.'\s+\d+\s+obj\b(.*?)(?:stream|endobj)/s',
            $raw,
            $m,
        ) === 1 ? $m[1] : null;
    }

    /**
     * Inflate a stream if its filter is one this reader handles.
     *
     * `FlateDecode` only. An image filter — `DCTDecode`, `JPXDecode`, `CCITTFaxDecode` — is
     * left alone, which is the whole scanned-page case: those streams are pictures, this reader
     * does not decode pictures, and that fact becomes `no_text_layer` rather than silence.
     */
    private function decode(string $dictionary, string $stream): ?string
    {
        if (preg_match('/\/Filter\s*\/?\[?\s*\/?([A-Za-z0-9]+)/', $dictionary, $m) !== 1) {
            // No filter: the stream is already plain.
            return $stream;
        }

        if ($m[1] !== 'FlateDecode') {
            return null;
        }

        // The ceiling is the point. Both of these take a maximum and stop at it, and without
        // one a stream that inflates a thousandfold does not fail — it exhausts the worker's
        // memory and takes every other queued job down with it (DOC-01). A stream that will
        // not fit is treated exactly like a filter this reader does not understand: null, so
        // the page is not read and the answer says it was not.
        $ceiling = Limits::inflatedStreamBytes();

        $inflated = @gzuncompress($stream, $ceiling);

        if ($inflated === false) {
            // Some writers omit the zlib header, and some leave a stray byte before it.
            $inflated = @gzinflate($stream, $ceiling) ?: @gzinflate(substr($stream, 1), $ceiling);
        }

        return $inflated === false ? null : $inflated;
    }

    /**
     * Every text-showing operator in every content stream, page by page.
     *
     * Content streams lie in a file in whatever order the writer left them. Where the page tree
     * says which stream belongs to which page the text comes out in reading order, with a form feed
     * between pages, so that a passage can be cited by the page it is on. Where it does not (an
     * object stream hides the tree, or a stream is shared) the order of the file is kept and no
     * page is claimed for anything.
     *
     * @param  array<string, array<int, string>>  $maps
     * @return array{0: string, 1: int, 2: int, 3: bool, 4: bool} the text, how many content streams, how
     *                                                            many images, whether pages are known, and
     *                                                            whether an image is as large as a page
     */
    private function text(string $raw, array $maps): array
    {
        $images = preg_match_all('/\/Subtype\s*\/Image/', $raw) ?: 0;
        $found = [];
        $streams = 0;
        $length = 0;
        $pictured = false;

        if (preg_match_all('/(\d+)\s+\d+\s+obj\b(.*?)stream\r?\n(.*?)endstream/s', $raw, $objects, PREG_SET_ORDER) === false) {
            return ['', 0, (int) $images, false, false];
        }

        foreach ($objects as [, $number, $dictionary, $stream]) {
            [$number, $dictionary] = self::nearestObject((int) $number, $dictionary);

            if (preg_match('/\/Subtype\s*\/Image\b/', $dictionary) === 1) {
                $pictured = $pictured || self::isAsLargeAsAPage($dictionary);

                continue;
            }

            $content = $this->decode($dictionary, $stream);

            if ($content === null || ! str_contains($content, 'BT')) {
                continue;
            }

            $streams++;
            $text = $this->fromContentStream($content, $maps);

            if ($text === '') {
                continue;
            }

            $found[] = [$number, $text];
            $length += mb_strlen($text);

            if ($length > Limits::storedCharacters()) {
                break;
            }
        }

        $pages = $this->streamPages($raw);
        $known = $found !== [] && $pages !== [];

        foreach ($found as [$number]) {
            $known = $known && isset($pages[$number]);
        }

        if (! $known) {
            return [implode("\n", array_column($found, 1)), $streams, (int) $images, false, $pictured];
        }

        $byPage = array_fill(1, max($pages), []);

        foreach ($found as [$number, $text]) {
            $byPage[$pages[$number]][] = $text;
        }

        return [
            implode("\f", array_map(static fn (array $parts): string => implode("\n", $parts), $byPage)),
            $streams,
            (int) $images,
            true,
            $pictured,
        ];
    }

    private static function isAsLargeAsAPage(string $picture): bool
    {
        return preg_match('/\/Width\s+(\d+)/', $picture, $width) === 1 && (int) $width[1] >= self::PAGE_DOTS
            && preg_match('/\/Height\s+(\d+)/', $picture, $height) === 1 && (int) $height[1] >= self::PAGE_DOTS;
    }

    /**
     * The object a stream belongs to, out of everything between the last stream and this one.
     *
     * Fonts, pages and other objects with no stream of their own lie in between, and the match
     * opens at the first of them. The stream is the last one's, and so is the dictionary that says
     * how it was compressed.
     *
     * @return array{0: int, 1: string}
     */
    private static function nearestObject(int $number, string $between): array
    {
        if (preg_match_all('/(\d+)\s+\d+\s+obj\b/', $between, $opened, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) < 1) {
            return [$number, $between];
        }

        $last = $opened[count($opened) - 1];

        return [(int) $last[1][0], substr($between, $last[0][1] + strlen($last[0][0]))];
    }

    /**
     * The page each content stream is on, read off the page tree.
     *
     * Walked from the catalogue down through `/Kids`, because the order of the page objects in the
     * file is not the order of the pages. A stream two pages share is on neither for this purpose:
     * a citation that might be to either page is not a citation.
     *
     * @return array<int, int> content stream object number => page, from 1
     */
    private function streamPages(string $raw): array
    {
        if (preg_match_all('/(?:^|[^0-9])(\d+)\s+\d+\s+obj\b(.*?)(?:stream|endobj)/s', $raw, $objects, PREG_SET_ORDER) === false) {
            return [];
        }

        $dictionaries = [];
        $root = null;

        foreach ($objects as [, $number, $body]) {
            $dictionaries[(int) $number] = $body;

            if (preg_match('/\/Type\s*\/Catalog\b/', $body) === 1
                && preg_match('/\/Pages\s+(\d+)\s+\d+\s+R/', $body, $m) === 1) {
                $root = (int) $m[1];
            }
        }

        if ($root === null) {
            return [];
        }

        $pages = [];
        $shared = [];
        $page = 0;
        $queue = [$root];
        $seen = [];

        while ($queue !== [] && $page < Limits::pages()) {
            $number = array_shift($queue);
            $body = $dictionaries[$number] ?? null;

            if ($body === null || isset($seen[$number])) {
                // Out of reach, or a tree that points back at itself. Either way the count of pages
                // after this one could not be trusted, so none is given.
                return [];
            }

            $seen[$number] = true;

            if (preg_match('/\/Kids\s*\[(.*?)\]/s', $body, $kids) === 1) {
                preg_match_all('/(\d+)\s+\d+\s+R/', $kids[1], $references);
                $queue = [...array_map(intval(...), $references[1]), ...$queue];

                continue;
            }

            $page++;
            $contents = preg_match('/\/Contents\s*\[(.*?)\]/s', $body, $list) === 1
                ? $list[1]
                : (preg_match('/\/Contents\s+(\d+\s+\d+\s+R)/', $body, $one) === 1 ? $one[1] : '');

            preg_match_all('/(\d+)\s+\d+\s+R/', $contents, $references);

            foreach (array_map(intval(...), $references[1]) as $stream) {
                if (isset($pages[$stream]) && $pages[$stream] !== $page) {
                    $shared[$stream] = true;
                }

                $pages[$stream] = $page;
            }
        }

        return array_diff_key($pages, $shared);
    }

    /**
     * Text out of one content stream.
     *
     * Only five operators are read: `Tf` to know which font is current, `Tj` and `'` and `"`
     * for a string, `TJ` for an array of strings and kerning numbers, and `Td`/`TD`/`T*`/`ET`
     * as the places a line ends. Every other operator in the stream — every path, every
     * colour, every transformation — is skipped, because none of them says anything.
     *
     * @param  array<string, array<int, string>>  $maps
     */
    private function fromContentStream(string $content, array $maps): string
    {
        $lines = [];
        $line = '';
        $map = $maps['*'] ?? [];

        // One pass over the operators. The pattern alternates between the things worth
        // reading, so anything else falls through without a branch.
        $pattern = '/'
            .'\/([A-Za-z0-9_.+-]+)\s+[\d.]+\s+Tf'     // 1: font selected
            // Possessive on purpose. A page whose text is one long literal — 54,000 characters
            // in a single `(...)` — made PCRE build a backtracking stack until the JIT ran out
            // of it, `preg_match_all` returned false, and a document plainly full of text was
            // reported as having no text layer. The two alternatives cannot both match the
            // same first character, so there is nothing to gain by backtracking anyway.
            .'|\((?:\\\\.|[^\\\\()])*+\)\s*(Tj|TJ|\'|")' // 2: literal string shown
            .'|<([0-9A-Fa-f\s]*)>\s*(Tj|TJ|\'|")'     // 3,4: hex string shown
            .'|\[((?:[^\[\]\\\\]|\\\\.)*)\]\s*TJ'     // 5: array shown
            .'|(T\*|Td|TD|ET)'                        // 6: line break
            .'/s';

        if (preg_match_all($pattern, $content, $tokens, PREG_SET_ORDER) === false) {
            return '';
        }

        foreach ($tokens as $token) {
            if (($token[1] ?? '') !== '') {
                $map = $maps[$token[1]] ?? $maps['*'] ?? [];

                continue;
            }

            if (($token[6] ?? '') !== '') {
                if (trim($line) !== '') {
                    $lines[] = trim($line);
                }

                $line = '';

                continue;
            }

            if (($token[5] ?? '') !== '') {
                $line .= $this->fromArray($token[5], $map);

                continue;
            }

            if (($token[3] ?? '') !== '') {
                $line .= $this->fromHex($token[3], $map);

                continue;
            }

            if (($token[2] ?? '') !== '') {
                $line .= $this->fromLiteral($token[0], $map);
            }
        }

        if (trim($line) !== '') {
            $lines[] = trim($line);
        }

        return implode("\n", $lines);
    }

    /**
     * A `TJ` array: strings with kerning numbers between them.
     *
     * A large negative kern is a word space in most writers' output, so it becomes one here;
     * without that, "Total due" comes back as "Totaldue".
     *
     * @param  array<int, string>  $map
     */
    private function fromArray(string $array, array $map): string
    {
        $out = '';

        if (preg_match_all('/\((?:\\\\.|[^\\\\()])*\)|<[0-9A-Fa-f\s]*>|-?[\d.]+/s', $array, $parts) === false) {
            return '';
        }

        foreach ($parts[0] as $part) {
            if (str_starts_with($part, '(')) {
                $out .= $this->fromLiteral($part, $map);
            } elseif (str_starts_with($part, '<')) {
                $out .= $this->fromHex(trim($part, '<>'), $map);
            } elseif ((float) $part <= -120.0) {
                $out .= ' ';
            }
        }

        return $out;
    }

    /**
     * A literal `(…)` string.
     *
     * @param  array<int, string>  $map
     */
    private function fromLiteral(string $token, array $map): string
    {
        $start = strpos($token, '(');
        $end = strrpos($token, ')');

        if ($start === false || $end === false || $end <= $start) {
            return '';
        }

        $body = substr($token, $start + 1, $end - $start - 1);

        $body = preg_replace_callback(
            '/\\\\(n|r|t|b|f|\(|\)|\\\\|[0-7]{1,3})/',
            static fn (array $m): string => match ($m[1]) {
                'n' => "\n",
                'r' => "\r",
                't' => "\t",
                'b', 'f' => ' ',
                '(' => '(',
                ')' => ')',
                '\\' => '\\',
                default => chr((int) octdec($m[1])),
            },
            $body,
        ) ?? $body;

        if ($map !== []) {
            // A font with a character map addresses glyphs by code, one byte at a time for a
            // simple font.
            $mapped = '';

            for ($i = 0, $n = strlen($body); $i < $n; $i++) {
                $code = ord($body[$i]);
                $mapped .= $map[$code] ?? chr($code);
            }

            $body = $mapped;
        }

        return mb_check_encoding($body, 'UTF-8')
            ? $body
            : (string) mb_convert_encoding($body, 'UTF-8', 'Windows-1252');
    }

    /**
     * A hex `<…>` string: two or four hex digits per glyph.
     *
     * @param  array<int, string>  $map
     */
    private function fromHex(string $hex, array $map): string
    {
        $clean = preg_replace('/\s+/', '', $hex) ?? '';

        if ($clean === '') {
            return '';
        }

        // Four digits per code where a map says the codes are two bytes wide, which is what a
        // composite font uses; two otherwise.
        $width = ($map !== [] && max(array_keys($map)) > 255) ? 4 : 2;
        $clean = str_pad($clean, (int) (ceil(strlen($clean) / $width) * $width), '0');
        $out = '';

        foreach (str_split($clean, $width) as $unit) {
            $code = (int) hexdec($unit);

            if (isset($map[$code])) {
                $out .= $map[$code];

                continue;
            }

            $out .= $width === 2
                ? (string) mb_convert_encoding(chr($code), 'UTF-8', 'Windows-1252')
                : (string) mb_convert_encoding(pack('n', $code), 'UTF-8', 'UTF-16BE');
        }

        return $out;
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
