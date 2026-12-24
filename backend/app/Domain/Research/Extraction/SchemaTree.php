<?php

declare(strict_types=1);

namespace App\Domain\Research\Extraction;

use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * What a page tells programs about itself, in the vocabulary of schema.org, as plain trees.
 *
 * A thing is `['@type' => list of names, property => value, …]`, whether it was written as JSON-LD or
 * between the words as microdata, so that both are understood in one place.
 */
final class SchemaTree
{
    private const DEEPEST = 12;

    private const MOST_THINGS = 2_000;

    /** Of one thing, and of all things of a page together. */
    private const MOST_PROPERTIES = 500;

    private const MOST_MARKED = 20_000;

    /** @return list<array<string, mixed>> */
    public static function jsonLd(DOMXPath $page): array
    {
        $things = [];
        $byId = [];

        foreach (self::elements($page, '//script[contains(translate(@type, "LDJSON", "ldjson"), "ld+json")]') as $script) {
            $said = json_decode(trim((string) preg_replace('~^\s*(?:<!--|//\s*<!\[CDATA\[)|(?:-->|//\s*\]\]>)\s*$~', '', $script->textContent)), true, 48, JSON_BIGINT_AS_STRING);

            if (is_array($said)) {
                self::gather($said, $things, $byId, 0);
            }
        }

        return array_map(static fn (array $thing): array => self::joined($thing, $byId), $things);
    }

    /**
     * The page is gone through once, and each property handed to the nearest thing round it.
     *
     * @return array{list<array<string, mixed>>, bool} the things, and whether the page had more than are read
     */
    public static function microdata(DOMXPath $page): array
    {
        $all = $page->query('//*[@itemscope or @itemprop]');
        $marked = [];
        $scopes = [];
        $of = [];

        foreach ($all === false ? [] : $all as $one) {
            if (count($marked) >= self::MOST_MARKED || count($scopes) >= self::MOST_THINGS) {
                break;
            }

            if (! $one instanceof DOMElement) {
                continue;
            }

            // Kept, so that an element is the same object when it is met again as the one round another.
            $marked[] = $one;
            $isScope = $one->hasAttribute('itemscope');

            if ($one->hasAttribute('itemprop')) {
                for ($round = $one->parentNode; $round !== null && ! isset($scopes[spl_object_id($round)]); $round = $round->parentNode);
                $round !== null && $of[spl_object_id($round)][] = $one;
            }

            if ($isScope) {
                $scopes[spl_object_id($one)] = $one;
            }
        }

        $things = array_map(static fn (DOMElement $one): array => self::scoped($one, $of, 0), array_filter($scopes, static fn (DOMElement $one): bool => ! $one->hasAttribute('itemprop')));

        return [array_values(array_filter($things, static fn (array $thing): bool => $thing['@type'] !== [])), $all !== false && count($marked) < $all->length];
    }

    /**
     * The names of a thing's types, without the address of the vocabulary.
     *
     * @return list<string>
     */
    public static function types(mixed $said): array
    {
        $names = array_map(
            static fn (string $one): string => (string) preg_replace('~^(?:https?://(?:www\.)?schema\.org/|schema:)~i', '', trim($one)),
            array_filter(is_array($said) ? $said : preg_split('/\s+/', (string) (is_string($said) ? $said : '')), is_string(...)),
        );

        return array_values(array_filter($names, static fn (string $one): bool => preg_match('/^[A-Za-z0-9]{2,60}$/', $one) === 1));
    }

    /**
     * @param  array<array-key, mixed>  $said
     * @param  list<array<string, mixed>>  $things
     * @param  array<string, array<string, mixed>>  $byId
     */
    private static function gather(array $said, array &$things, array &$byId, int $depth): void
    {
        if ($depth > 3 || count($things) >= self::MOST_THINGS) {
            return;
        }

        if (array_is_list($said)) {
            foreach ($said as $one) {
                is_array($one) && self::gather($one, $things, $byId, $depth + 1);
            }

            return;
        }

        if (isset($said['@graph']) && is_array($said['@graph'])) {
            self::gather($said['@graph'], $things, $byId, $depth + 1);
        }

        if (isset($said['@type'])) {
            $thing = self::named($said, 0);
            $things[] = $thing;

            if (is_string($said['@id'] ?? null)) {
                $byId[$said['@id']] = $thing;
            }
        }
    }

