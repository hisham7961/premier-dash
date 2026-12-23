<?php

declare(strict_types=1);

namespace App\Domain\Legal\Fetch\Search;

use App\Models\LegalAuthority;
use App\Models\LegalSourceFind;

/**
 * What is kept of an answer, and what is thrown away and counted.
 *
 * Only an address the search itself returned is kept. A model writes addresses from memory as readily as
 * it copies them, and one of those looks exactly like the other. So its words are looked at second: they
 * name a page that is among those returned, or they are dropped.
 */
final readonly class KeptPages
{
    /** Nobody goes through more than this, and what a search returns further down is rarely the law. */
    public const AT_MOST = 20;

    /** The model wrote it and the search did not return it. */
    public const ONLY_IN_ITS_WORDS = 'only_in_its_words';

    public const NOT_AN_ADDRESS = 'not_an_address';

    public const ONLY_FORWARDS = 'only_forwards';

    public const BEYOND_THE_FIRST = 'beyond_the_first';

    /** Kinds a page on the web can be. The others say how a text reached this register. */
    public const KINDS_OF_A_PAGE = ['official_website', 'tax_authority', 'ministry', 'official_gazette', 'legal_pdf', 'other_official'];

    /**
     * @param  list<array<string, string|null>>  $finds  as the table takes them
     * @param  array<string, int>  $leftOut  how many, by why
     */
    private function __construct(public array $finds, public array $leftOut) {}

    public static function of(PagesFound $answer): self
    {
        $leftOut = [];
        $pages = [];

        foreach ($answer->pages as $page) {
            $address = WebAddress::kept($page['address']);
            $why = match (true) {
                WebAddress::onlyForwards($page['address']) => self::ONLY_FORWARDS,
                $address === null => self::NOT_AN_ADDRESS,
                ! isset($pages[WebAddress::sameAs($address)]) && count($pages) === self::AT_MOST => self::BEYOND_THE_FIRST,
                default => null,
            };

            if ($why !== null) {
                $leftOut[$why] = ($leftOut[$why] ?? 0) + 1;

                continue;
            }

            $pages[WebAddress::sameAs($address)] ??= [
                'what' => LegalSourceFind::SOURCE, 'address' => $address, 'host' => WebAddress::host($address),
                'title' => self::words($page['title'], 500), 'name' => null, 'name_ar' => null, 'kind' => null,
            ];
        }

        $bodies = [];

        foreach ($answer->said as $line) {
            $name = self::words($line['name'], 255);
            $named = ['name' => $name, 'name_ar' => self::words($line['name_ar'], 255)];
            $same = WebAddress::sameAs($line['address']);

            if ($line['what'] === LegalSourceFind::SOURCE && $same !== null && isset($pages[$same])) {
                $pages[$same] = [...$pages[$same], ...$named, 'kind' => in_array($line['kind'], self::KINDS_OF_A_PAGE, true) ? $line['kind'] : null];

                continue;
            }

            // A body is known by its site, so any page of that site the search returned stands for it.
            $on = $line['what'] === LegalSourceFind::AUTHORITY && $name !== null ? self::pageOn(WebAddress::host($line['address']), $pages) : null;

            if ($on === null) {
                $leftOut[self::ONLY_IN_ITS_WORDS] = ($leftOut[self::ONLY_IN_ITS_WORDS] ?? 0) + 1;

                continue;
            }

            $bodies[mb_strtolower($name)] ??= [
                ...$on, ...$named, 'what' => LegalSourceFind::AUTHORITY,
                'kind' => in_array($line['kind'], LegalAuthority::KINDS, true) ? $line['kind'] : 'other',
            ];
        }

        // What the model could say something of comes first. The rest is what the search gave beside it.
        $pages = array_values($pages);
        usort($pages, static fn (array $a, array $b): int => ($a['name'] === null) <=> ($b['name'] === null));

        return new self([...$pages, ...array_values($bodies)], $leftOut);
    }

    /**
     * The page nearest to the front door of a site, among those returned.
     *
     * @param  array<string, array<string, string|null>>  $pages
     * @return array<string, string|null>|null
     */
    private static function pageOn(?string $host, array $pages): ?array
    {
        $there = array_filter($pages, static fn (array $page): bool => $host !== null && $page['host'] === $host);
        usort($there, static fn (array $a, array $b): int => strlen((string) $a['address']) <=> strlen((string) $b['address']));

        return $there[0] ?? null;
    }

    /** A line of plain words, or null where there are none. */
    private static function words(?string $said, int $longest): ?string
    {
        $words = trim((string) preg_replace('/[\p{C}\s]+/u', ' ', strip_tags((string) $said)));

        return $words === '' ? null : mb_substr($words, 0, $longest);
    }
}
