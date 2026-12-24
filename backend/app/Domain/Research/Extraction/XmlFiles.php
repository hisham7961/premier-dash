<?php

declare(strict_types=1);

namespace App\Domain\Research\Extraction;

use App\Domain\Research\Observation;
use App\Domain\Research\Reading\KindOfFile;
use App\Domain\Research\Reading\PlainWords;
use App\Domain\Research\Way\Address;
use DOMDocument;
use DOMElement;
use DOMXPath;

/** Feeds and site maps: what is new on a site and which pages it has, as the site publishes it for programs. */
final class XmlFiles
{
    private const MOST_ENTRIES = 200;

    /** @param  int  $mostLinks  how many addresses of a site map are kept */
    public static function read(string $kind, string $xml, Address $address, Facts $facts, int $mostLinks): ?Extracted
    {
        $page = self::page($xml);

        if ($page === null) {
            return null;
        }

        return $kind === KindOfFile::SITE_MAP ? self::siteMap($page, $address, $facts, $mostLinks) : self::feed($page, $address, $facts);
    }

    private static function siteMap(DOMXPath $page, Address $address, Facts $facts, int $mostLinks): Extracted
    {
        $all = SchemaTree::elements($page, '/*/*[local-name() = "url" or local-name() = "sitemap"]');
        $links = [];
        $signs = [];

        foreach ($all as $one) {
            $to = $address->to((string) self::child($one, 'loc'));
            $isMap = $one->localName === 'sitemap';

            if ($to === null || $to->hasNoEnd()) {
                continue;
            }

            // A site map speaks for its own site, and says so where it leads to another host of it.
            if ($to->host !== $address->host) {
                ($isMap || $to->isOfOneSiteWith($address)) && $signs[] = Extracted::LISTED_ELSEWHERE;
            } elseif (isset($links[$to->url]) || count($links) < $mostLinks) {
                $links[$to->url] = ['to' => $to->url, 'text' => null, 'rel' => $isMap ? 'site_map' : 'page', 'on' => Facts::day(self::child($one, 'lastmod'))];
            } else {
                $signs[] = Extracted::CUT_SHORT;
            }
        }

        $facts->say($facts->newItem(), 'site', $address->host, 'addresses_listed', null, Observation::SITE_MAP, ['number' => (string) count($all), 'nature' => Observation::MEASUREMENT]);

        return new Extracted(KindOfFile::SITE_MAP, implode("\n", array_keys($links)), $facts->all(), array_values($links), array_values(array_unique($signs)));
    }

    private static function feed(DOMXPath $page, Address $address, Facts $facts): Extracted
    {
        $top = SchemaTree::elements($page, '/*/*[local-name() = "channel"]')[0] ?? SchemaTree::elements($page, '/*')[0];
        $title = PlainWords::line(self::child($top, 'title'), 500);
        // Only where a feed has them. Entries inside entries would have each read the whole rest again.
        $all = SchemaTree::elements($page, '/*/*[local-name() = "item" or local-name() = "entry"]|/*/*[local-name() = "channel"]/*[local-name() = "item"]');
        $links = [];
        $lines = [(string) $title];
        $newest = null;

        foreach (array_slice($all, 0, self::MOST_ENTRIES) as $entry) {
            $name = PlainWords::line(self::child($entry, 'title'), 300);
            $day = Facts::day(self::child($entry, 'pubDate') ?? self::child($entry, 'published') ?? self::child($entry, 'date'));
            // An old entry with a corrected word is no news of today.
            $edited = Facts::day(self::child($entry, 'updated') ?? self::child($entry, 'modified'));
            $to = $address->to(self::linkOf($page, $entry));
            $about = self::child($entry, 'videoId') === null ? 'entry' : 'video';
            $item = $facts->newItem();
            $more = ['publishedOn' => $day, 'excerpt' => $name];
            $facts->say($item, $about, $name, 'title', $name, Observation::FEED, $more);
            $facts->say($item, $about, $name, 'published', $day, Observation::FEED, $more);
            // Beside a day of its own it says little: a film is "updated" with every view.
            $facts->say($item, $about, $name, 'modified', $day === null ? $edited : null, Observation::FEED, $more);
            $facts->say($item, $about, $name, 'address', $to?->url, Observation::FEED, $more);
            $views = SchemaTree::elements($page, './*[local-name() = "group"]/*[local-name() = "community"]/*[local-name() = "statistics" and @views]', $entry)[0] ?? null;
            $facts->say($item, $about, $name, 'views', null, Observation::FEED, [...$more, 'number' => Facts::count($views?->getAttribute('views')), 'nature' => Observation::MEASUREMENT]);
            $lines[] = trim($day.' '.$name);
            $newest = max($newest, $day, $edited);

            if ($to !== null) {
                $links[$to->url] = ['to' => $to->url, 'text' => $name === null ? null : mb_substr($name, 0, 160), 'rel' => 'entry', 'on' => $day ?? $edited];
            }
        }

        $language = Languages::tag(self::child($top, 'language') ?? $top->getAttribute('xml:lang'));

        return new Extracted(KindOfFile::FEED, implode("\n", array_filter($lines)), $facts->all(), array_values($links),
            count($all) > self::MOST_ENTRIES ? [Extracted::CUT_SHORT] : [], $title, $language, Languages::market($language), modifiedOn: $newest);
    }

    private static function linkOf(DOMXPath $page, DOMElement $entry): string
    {
        $named = SchemaTree::elements($page, './*[local-name() = "link" and @href and (not(@rel) or @rel = "alternate")]', $entry)[0] ?? null;

        return $named?->getAttribute('href') ?? (string) self::child($entry, 'link');
    }

    private static function child(DOMElement $of, string $name): ?string
    {
        foreach ($of->childNodes as $one) {
            if ($one instanceof DOMElement && $one->localName === $name && trim($one->textContent) !== '') {
                return trim($one->textContent);
            }
        }

        return null;
    }

    /** Without what a file could make grow, or have fetched from somewhere: it may define no words of its own. */
    private static function page(string $xml): ?DOMXPath
    {
        if (preg_match('/<!(?:ENTITY|DOCTYPE[^>]*\[)/i', $xml) === 1) {
            return null;
        }

        $page = new DOMDocument;
        $quiet = libxml_use_internal_errors(true);
        // What arrived has already been read as UTF-8, whatever its first line still says.
        $loaded = $page->loadXML((string) preg_replace('/^\s*<\?xml[^>]*\?>/', '<?xml version="1.0" encoding="UTF-8"?>', $xml), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($quiet);

        return $loaded && $page->documentElement !== null ? new DOMXPath($page) : null;
    }
}
