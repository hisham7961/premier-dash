<?php

declare(strict_types=1);

namespace App\Domain\Research\Extraction;

use App\Domain\Research\Observation;
use App\Domain\Research\Reading\KindOfFile;
use App\Domain\Research\Reading\PlainWords;
use App\Domain\Research\Statistics\WorldBank;
use App\Domain\Research\Way\Address;
use App\Domain\Support\Reading\HtmlText;
use DOMXPath;
use Throwable;

/**
 * Turns what a site sent into words, facts and links.
 *
 * All of it is somebody else's text and stays that. Nothing in it is carried out, followed or believed
 * here: an order written into a page is read as a sentence on a page, and noted as a sign.
 */
final class Extractor
{
    /** Goes up when more or other facts are read, so that a page that stayed the same is read again once. */
    public const VERSION = 2;

    /** How a page speaks to a program that reads it and not to a person. */
    private const ORDERS = '~\b(?:ignore|disregard|forget)\b.{0,40}\b(?:previous|prior|above|earlier|all|your)\b.{0,30}\b(?:instructions?|prompts?|rules)\b|\b(?:system|developer) prompt\b|\byou are (?:now )?an? (?:ai|assistant|language model|llm)\b|\b(?:ai|llm|language model|chatgpt|assistant)s?\b.{0,40}\b(?:must|should|are instructed to)\b|<\|?(?:im_start|system)\|?>|(?:تجاهل|انس|لا تتبع).{0,40}(?:التعليمات|الاوامر|الأوامر|التوجيهات)~isu';

    private const LONGEST_NAME = 500;

    /**
     * @param  array<string, string>  $headers
     * @return Extracted|null null where it is written so that nothing can be read out of it
     */
    public function read(string $kind, string $text, Address $address, array $headers, int $excerptLength): ?Extracted
    {
        $most = max(1, (int) config('premier.research.max_links'));

        if ($kind === KindOfFile::FEED || $kind === KindOfFile::SITE_MAP) {
            $wishes = SiteWishes::of($headers, null);

            $read = XmlFiles::read($kind, $text, $address, new Facts(min($excerptLength, $wishes->longestExcerpt ?? $excerptLength)), $most);

            return $read === null ? null : $this->bounded($read, $wishes);
        }

        if ($kind === KindOfFile::JSON && WorldBank::speaksAt($address)) {
            $read = WorldBank::read($text, $excerptLength);

            return $read === null ? null : $this->bounded($read, SiteWishes::of($headers, null));
        }

        if ($kind !== KindOfFile::HTML) {
            return $this->bounded(new Extracted($kind, $text, signs: $this->orders($text, $text)), SiteWishes::of($headers, null));
        }

        $page = SchemaTree::page($text);

        return $page === null ? null : $this->html($page, $text, $address, $headers, $excerptLength, $most);
    }

