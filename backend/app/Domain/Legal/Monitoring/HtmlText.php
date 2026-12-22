<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * The words of a published page, without the page.
 *
 * Menus, scripts and footers change every day and none of them is law, so a page compared as it was
 * served differs every time it is read. What is kept is the main part, one block to a line, which is
 * also what lets two versions be compared article by article.
 */
final class HtmlText
{
    private const LEFT_OUT = [
        'script', 'style', 'noscript', 'template', 'nav', 'header', 'footer', 'aside', 'form',
        'button', 'select', 'iframe', 'svg', 'head', 'title',
    ];

    private const BLOCKS = [
        'p', 'div', 'section', 'article', 'main', 'li', 'ul', 'ol', 'tr', 'table', 'blockquote', 'pre',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'dt', 'dd', 'br', 'hr',
    ];

    public static function of(string $html): string
    {
        $page = new DOMDocument;
        $quiet = libxml_use_internal_errors(true);

        // LIBXML_NONET: a page may name an external entity or a stylesheet, and reading one is not
        // permission to go and fetch what it names.
        $loaded = $page->loadHTML('<?xml encoding="utf-8"?>'.self::asUtf8($html), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        libxml_clear_errors();
        libxml_use_internal_errors($quiet);

        if ($loaded === false) {
            return '';
        }

        $words = self::wordsUnder(self::mainPartOf($page));
        $lines = array_map(
            static fn (string $line): string => trim((string) preg_replace('/[^\S\n]+/u', ' ', $line)),
            explode("\n", $words),
        );

        return trim((string) preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));
    }

    private static function mainPartOf(DOMDocument $page): ?DOMNode
    {
        foreach (['main', 'article'] as $tag) {
            $found = $page->getElementsByTagName($tag);

            if ($found->length === 1) {
                return $found->item(0);
            }
        }

        return $page->getElementsByTagName('body')->item(0) ?? $page->documentElement;
    }

    private static function wordsUnder(?DOMNode $node): string
    {
        if ($node === null) {
            return '';
        }

        $out = '';

        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMText) {
                $out .= (string) preg_replace('/\s+/u', ' ', $child->data);

                continue;
            }

            if (! $child instanceof DOMElement || in_array(mb_strtolower($child->tagName), self::LEFT_OUT, true)) {
                continue;
            }

            $inside = self::wordsUnder($child);
            $out .= in_array(mb_strtolower($child->tagName), self::BLOCKS, true) ? "\n".$inside."\n" : $inside;
        }

        return $out;
    }

    /** An older ministry page is often in the Windows Arabic encoding and says so only in its markup. */
    private static function asUtf8(string $html): string
    {
        if (mb_check_encoding($html, 'UTF-8')) {
            return $html;
        }

        $named = preg_match('/charset\s*=\s*["\']?\s*([a-z0-9_-]+)/i', mb_substr($html, 0, 4096, '8bit'), $found) === 1
            ? $found[1]
            : 'windows-1256';

        $converted = @iconv($named, 'UTF-8//IGNORE', $html);

        return $converted === false ? mb_convert_encoding($html, 'UTF-8', 'ISO-8859-1') : $converted;
    }
}
