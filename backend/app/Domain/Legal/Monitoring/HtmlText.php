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
 * It knows nothing of law: whoever reads a public page reads it here. What a reader of the page would
 * not see is not among its words, as far as its markup says so. A rule in a style sheet is not looked up.
 *
 * Menus, scripts and footers change every day and none of them is law, so a page compared as it was
 * served differs every time it is read. What is kept is the main part, one block to a line, which is
 * also what lets two versions be compared article by article.
 */
final class HtmlText
{
    private const LEFT_OUT = [
        'script', 'style', 'noscript', 'template', 'nav', 'header', 'footer', 'aside',
        'iframe', 'svg', 'head', 'title', ...self::CONTROLS,
    ];

    /**
     * What a form is filled in with. The form itself is read: a good many public sites are written so
     * that every page is one form from its first word to its last.
     */
    private const CONTROLS = ['button', 'select', 'datalist', 'textarea', 'input'];

    /** Inline styles under which nothing is seen. */
    private const UNSEEN = '/(?:^|;)\s*(?:display\s*:\s*none|visibility\s*:\s*hidden|opacity\s*:\s*0(?:\.0+)?\s*(?:;|!|$)|font-size\s*:\s*0(?:[a-z%]+)?\s*(?:;|!|$))/i';

    private const BLOCKS = [
        'p', 'div', 'section', 'article', 'main', 'li', 'ul', 'ol', 'tr', 'table', 'blockquote', 'pre',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'dt', 'dd', 'br', 'hr',
    ];

    public static function of(string $html): string
    {
        return self::read($html, self::leftOut(...));
    }

    /**
     * The words as this class gave them when forms were left out whole and hidden parts were read.
     *
     * Texts kept from then stand on record, and a page is compared with them. Without this, each would
     * once be reported as changed when only the reading of it had.
     */
    public static function asReadBefore(string $html): string
    {
        return self::read($html, static fn (DOMElement $one): bool => in_array(mb_strtolower($one->tagName), [
            'script', 'style', 'noscript', 'template', 'nav', 'header', 'footer', 'aside', 'form',
            'button', 'select', 'iframe', 'svg', 'head', 'title',
        ], true));
    }

    /** @param  callable(DOMElement): bool  $leftOut */
    private static function read(string $html, callable $leftOut): string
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

        $words = self::wordsUnder(self::mainPartOf($page), $leftOut);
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

    private static function leftOut(DOMElement $one): bool
    {
        $tag = mb_strtolower($one->tagName);

        return in_array($tag, self::LEFT_OUT, true)
            // "until-found" is folded away and opens for whoever looks for it.
            || ($one->hasAttribute('hidden') && mb_strtolower(trim($one->getAttribute('hidden'))) !== 'until-found')
            || preg_match(self::UNSEEN, $one->getAttribute('style')) === 1
            // The name of a field, and not a label somebody set ordinary words in.
            || ($tag === 'label' && ($one->getAttribute('for') !== '' || self::holdsAControl($one)));
    }

    private static function holdsAControl(DOMElement $one): bool
    {
        foreach (self::CONTROLS as $tag) {
            if ($one->getElementsByTagName($tag)->length > 0) {
                return true;
            }
        }

        return false;
    }

    /** @param  callable(DOMElement): bool  $leftOut */
    private static function wordsUnder(?DOMNode $node, callable $leftOut): string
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

            if (! $child instanceof DOMElement || $leftOut($child)) {
                continue;
            }

            $inside = self::wordsUnder($child, $leftOut);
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
