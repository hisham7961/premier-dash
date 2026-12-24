<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Research\Limits\RunAllowance;
use App\Domain\Research\PageRead;
use App\Domain\Research\PageReader;
use App\Domain\Research\PageRequest;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\StrategyParty;
use App\Models\StrategyRivalPage;
use Carbon\CarbonImmutable;

/** Looks at the public pages of a competitor again, within an allowance, and finds the pages of its articles. */
final readonly class RivalReader
{
    /** What a page is likely to be, by its address. */
    private const BY_ADDRESS = [
        'plans' => '#/(?:pricing|plans?|subscriptions?|packages?|الباقات|الاسعار|الأسعار)(?:[/?.-]|$)#iu',
        'offers' => '#/(?:sales?|offers?|deals?|promotions?|clearance|عروض|تخفيضات)(?:[/?.-]|$)#iu',
        'product' => '#/(?:products?|p|dp|items?|منتج|منتجات)/[^/]+#iu',
        'catalogue' => '#/(?:shop|store|collections?|categor(?:y|ies)|catalogue?|products?|المتجر|تصنيف|قسم)(?:[/?]|$)#iu',
        'news' => '#/(?:news|blog|press|announcements?|releases?|changelog|اخبار|أخبار|مدونة)(?:[/?.-]|$)#iu',
    ];

    private const PURPOSE = 'rivals';

    public function __construct(private PageReader $pages, private RivalBook $book, private RivalReading $reading) {}

    /**
     * @param  int  $maxAge  how old a kept copy may be, in seconds
     * @param  CarbonImmutable|null  $notSince  only pages nobody has tried since then
     * @return array{read: int, unchanged: int, not_read: int, changes: list<int>, found: int, is_over: bool}
     */
    public function look(Knowledge $who, StrategyParty $party, RunAllowance $allowance, int $maxAge = 86_400, Turn|\DateTimeInterface|null $until = null, ?CarbonImmutable $notSince = null, int $most = RivalBook::MOST_PAGES): array
    {
        $told = ['read' => 0, 'unchanged' => 0, 'not_read' => 0, 'changes' => [], 'found' => 0, 'is_over' => false];
        $seen = [];

        // One at a time, because a page may lead to others that are read in the same round.
        while (count($seen) < $most && ($page = $this->next($party, $notSince, $seen)) !== null) {
            $seen[] = (int) $page->id;

            if (Turn::isOver($until)) {
                $told['is_over'] = true;
                break;
            }

            $read = $this->pages->read(new PageRequest($page->address, self::PURPOSE, $maxAge, mayRender: true), $allowance);
            $allowance->heard($read);

            // Out of allowance, nothing was tried, and the page keeps its place in the queue.
            if ($read->state === PageRead::OVER_BUDGET || $read->state === PageRead::PAUSED) {
                $told['is_over'] = true;
                break;
            }

            $told['changes'] = [...$told['changes'], ...$this->take($who, $party, $page, $read)];
            $told[match (true) {
                ! $read->hasAPage() => 'not_read', $read->state === PageRead::READ => 'read', default => 'unchanged'
            }]++;

            if ($read->hasAPage() && in_array($page->kind, ['site', 'catalogue', 'offers'], true)) {
                $told['found'] += $this->find($who, $party, $page, $read);
            }
        }

        return $told;
    }

    /** What one page, read by whomever, says of the competitor. @return list<int> the numbers of the changes */
    public function take(Knowledge $who, StrategyParty $party, StrategyRivalPage $page, PageRead $read): array
    {
        $page->update([
            'state' => $read->state, 'reason' => $read->reason, 'tried_at' => now(), 'research_page_id' => $read->page?->id ?? $page->research_page_id,
            ...$read->hasAPage() ? ['read_at' => $read->at] : [],
        ]);
        $changes = match (true) {
            $read->hasAPage() => $this->reading->take($who, $party, $page, $read->version, CarbonImmutable::instance($read->page->read_at ?? $read->at)),
            $read->state === PageRead::GONE => $this->reading->pageIsGone($who, $party, $page),
            default => [],
        };

        return array_map(static fn ($one): int => (int) $one->id, $changes);
    }

    public static function kindOf(string $address): ?string
    {
        foreach (self::BY_ADDRESS as $kind => $way) {
            if (preg_match($way, rawurldecode((string) parse_url($address, PHP_URL_PATH))) === 1) {
                return $kind;
            }
        }

        return null;
    }

    /** The pages of articles, plans and offers it links to are looked at from the next time on. */
    /** @param  list<int>  $seen */
    private function next(StrategyParty $party, ?CarbonImmutable $notSince, array $seen): ?StrategyRivalPage
    {
        return StrategyRivalPage::query()->whateverItNeeds()->where('strategy_party_id', $party->id)->where('is_followed', true)->whereKeyNot($seen)
            ->when($notSince !== null, static fn ($some) => $some->where(static fn ($any) => $any->whereNull('tried_at')->orWhere('tried_at', '<', $notSince)))
            ->orderByRaw('tried_at nulls first')->orderBy('id')->first();
    }

    private function find(Knowledge $who, StrategyParty $party, StrategyRivalPage $page, PageRead $read): int
    {
        $found = 0;

        foreach (array_slice((array) $read->version->links, 0, 400) as $link) {
            $address = is_array($link) ? ($link['to'] ?? null) : $link;
            $kind = is_string($address) && RivalBook::isTheirs($party, $address) ? self::kindOf($address) : null;

            // One more page of a catalogue leads to a hundred others, so a catalogue is followed one step.
            if ($kind === null || ($kind === 'catalogue' && $page->kind !== 'site')) {
                continue;
            }

            $followed = $this->book->follow($who, $party, $address, $kind, StrategyRivalPage::SITE);

            if ($followed === null) {
                break;
            }

            $found += $followed->wasRecentlyCreated ? 1 : 0;
        }

        return $found;
    }
}
