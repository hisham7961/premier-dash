<?php

declare(strict_types=1);

namespace App\Domain\Research\Search;

use App\Domain\Research\Allowance;
use App\Domain\Research\Extraction\Extracted;
use App\Domain\Research\PageRead;
use App\Domain\Research\PageReader;
use App\Domain\Research\PageRequest;
use App\Domain\Research\Reading\KindOfFile;
use App\Domain\Research\Reading\PassingLook;
use App\Domain\Research\SearchAnswer;
use App\Domain\Research\SearchHit;
use App\Domain\Research\SearchRequest;
use App\Domain\Research\Way\Address;
use App\Domain\Research\Why;
use App\Models\ResearchAdapter;
use App\Models\ResearchList;
use Illuminate\Database\Eloquent\Collection;

/**
 * The free search: feeds, site maps, official lists, and searches that a site offers openly.
 *
 * Only lists somebody entered for the installation are looked through. Pages that were read for one company
 * are not, although they are shared: a hit among them would tell another company that somebody reads there.
 */
final class PublicLists implements FindsPages
{
    /** A list is read again after this many seconds. Between two searches it is looked through as it is kept. */
    private const MAX_AGE = 21_600;

    private const MOST_LISTS = 12;

    /** What a list has to be to be one. Of a page of links any page will do. */
    private const KIND_OF_FILE = [ResearchList::FEED => KindOfFile::FEED, ResearchList::SITE_MAP => KindOfFile::SITE_MAP];

    public function __construct(
        private readonly AdapterDesk $desk,
        private readonly PageReader $reader,
        private readonly PassingLook $look,
    ) {}

    public function key(): string
    {
        return ResearchAdapter::LISTS;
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
        return match (true) {
            ! $this->desk->of($this->key())->is_on => SearchWhy::TURNED_OFF,
            ResearchList::query()->where('is_on', true)->doesntExist() => SearchWhy::NO_LISTS,
            default => null,
        };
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
        $why = null;

        foreach ($this->listsFor($request) as $list) {
            [$found, $no] = $list->kind === ResearchList::OPEN_SEARCH
                ? $this->asked($list, $request, $allowance) : $this->lookedThrough($list, $words, $allowance);
            $list->update(['state' => $no[0] ?? PageRead::READ, 'reason' => $no[1] ?? null, ...($no === null ? ['read_at' => now()] : [])]);
            $anyRead = $anyRead || $no === null;
            $why = $no[1] ?? $why;
            $hits = [...$hits, ...$found];

            if (($no[0] ?? null) === PageRead::OVER_BUDGET) {
                break;
            }
        }

        if (! $anyRead) {
            $why === null || $this->desk->wentWrong($this->key(), $why);

            return new SearchAnswer($why === null ? SearchAnswer::NO_PROVIDER : SearchAnswer::FAILED, adapter: $this->key(), reason: $why ?? SearchWhy::NO_LIST_FOR_THIS);
        }

        $this->desk->wentWell($this->key());
        usort($hits, static fn (array $a, array $b): int => [$b[0], $b[1]] <=> [$a[0], $a[1]]);

        return new SearchAnswer(SearchAnswer::ANSWERED, array_column(array_slice($hits, 0, $request->most), 2), $this->key());
    }

    /** @return Collection<int, ResearchList> */
    private function listsFor(SearchRequest $request): Collection
    {
        return ResearchList::query()->where('is_on', true)->where('finds', $request->kind)
            ->when($request->language !== '', static fn ($lists) => $lists->where(static fn ($query) => $query->whereNull('language')->orWhere('language', $request->language)))
            ->where(static fn ($query) => $query->whereNull('country')->orWhere('country', $request->country))
            ->orderByRaw('country is null, language is null')->orderBy('id')->limit(self::MOST_LISTS)->get();
    }

    /** @return array{list<array{float, string, SearchHit}>, array{string, ?string}|null} */
    private function lookedThrough(ResearchList $list, Words $words, Allowance $allowance): array
    {
        $read = $this->reader->read(new PageRequest($list->address, 'search', self::MAX_AGE), $allowance);

        // A list that could not be read just now is looked through as it was last seen.
        $version = $read->version ?? ($read->state === PageRead::PAUSED ? $read->previous : null);

        if ($version === null) {
            return [[], [$read->state, $read->reason]];
        }

        // A site that answers with its front page, or with a word of regret, has not given its list.
        if ($version->kind !== (self::KIND_OF_FILE[$list->kind] ?? $version->kind)) {
            return [[], [PageRead::FAILED, Why::NOT_WHAT_IT_SAYS]];
        }

        $hits = [];

        foreach ((array) $version->links as $link) {
            $share = $words->in($link['text'] ?? null, Address::of($link['to'])?->path);

            if ($share > 0 && in_array($link['rel'] ?? null, ['page', 'entry'], true)) {
                $hits[] = [$share, (string) ($link['on'] ?? ''), new SearchHit($link['to'], (string) ($link['text'] ?? ''), $list->name)];
            }
        }

        return [$hits, null];
    }

    /** @return array{list<array{float, string, SearchHit}>, array{string, ?string}|null} */
    private function asked(ResearchList $list, SearchRequest $request, Allowance $allowance): array
    {
        $address = Address::of(strtr($list->address, [
            '{words}' => rawurlencode($request->words), '{language}' => $request->language, '{country}' => strtolower((string) $request->country),
        ]));
        $read = $address === null ? [PageRead::REFUSED, SearchWhy::LIST_ADDRESS] : $this->look->at($address, $allowance);

        if ($read instanceof Extracted && $read->kind !== KindOfFile::FEED) {
            $read = $read->needsAScript ? [PageRead::NEEDS_A_BROWSER, Why::A_SCRIPT] : [PageRead::FAILED, Why::NOT_WHAT_IT_SAYS];
        }

        // Its own search has weighed the words already, so what it gives back counts as it stands.
        return is_array($read) ? [[], $read] : [array_values(array_map(
            static fn (array $link): array => [1.0, (string) ($link['on'] ?? ''), new SearchHit($link['to'], (string) ($link['text'] ?? ''), $list->name)],
            array_filter($read->links, static fn (array $link): bool => $link['rel'] === 'entry'),
        )), null];
    }
}
