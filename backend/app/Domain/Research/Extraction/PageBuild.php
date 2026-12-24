<?php

declare(strict_types=1);

namespace App\Domain\Research\Extraction;

use App\Domain\Research\Reading\PlainWords;
use DOMElement;
use DOMXPath;

/**
 * How a page is made, as far as its own markup says so: what it hands to search engines, and what somebody
 * who hears it read out would miss.
 *
 * It is counted from the document that was read. What a style sheet or a script does to it is not seen, so
 * none of this is a test of accessibility, and nothing here says it is one.
 */
final class PageBuild
{
    private const LONGEST = 500;

    /** Past so many of a kind the picture does not change. */
    private const MOST = 2_000;

    private const NAMED = '(@aria-label or @aria-labelledby or @title)';

    /** @return array<string, mixed> */
    public static function of(DOMXPath $page): array
    {
        $heading = SchemaTree::elements($page, '//h1');

        return [
            'description' => PlainWords::line($page->evaluate('string(//meta[translate(@name, "DESCRIPTON", "descripton") = "description"]/@content)'), self::LONGEST),
            'heading' => PlainWords::line(($heading[0] ?? null)?->textContent, self::LONGEST),
            'main_headings' => count($heading),
            'names_its_language' => trim((string) $page->evaluate('string(/html/@lang)')) !== '',
            'reads_from' => self::direction($page),
            'other_languages' => self::languages($page),
            'fits_small_screens' => str_contains(strtolower((string) $page->evaluate('string(//meta[@name = "viewport"]/@content)')), 'width'),
            'may_be_listed' => preg_match('/\b(?:noindex|none)\b/i', (string) $page->evaluate('string(//meta[translate(@name, "ROBTS", "robts") = "robots"]/@content)')) !== 1,
            'names_its_address' => (float) $page->evaluate('count(//link[translate(@rel, "CANOIL", "canoil") = "canonical" and @href])') > 0,
            'has_search' => (float) $page->evaluate('count(//input[@type = "search" or @name = "q" or @name = "s" or @name = "search"]|//*[@role = "search"])') > 0,
            'images' => self::count($page, '//img'),
            // An empty text is said on purpose: the picture is there for the eye alone.
            'images_without_words' => self::count($page, '//img[not(@alt) and not'.self::NAMED.' and not(@role = "presentation") and not(@aria-hidden = "true")]'),
            'links_without_words' => count(array_filter(
                array_slice(SchemaTree::elements($page, '//a[@href and not'.self::NAMED.']'), 0, self::MOST),
                static fn (DOMElement $link): bool => trim($link->textContent) === '' && (float) $page->evaluate('count(.//img[normalize-space(@alt) != ""]|.//*[@aria-label or local-name() = "title"])', $link) < 1,
            )),
            'fields' => self::count($page, self::fields('')),
            'fields_without_label' => self::count($page, self::fields('and not'.self::NAMED.' and not(ancestor::label) and not(@id = //label/@for)')),
        ];
    }

    private static function fields(string $which): string
    {
        return '//*[(local-name() = "select" or local-name() = "textarea" or (local-name() = "input" and not(@type = "hidden" or @type = "submit" or @type = "button" or @type = "image" or @type = "reset"))) '.$which.']';
    }

    private static function count(DOMXPath $page, string $what): int
    {
        return (int) min(self::MOST, (float) $page->evaluate('count('.$what.')'));
    }

    private static function direction(DOMXPath $page): ?string
    {
        $said = strtolower(trim((string) $page->evaluate('string((/html/@dir|/html/body/@dir)[1])')));

        return in_array($said, ['rtl', 'ltr'], true) ? $said : null;
    }

    /** @return list<string> */
    private static function languages(DOMXPath $page): array
    {
        $tags = array_map(static fn (DOMElement $link): ?string => Languages::tag($link->getAttribute('hreflang')), array_slice(SchemaTree::elements($page, '//link[@hreflang and @href]'), 0, 200));

        return array_values(array_unique(array_filter($tags)));
    }
}
