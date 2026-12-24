<?php

declare(strict_types=1);

namespace App\Domain\Support\Reading;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * The words of a published page, without the page.
 *
 * It knows nothing of law: whoever reads a public page reads it here. What a reader of the page would
 * not see is not among its words, as far as its markup and the styles it carries itself say so. A style
 * sheet it only names is not fetched.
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

    /** The same said of a class, but for what is often faded in: the property, and that nothing is seen under it. */
    private const HIDES = '/(?:^|;)\s*(?:(display)\s*:\s*none|(visibility)\s*:\s*hidden|(font-size)\s*:\s*0(?:[a-z%]+)?)\s*(?:;|!|$)/i';

    private const BLOCKS = [
        'p', 'div', 'section', 'article', 'main', 'li', 'ul', 'ol', 'tr', 'table', 'blockquote', 'pre',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'dt', 'dd', 'br', 'hr',
    ];

    public static function of(string $html): string
    {
        return self::read($html, self::leftOut(...));
    }

    /**
     * The words as this class gives them where the page's own styles are not looked at, as it once did.
     *
     * For the same reason as {@see self::asReadBefore()}.
     */
    public static function withoutItsStyles(string $html): string
    {
        return self::read($html, static fn (DOMElement $one): bool => self::leftOut($one, []));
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

    /** @param  callable(DOMElement, array<string, string>): bool  $leftOut */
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

        $hiding = self::classesThatHide($page);
        $words = self::wordsUnder(self::mainPartOf($page), static fn (DOMElement $one): bool => $leftOut($one, $hiding));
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

    /**
     * The classes the page's own styles hide, each with the property that does it.
     *
     * Only a rule about the class alone counts. Where another rule shows the class, or a script on the
     * page names it, it is something a reader can open, like a tab or a folded answer, and stays among the
     * words. So does what is hidden on paper or on a small screen alone.
     *
     * @return array<string, string>
     */
    private static function classesThatHide(DOMDocument $page): array
    {
        [$styles, $scripts] = ['', ''];

        foreach ($page->getElementsByTagName('style') as $one) {
            if (in_array(mb_strtolower(trim($one->getAttribute('media'))), ['', 'all', 'screen'], true) && mb_strtolower((string) $one->parentNode?->nodeName) !== 'noscript') {
                $styles .= "\n".$one->textContent;
            }
        }

        if (! str_contains($styles, '.')) {
            return [];
        }

        foreach ($page->getElementsByTagName('script') as $one) {
            $scripts .= "\n".$one->textContent;
        }

        $styles = (string) preg_replace('~/\*.*?\*/~s', ' ', $styles);
        $always = (string) preg_replace('/@[^{};]+\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}/', ' ', $styles);
        $rules = static fn (string $in): array => preg_match_all('/([^{};]+)\{([^{}]*)\}/', $in, $found, PREG_SET_ORDER) ? $found : [];
        $hiding = [];

        foreach ($rules($always) as [, $selectors, $said]) {
            if (preg_match(self::HIDES, $said, $by, PREG_UNMATCHED_AS_NULL) !== 1) {
                continue;
            }

            foreach (explode(',', $selectors) as $selector) {
                if (preg_match('/^\s*\.([\w-]+)\s*$/D', $selector, $class) === 1) {
                    $hiding[$class[1]] = mb_strtolower($by[1] ?? $by[2] ?? $by[3] ?? '');
                }
            }
        }

        // Each rule and the scripts are gone through once, and not once for every class: a page can be
        // written with thousands of both to keep its reader busy.
        foreach ($rules($styles) as [, $selectors, $said]) {
            preg_match_all('/(?<![\w-])\.([\w-]+)/', $selectors, $named);

            foreach (array_unique($named[1]) as $class) {
                if (isset($hiding[$class]) && self::shows($said, $hiding[$class])) {
                    unset($hiding[$class]);
                }
            }
        }

        if ($hiding !== []) {
            $hiding = array_diff_key($hiding, array_flip(preg_split('/[^\w-]+/', $scripts, -1, PREG_SPLIT_NO_EMPTY) ?: []));
        }

        return $hiding;
    }

    /** Whether a style gives a property a value under which something is seen. */
    private static function shows(string $said, string $property): bool
    {
        return preg_match('/(?:^|;)\s*'.$property.'\s*:/i', $said) === 1 && (preg_match(self::HIDES, $said, $by) !== 1 || mb_strtolower(end($by)) !== $property);
    }

    /** @param  array<string, string>  $hiding  the classes that are hidden, and by which property */
    private static function isOfAHiddenClass(DOMElement $one, array $hiding): bool
    {
        foreach ($hiding === [] ? [] : (preg_split('/\s+/', $one->getAttribute('class')) ?: []) as $class) {
            // What stands on the element itself counts for more.
            if (isset($hiding[$class]) && ! self::shows($one->getAttribute('style'), $hiding[$class])) {
                return true;
            }
        }

        return false;
    }

    /** @param  array<string, string>  $hiding */
    private static function leftOut(DOMElement $one, array $hiding): bool
    {
        $tag = mb_strtolower($one->tagName);

        return in_array($tag, self::LEFT_OUT, true)
            // "until-found" is folded away and opens for whoever looks for it.
            || ($one->hasAttribute('hidden') && mb_strtolower(trim($one->getAttribute('hidden'))) !== 'until-found')
            || preg_match(self::UNSEEN, $one->getAttribute('style')) === 1
            || self::isOfAHiddenClass($one, $hiding)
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
