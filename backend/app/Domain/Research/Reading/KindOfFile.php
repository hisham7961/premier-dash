<?php

declare(strict_types=1);

namespace App\Domain\Research\Reading;

use App\Domain\Research\PageRead;
use App\Domain\Research\Why;

/**
 * What a file is, by its own bytes, held against what the site says it is.
 *
 * Only what can be read as text is read. A paper, a picture, a packed folder or a program is recognised
 * by how it begins and left alone, whatever name it was given. A packed site map is the one thing that is
 * unpacked, and only up to the ceiling of a page.
 */
final readonly class KindOfFile
{
    public const HTML = 'html';

    public const FEED = 'feed';

    public const SITE_MAP = 'site_map';

    public const JSON = 'json';

    public const TEXT = 'text';

    /** A paper, read only where it was asked for as one. */
    public const PDF = 'pdf';

    private const BINARY = ['%PDF', "PK\x03\x04", "PK\x05\x06", "\x4DZ", "\x7fELF", "\x89PNG", 'GIF8', "\xFF\xD8\xFF", 'Rar!', "7z\xBC\xAF",
        'RIFF', "\xD0\xCF\x11\xE0", 'BZh', "\xFD7zXZ", "\xCA\xFE\xBA\xBE", "\x00asm", 'OggS', 'ID3'];

    private const TEXTUAL = '~^(?:text/|application/(?:[a-z0-9.+-]*\+)?(?:xml|json|xhtml)\b|application/(?:javascript|ld\+json))~';

    private const SAYS_NOTHING = ['', 'application/octet-stream', 'binary/octet-stream', 'application/unknown'];

    /** @param  array{string, string}|null  $no  state and reason where it is not read */
    private function __construct(public ?string $kind, public string $body, public ?array $no) {}

    public static function of(string $body, string $contentType, string $disposition, int $ceiling, bool $readsPapers = false): self
    {
        // Offered as a download or called anything: what counts is that it is one and was asked for as one.
        if ($readsPapers && str_starts_with($body, '%PDF-')) {
            return new self(self::PDF, $body, null);
        }

        $said = strtolower(trim(explode(';', $contentType)[0]));
        $isText = preg_match(self::TEXTUAL, $said) === 1;

        if (preg_match('/^\s*attachment\b/i', $disposition) === 1) {
            return self::no(Why::A_DOWNLOAD);
        }

        if (str_starts_with($body, "\x1F\x8B")) {
            $body = @gzdecode($body, $ceiling + 1);

            if ($body === false || strlen($body) > $ceiling) {
                return self::no(Why::TOO_LARGE);
            }

            $kind = self::ofXml($body);

            return $kind === null || $kind === self::HTML ? self::no(Why::KIND_NOT_READ) : new self($kind, $body, null);
        }

        if (array_any(self::BINARY, static fn (string $mark): bool => str_starts_with($body, $mark)) || str_contains(substr($body, 0, 4_096), "\0")) {
            return self::no($isText ? Why::NOT_WHAT_IT_SAYS : Why::KIND_NOT_READ);
        }

        if (! $isText && ! in_array($said, self::SAYS_NOTHING, true)) {
            return self::no(preg_match('~^(?:image|audio|video|font)/|pdf|zip|officedocument|msword|excel~', $said) === 1
                && self::byItsBeginning($body) === self::HTML ? Why::NOT_WHAT_IT_SAYS : Why::KIND_NOT_READ);
        }

        $kind = $said === 'text/plain' && self::ofXml($body) === null ? self::TEXT : self::byItsBeginning($body);

        return match (true) {
            $kind === null => self::no(Why::KIND_NOT_READ),
            // A script or a style is a text, and no page.
            in_array($said, ['text/css', 'text/javascript', 'application/javascript'], true) => self::no(Why::KIND_NOT_READ),
            str_contains($said, 'json') && $kind !== self::JSON => self::no(Why::NOT_WHAT_IT_SAYS),
            default => new self($kind, $body, null),
        };
    }

    private static function byItsBeginning(string $body): ?string
    {
        $start = ltrim(substr($body, 0, 65_536));

        return match (true) {
            self::ofXml($body) !== null => self::ofXml($body),
            preg_match('/^<\?xml/i', $start) === 1 && stripos($start, '<html') === false => null,
            preg_match('/<(?:!doctype\s+html|html|head|body|title|meta|link|script|div|p|h1|main|article|section|table)\b/i', $start) === 1 => self::HTML,
            preg_match('/^[\[{]/', $start) === 1 && json_validate($body, 64) => self::JSON,
            default => self::TEXT,
        };
    }

    private static function ofXml(string $body): ?string
    {
        $start = (string) preg_replace('/^(?:\xEF\xBB\xBF|\s+|<\?.*?\?>|<!--.*?-->|<!DOCTYPE[^>\[]*(?:\[.*?\]\s*)?>)+/is', '', substr($body, 0, 65_536));

        return preg_match('/^<(?:[a-z0-9]+:)?(rss|feed|rdf|urlset|sitemapindex|html)\b/i', $start, $root) !== 1 ? null : match (strtolower($root[1])) {
            'urlset', 'sitemapindex' => self::SITE_MAP,
            'html' => self::HTML,
            default => self::FEED,
        };
    }

    private static function no(string $why): self
    {
        return new self(null, '', [PageRead::REFUSED, $why]);
    }
}