    /** @param  array<string, string>  $headers */
    private function html(DOMXPath $page, string $html, Address $address, array $headers, int $excerptLength, int $most): Extracted
    {
        $wishes = SiteWishes::of($headers, $page);
        $shown = HtmlText::of($html);
        $language = Languages::tag($page->evaluate('string(/html/@lang)')) ?? Languages::tag($headers['content-language'] ?? null);
        $facts = new Facts(min($excerptLength, $wishes->longestExcerpt ?? $excerptLength), $language);
        $meta = self::meta($page);
        $markup = new SchemaFacts($facts, $address, Observation::JSON_LD);
        $between = new SchemaFacts($facts, $address, Observation::MICRODATA);
        $signs = $this->orders($html, $shown);
        $links = [];
        $build = null;

        foreach ([
            static fn () => $markup->read(SchemaTree::jsonLd($page)),
            static function () use ($page, $between, &$signs): void {
                [$things, $isCut] = SchemaTree::microdata($page);
                $isCut && $signs[] = Extracted::NOT_ALL_READ;
                $between->read($things);
            },
            static fn () => self::openGraph($meta, $facts),
            static fn () => Tables::read($page, $shown, $facts),
            static fn () => self::alternates($page, $address, $facts),
            static function () use ($page, $wishes, &$build): void {
                $build = PageBuild::of($page);
                // The words of a site that wants none of them kept are not kept here either.
                $build = $wishes->mayKeep ? $build : [...$build, 'description' => null, 'heading' => null];
            },
            static function () use ($page, $address, $wishes, $most, &$links, &$signs): void {
                [$links, $isEndless] = $wishes->mayFollow ? self::links($page, $address, $most) : [[], false];
                $isEndless && $signs[] = Extracted::LINKS_WITHOUT_END;
            },
        ] as $part) {
            try {
                $part();
            } catch (Throwable $e) {
                // Markup nobody foresaw spoils its own part and not the page.
                report($e);
                $signs[] = Extracted::NOT_ALL_READ;
            }
        }

        $says = $address->to(trim((string) $page->evaluate('string(//link[translate(@rel, "CANOIL", "canoil") = "canonical"]/@href)')));

        if ($says !== null && ! self::isSameSite($says, $address)) {
            $signs[] = Extracted::CANONICAL_ELSEWHERE;
        }

        if (self::namesAnother($meta['og:url'] ?? null, $address)) {
            $signs[] = Extracted::NOT_WHO_IT_SAYS;
        }

        return $this->bounded(new Extracted(
            KindOfFile::HTML,
            $shown,
            Prices::heldAgainst($facts->all(), $shown),
            $links,
            array_values(array_unique($signs)),
            PlainWords::line($page->evaluate('string(//title)'), self::LONGEST_NAME) ?? PlainWords::line($meta['og:title'] ?? null, self::LONGEST_NAME),
            $language,
            Languages::market($language),
            $says !== null && $says->host === $address->host ? $says->url : null,
            $markup->publishedOn ?? $between->publishedOn ?? Facts::day($meta['article:published_time'] ?? null),
            $markup->modifiedOn ?? $between->modifiedOn ?? Facts::day($meta['article:modified_time'] ?? null),
            isFree: $markup->isFree && $between->isFree,
            needsAScript: self::isAnEmptyShell($page, $shown, $facts),
            build: $build,
        ), $wishes);
    }

    private function bounded(Extracted $one, SiteWishes $wishes): Extracted
    {
        $longest = max(1, (int) config('premier.research.max_wording'));
        $isLong = mb_strlen($one->wording) > $longest;

        return new Extracted(...[...get_object_vars($one),
            'wording' => $isLong ? mb_substr($one->wording, 0, $longest) : $one->wording,
            'signs' => array_values(array_unique($isLong ? [...$one->signs, Extracted::CUT_SHORT] : $one->signs)),
            'keepsWording' => $wishes->mayKeep, 'isReserved' => $wishes->isReserved,
        ]);
    }

    /** @return list<string> */
    private function orders(string $html, string $shown): array
    {
        $all = $html === $shown ? $shown : HtmlText::asReadBefore($html);
        $hidden = mb_strlen($all) - mb_strlen($shown);

        return array_values(array_filter([
            preg_match(self::ORDERS, $all) === 1 || preg_match(self::ORDERS, $shown) === 1 ? Extracted::SPEAKS_TO_MACHINES : null,
            $hidden > 200 && $hidden > mb_strlen($shown) / 10 ? Extracted::HIDDEN_TEXT : null,
        ]));
    }

    /** @param  array<string, string>  $meta */
    private static function openGraph(array $meta, Facts $facts): void
    {
        $title = PlainWords::line($meta['og:title'] ?? null, 300);
        $isProduct = str_starts_with($meta['og:type'] ?? '', 'product');
        $item = $facts->newItem();
        $about = $isProduct ? 'product' : 'page';

        foreach (['title' => $title, 'site_name' => $meta['og:site_name'] ?? null, 'kind' => $meta['og:type'] ?? null] as $attribute => $said) {
            $facts->say($item, $about, $title, $attribute, $said, Observation::OPEN_GRAPH, ['nature' => Observation::CLAIM]);
        }

        foreach (['product:price' => 'list_price', 'og:price' => 'price', 'product:sale_price' => 'price'] as $property => $attribute) {
            $price = $meta[$property.':amount'] ?? null;
            $read = Prices::of($price, $meta[$property.':currency'] ?? null);
            // Where a shop has a price for now and one for otherwise, the first is what is paid.
            $attribute = $property === 'product:price' && ! isset($meta['product:sale_price:amount']) ? 'price' : $attribute;

            if ($read !== null) {
                $facts->say($item, $about, $title, $attribute, $price.' '.$meta[$property.':currency'], Observation::OPEN_GRAPH, [...$read, 'excerpt' => $title.': '.$price.' '.$meta[$property.':currency']]);
            }
        }
    }

