<?php

declare(strict_types=1);

namespace App\Domain\Research\Search;

use App\Domain\Research\Allowance;
use App\Domain\Research\PageRead;
use App\Domain\Research\PageReader;
use App\Domain\Research\PageRequest;
use App\Domain\Research\SearchAnswer;
use App\Domain\Research\SearchHit;
use App\Domain\Research\SearchRequest;
use App\Domain\Research\Way\Address;
use App\Models\ResearchAdapter;
use App\Models\ResearchPageVersion;

/**
 * Looks through the addresses a company already has: its own sites, and those it entered.
 *
 * They come with the question and are written down nowhere here, because whose they are is that company's.
 */
final class NamedAddresses implements FindsPages
{
    private const MOST = 10;

    private const MAX_AGE = 86_400;

    public function __construct(private readonly AdapterDesk $desk, private readonly PageReader $reader) {}

    public function key(): string
    {
        return ResearchAdapter::NAMED;
    }

    public function provider(): ?string
    {
        return null;
    }

    public function finds(string $kind): bool
    {
        return true;
    }

    public function whyNot(?Allowance $for = null): ?string
    {
        return $this->desk->of($this->key())->is_on ? null : SearchWhy::TURNED_OFF;
    }

    public function price(): int
    {
        return 0;
    }

    public function tokens(): int
    {
        return 0;
    }

    public function find(SearchRequest $request, Allowance $allowance): SearchAnswer
    {
        $words = Words::of($request->words);
        $hits = [];
        $anyRead = false;
        $why = SearchWhy::NO_ADDRESSES;

        foreach (array_slice($request->within, 0, self::MOST) as $address) {
            $read = $this->reader->read(new PageRequest($address, 'search', self::MAX_AGE), $allowance);
            $why = $read->reason ?? $why;

            if ($read->version !== null) {
                $anyRead = true;
                $hits = [...$hits, ...self::on($read->version, $read->page->address ?? $address, $words)];
            }

            if ($read->state === PageRead::OVER_BUDGET) {
                break;
            }
        }

        if (! $anyRead) {
            return new SearchAnswer($request->within === [] ? SearchAnswer::NO_PROVIDER : SearchAnswer::FAILED, adapter: $this->key(), reason: $why);
        }

        $this->desk->wentWell($this->key());
        usort($hits, static fn (array $a, array $b): int => $b[0] <=> $a[0]);

        return new SearchAnswer(SearchAnswer::ANSWERED, array_column(array_slice($hits, 0, $request->most), 1), $this->key());
    }

    /** @return list<array{float, SearchHit}> the page itself where it speaks of it, and where it leads */
    private static function on(ResearchPageVersion $version, string $address, Words $words): array
    {
        $share = $words->in($version->title, $version->wording);
        $hits = $share > 0 ? [[$share, new SearchHit($address, (string) $version->title, '')]] : [];

        foreach ((array) $version->links as $link) {
            $share = $words->in($link['text'] ?? null, Address::of($link['to'])?->path);

            if ($share > 0 && in_array($link['rel'] ?? null, ['page', 'entry'], true)) {
                $hits[] = [$share, new SearchHit($link['to'], (string) ($link['text'] ?? ''), (string) $version->title)];
            }
        }

        return $hits;
    }
}