    /**
     * @param  array<array-key, mixed>  $said
     * @return array<array-key, mixed>
     */
    private static function named(array $said, int $depth): array
    {
        if ($depth > self::DEEPEST) {
            return [];
        }

        $out = array_map(static fn (mixed $one): mixed => is_array($one) ? self::named($one, $depth + 1) : $one, $said);

        if (! array_is_list($said)) {
            $out['@type'] = self::types($said['@type'] ?? []);
        }

        return $out;
    }

    /**
     * What one thing names by its number stands beside it: `"brand": {"@id": "#b"}`. One step, so that two
     * things that name each other end somewhere.
     *
     * @param  array<string, mixed>  $thing
     * @param  array<string, array<string, mixed>>  $byId
     * @return array<string, mixed>
     */
    private static function joined(array $thing, array $byId): array
    {
        $lookUp = static fn (mixed $one): mixed => is_array($one) && isset($one['@id']) && is_string($one['@id']) && ($one['@type'] ?? []) === []
            ? ($byId[$one['@id']] ?? $one) : $one;

        return array_map(static fn (mixed $one): mixed => is_array($one) && array_is_list($one) ? array_map($lookUp, $one) : $lookUp($one), $thing);
    }

    /**
     * @param  array<int, list<DOMElement>>  $of  the properties of each thing, by the number of its element
     * @return array<string, mixed>
     */
    private static function scoped(DOMElement $scope, array $of, int $depth): array
    {
        $thing = ['@type' => self::types($scope->getAttribute('itemtype'))];

        if ($depth > 6) {
            return $thing;
        }

        foreach (array_slice($of[spl_object_id($scope)] ?? [], 0, self::MOST_PROPERTIES) as $one) {
            $value = $one->hasAttribute('itemscope') ? self::scoped($one, $of, $depth + 1) : self::valueOf($one);

            foreach (preg_split('/\s+/', trim($one->getAttribute('itemprop'))) ?: [] as $name) {
                if (! isset($thing[$name])) {
                    $thing[$name] = $value;
                } elseif ($name !== '@type') {
                    $thing[$name] = is_array($thing[$name]) && array_is_list($thing[$name]) ? [...$thing[$name], $value] : [$thing[$name], $value];
                }
            }
        }

        return $thing;
    }

    private static function valueOf(DOMElement $one): string
    {
        $from = match (true) {
            $one->hasAttribute('content') => 'content',
            in_array($one->tagName, ['a', 'link', 'area'], true) => 'href',
            in_array($one->tagName, ['img', 'source', 'video', 'audio', 'iframe', 'embed'], true) => 'src',
            in_array($one->tagName, ['data', 'meter'], true) => 'value',
            $one->tagName === 'time' && $one->hasAttribute('datetime') => 'datetime',
            default => null,
        };

        return mb_substr(trim($from === null ? $one->textContent : $one->getAttribute($from)), 0, 2_000);
    }

    /** @return list<DOMElement> */
    public static function elements(DOMXPath $page, string $path, ?DOMElement $in = null): array
    {
        $found = $page->query($path, $in ?? $page->document);

        return $found === false ? [] : array_values(array_filter(iterator_to_array($found), static fn ($one): bool => $one instanceof DOMElement));
    }

    public static function page(string $html): ?DOMXPath
    {
        $page = new DOMDocument;
        $quiet = libxml_use_internal_errors(true);
        $loaded = trim($html) !== '' && $page->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($quiet);

        return $loaded ? new DOMXPath($page) : null;
    }
}