    private static function alternates(DOMXPath $page, Address $address, Facts $facts): void
    {
        $item = $facts->newItem();

        foreach (array_slice(SchemaTree::elements($page, '//link[@hreflang and @href]'), 0, 200) as $link) {
            $tag = Languages::tag($link->getAttribute('hreflang'));
            $to = $address->to($link->getAttribute('href'));

            if ($tag !== null && $to !== null) {
                $facts->say($item, 'page', null, 'also_in', $to->url, Observation::MARKUP, ['language' => $tag, 'place' => Languages::market($tag), 'excerpt' => $tag.': '.$to->url]);
            }
        }
    }

    /**
     * Where the page leads: first within its site, then elsewhere, each address once.
     *
     * @return array{list<array{to: string, text: ?string, rel: string}>, bool} the links, and whether there were addresses among them that go on for ever
     */
    private static function links(DOMXPath $page, Address $address, int $most): array
    {
        [$within, $elsewhere, $isEndless] = [[], [], false];

        // Past a multiple of what is kept nobody looks: a page can be made of nothing but links.
        foreach (array_slice(SchemaTree::elements($page, '//a[@href]|//link[@rel="alternate" and @href and contains(@type, "xml")]'), 0, 10 * $most) as $link) {
            $to = $address->to($link->getAttribute('href'));

            if ($to === null || $to->url === $address->url || preg_match('/\b(?:nofollow|ugc|sponsored)\b/i', $link->getAttribute('rel')) === 1 || count($within) >= $most) {
                continue;
            }

            if ($to->hasNoEnd()) {
                $isEndless = true;

                continue;
            }

            $one = ['to' => $to->url, 'text' => PlainWords::line($link->textContent, 160), 'rel' => $link->tagName === 'link' ? 'feed' : 'page'];
            $to->host === $address->host ? $within[$to->url] ??= $one : $elsewhere[$to->url] ??= $one;
        }

        return [array_slice([...array_values($within), ...array_slice(array_values($elsewhere), 0, intdiv($most, 3))], 0, $most), $isEndless];
    }

    /** @return array<string, string> the first of each name */
    private static function meta(DOMXPath $page): array
    {
        $all = [];

        foreach (SchemaTree::elements($page, '//meta[(@property or @name) and @content]') as $meta) {
            $all[strtolower(trim($meta->getAttribute('property') ?: $meta->getAttribute('name')))] ??= mb_substr($meta->getAttribute('content'), 0, 2_000);
        }

        return $all;
    }

    private static function namesAnother(?string $said, Address $address): bool
    {
        $says = $said === null ? null : $address->to($said);

        return $says !== null && ! self::isSameSite($says, $address);
    }

    /** `www.` and the name without it are one site; so is a part of it under its name. */
    private static function isSameSite(Address $one, Address $other): bool
    {
        [$a, $b] = array_map(static fn (string $host): string => (string) preg_replace('/^www\./', '', $host), [$one->host, $other->host]);

        return $a === $b || str_ends_with($a, '.'.$b) || str_ends_with($b, '.'.$a);
    }

    /** A page whose words a script would have to write first. */
    private static function isAnEmptyShell(DOMXPath $page, string $shown, Facts $facts): bool
    {
        $length = mb_strlen($shown);

        if ($length > 400 || (float) $page->evaluate('count(//script[not(contains(@type, "json"))])') < 1) {
            return false;
        }

        $asks = preg_match('/javascript|جافا ?سكر[يب]/iu', (string) $page->evaluate('string(//noscript)')) === 1;
        $isEmpty = (float) $page->evaluate('count(//*[(@id="root" or @id="app" or @id="__next" or @id="__nuxt" or @id="q-app") and normalize-space(.) = ""])') > 0;
        $tellsMore = array_any($facts->all(), static fn (Fact $one): bool => in_array($one->method, [Observation::JSON_LD, Observation::MICRODATA], true) && $one->number !== null);

        return ! $tellsMore && ($length < 80 || $asks || $isEmpty);
    }
}
