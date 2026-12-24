<?php

declare(strict_types=1);

namespace App\Domain\Research\Reading;

use App\Domain\Research\Allowance;
use App\Domain\Research\Extraction\Extracted;
use App\Domain\Research\LinkRule;
use App\Domain\Research\NamedLinks;
use App\Domain\Research\PageRead;
use App\Domain\Research\PageReader;
use App\Domain\Research\PageRequest;
use App\Domain\Research\Rules\HostRules;
use App\Domain\Research\Rules\RobotsDesk;
use App\Domain\Research\SiteReader;
use App\Domain\Research\Way\Address;
use App\Domain\Research\Why;
use App\Models\ResearchPageVersion;
use InvalidArgumentException;

/**
 * Reads on inside one site: first what its site maps and feeds name, newest first, then what the pages link
 * to, one step deeper at a time.
 *
 * Only addresses the site itself gave are asked for, only on the same host, only where the rule names them,
 * and each once, whatever name it goes by. Every page is read by {@see PageReader}, so nothing here can
 * reach further than a page asked for by hand.
 */
final class SiteFollower implements SiteReader
{
    /** Site maps and feeds looked into for one walk. A shop can have thousands of them. */
    private const MOST_LISTS = 5;

    /** Signs of a list that was opened and does not give everything it names. */
    private const NOT_WHOLE = [Extracted::CUT_SHORT, Extracted::LISTED_ELSEWHERE, Extracted::NOT_ALL_READ, Extracted::STILL_LOADING];

    /** What says no for the whole host or the whole piece of work, so that asking on is pointless. */
    private const ENDS_THE_WALK = [Why::TURNED_OFF, Why::ALL_PAUSED, Why::HOST_PAUSED, Why::HOST_RESTS, Why::HOST_WAITS, Why::HOST_DAY, Why::ROBOTS_UNREADABLE, Why::EXCLUDED, Why::TOO_OFTEN, Why::GUARDED];

    public function __construct(
        private readonly PageReader $reader,
        private readonly HostRules $rules,
        private readonly RobotsDesk $robots,
    ) {}

    public function follow(ResearchPageVersion $from, LinkRule $rule, Allowance $allowance): array
    {
        $home = Address::of((string) $from->page()->value('address'));

        if ($home === null || $rule->patterns === []) {
            return [];
        }

        $patterns = array_map(self::pattern(...), $rule->patterns);
        $seen = [$home->digest() => true];
        $read = [];
        $level = [...$this->listed($from, $home, $rule, $allowance)->links, ...self::linksOf($from, ['page', 'entry'])];

        for ($depth = 1; $depth <= $rule->depth && $level !== []; $depth++) {
            $next = [];

            foreach ($level as $link) {
                $to = Address::of($link['to']);

                if ($to === null || $to->host !== $home->host || isset($seen[$to->digest()]) || $to->hasNoEnd()
                    || ! array_any($patterns, static fn (string $one): bool => preg_match($one, $to->path) === 1)) {
                    continue;
                }

                if (count($read) >= $rule->most) {
                    return $read;
                }

                $seen[$to->digest()] = true;
                $one = $this->reader->read(new PageRequest($to->url, $rule->purpose, $rule->maxAge, $rule->mayRender, against: $rule->against), $allowance);
                $read[] = $one;

                if ($one->state === PageRead::OVER_BUDGET || in_array($one->reason, self::ENDS_THE_WALK, true)) {
                    return $read;
                }

                if ($one->version !== null) {
                    // One page under two addresses is one page.
                    foreach ([$one->page?->address, $one->page?->canonical_address] as $also) {
                        $also = $also === null ? null : Address::of($also);
                        $also !== null && $seen[$also->digest()] = true;
                    }

                    $next = [...$next, ...self::linksOf($one->version, ['page', 'entry'])];
                }
            }

            $level = $next;
        }

        return $read;
    }

    public function named(ResearchPageVersion $from, LinkRule $rule, Allowance $allowance): NamedLinks
    {
        $home = Address::of((string) $from->page()->value('address'));

        if ($home === null) {
            return new NamedLinks([], false);
        }

        $listed = $this->listed($from, $home, $rule, $allowance);
        $links = [...$listed->links, ...self::linksOf($from, ['page', 'entry'])];

        return new NamedLinks(array_values(array_filter($links, static fn (array $one): bool => Address::of($one['to'])?->host === $home->host)), $listed->isWhole);
    }

    /** What the site's own lists name, the newest first. */
    private function listed(ResearchPageVersion $from, Address $home, LinkRule $rule, Allowance $allowance): NamedLinks
    {
        $lists = [
            ...array_map(static fn (string $one): array => ['to' => $one], $this->robots->kept($this->rules->of($home->host))->siteMaps ?? []),
            ...self::linksOf($from, ['site_map', 'feed']),
        ];
        $found = [];
        $seen = [];
        $isWhole = true;

        while ($lists !== []) {
            $address = $home->to(array_shift($lists)['to']);

            // One this reader does not open, because it stands on another host, was not read.
            if ($address === null || $address->host !== $home->host) {
                $isWhole = false;

                continue;
            }

            if (isset($seen[$address->digest()])) {
                continue;
            }

            if (count($seen) >= self::MOST_LISTS) {
                $isWhole = false;

                break;
            }

            $seen[$address->digest()] = true;
            $version = $this->reader->read(new PageRequest($address->url, $rule->purpose, $rule->maxAge, against: $rule->against), $allowance)->version;

            if ($version === null) {
                $isWhole = false;
            } else {
                $entries = self::linksOf($version, ['page', 'entry']);
                $isWhole = $isWhole && array_intersect((array) $version->signs, self::NOT_WHOLE) === []
                    && ! array_any($entries, static fn (array $one): bool => ($to = Address::of($one['to'])) !== null && $to->host !== $home->host && $to->isOfOneSiteWith($home));
                $found = [...$found, ...$entries];
                $lists = [...$lists, ...self::newestFirst(self::linksOf($version, ['site_map']))];
            }
        }

        return new NamedLinks(self::newestFirst($found), $isWhole);
    }

    /**
     * @param  list<string>  $kinds
     * @return list<array{to: string, on?: ?string}>
     */
    private static function linksOf(ResearchPageVersion $version, array $kinds): array
    {
        return array_values(array_filter((array) $version->links, static fn (array $one): bool => in_array($one['rel'] ?? null, $kinds, true)));
    }

    /**
     * @param  list<array{to: string, on?: ?string}>  $links
     * @return list<array{to: string, on?: ?string}>
     */
    private static function newestFirst(array $links): array
    {
        usort($links, static fn (array $a, array $b): int => ($b['on'] ?? '') <=> ($a['on'] ?? ''));

        return $links;
    }

    private static function pattern(string $written): string
    {
        $pattern = '~'.str_replace('~', '\~', $written).'~iu';

        return @preg_match($pattern, '') === false ? throw new InvalidArgumentException('A pattern for links is no regular expression.') : $pattern;
    }
}
