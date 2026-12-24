<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Watching;

use App\Domain\Access\EntityClock;
use App\Domain\Research\Allowance;
use App\Domain\Research\Limits\Errand;
use App\Domain\Research\Limits\ResearchAllowances;
use App\Domain\Research\Limits\ResearchModule;
use App\Domain\Research\Limits\RunAllowance;
use App\Domain\Research\Observation;
use App\Domain\Research\PageRead;
use App\Domain\Research\PageReader;
use App\Domain\Research\PageRequest;
use App\Domain\Research\SearchAnswer;
use App\Domain\Research\SearchHit;
use App\Domain\Research\SearchRequest;
use App\Domain\Research\Way\Address;
use App\Domain\Research\WebSearch;
use App\Domain\Strategy\Center\Changes;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Discovery\AskedWord;
use App\Domain\Strategy\Discovery\Exclusions;
use App\Domain\Strategy\Discovery\QuerySanitiser;
use App\Domain\Strategy\Discovery\Question;
use App\Domain\Strategy\Discovery\SiteSeen;
use App\Domain\Strategy\Discovery\Vocabulary;
use App\Domain\Strategy\Discovery\WhatWasRead;
use App\Domain\Strategy\Discovery\WithinTheAim;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Ports\ReadsTheLaw;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategySearch;
use App\Models\StrategyWatchChange;
use App\Models\StrategyWatchItem;
use App\Models\StrategyWatchlist;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Looks at one followed thing again, writes down what changed on it, and says when it is looked at next.
 *
 * The first look only learns what is there. A page that says no, or that cannot be read, is written down as that:
 * what it was stays as it was seen on its day, and is not told as if it still held.
 */
final readonly class WatchVisits
{
    /** New addresses a search named, read in one visit. What is not read is no news yet. */
    private const READ_OF_A_SEARCH = 3;

    private const KNOWN_ADDRESSES = 400;

    /** So often a page that was named is asked for. After that it is told by the name the search gave it. */
    private const TRIES = 3;

    private const LIMITS = [Allowance::PAGES => 4, Allowance::SEARCHES => 1, Allowance::RENDERS => 2];

    public function __construct(
        private PageReader $reader,
        private WebSearch $search,
        private ReadsTheLaw $law,
        private WhatWasRead $read,
        private QuerySanitiser $words,
        private Exclusions $exclusions,
        private ResearchAllowances $allowances,
        private EvidenceDesk $evidence,
        private Changes $told,
        private EntityClock $clock,
    ) {}

    /** @return string `changed`, `same`, `first`, `no_answer`, or `held` where nothing was asked because nothing is given now */
    public function visit(StrategyWatchItem $item, Knowledge $who, ?User $askedBy = null): string
    {
        $list = $item->watchlist;

        if ($item->way === StrategyWatchItem::LAW) {
            return $this->look($item, $list, $who, WatchedValue::ofLaw($this->law->standing($who->company, (string) $item->country)), 'read', null, [], []);
        }

        $today = $this->clock->today($who->company);

        if ($list->pages_a_month !== null && $this->pagesOfTheMonth($list, $today) >= $list->pages_a_month) {
            return $this->hold($item, 'list_budget_used_up', $today->startOfMonth()->addMonth());
        }

        $budget = $this->allowances->open(Errand::for($who->company, ResearchModule::WATCHLISTS, 'look.watch.'.$list->id.'.'.$today->toDateString(), (int) $list->id, $askedBy));
        $allowance = new WithinTheAim($budget, self::LIMITS);
        $came = $item->way === StrategyWatchItem::PAGE ? $this->page($item, $list, $who, $allowance, $budget, $askedBy !== null) : $this->searchAgain($item, $list, $who, $allowance, $budget);
        $this->count($item, $allowance->taken(), $today);

        return $came;
    }

    private function page(StrategyWatchItem $item, StrategyWatchlist $list, Knowledge $who, WithinTheAim $allowance, RunAllowance $budget, bool $isAskedFor): string
    {
        $why = $this->exclusions->whyLeftOut($who, $item->address, $item->name) ?? self::whyLeftOutOf($list, (string) $item->address);

        if ($why !== null) {
            return $this->noAnswer($item, $who, PageRead::REFUSED, $why);
        }

        // Somebody may have written down since that it names one of ours or somebody we deal with.
        $why = $this->words->whyNotAddress($who, (string) $item->address);

        if ($why !== null) {
            return $this->noAnswer($item, $who, StrategySearch::WITHHELD, $why);
        }

        // A copy somebody else had read is good for half the time that lies between two visits.
        $read = $this->reader->read(new PageRequest((string) $item->address, 'watchlist', $isAskedFor ? 3_600 : min(max($item->every_hours * 1_800, 3_600), $budget->maxAge ?? PHP_INT_MAX), true), $allowance);
        $budget->heard($read);

        if (in_array($read->state, [PageRead::PAUSED, PageRead::OVER_BUDGET], true)) {
            return $this->hold($item, $read->reason ?? $read->state, $budget->usedUp()?->again);
        }

        $page = $read->version === null ? null : $this->read->site([(int) $read->version->id]);

        if ($page === null) {
            return $this->noAnswer($item, $who, $read->state, $read->reason);
        }

        $now = WatchedValue::ofPage($page, $item->only);
        $whyNot = WatchedValue::whyNotSeen($item, $now);

        if ($whyNot !== null) {
            return $this->noAnswer($item, $who, HowItStands::NOT_SHOWN, $whyNot, (int) $now['version']);
        }

        $changes = $item->now === null || $item->now['version'] === $now['version'] ? [] : PagesCompared::between($item->now, $now, (string) ($item->threshold ?? $list->threshold));

        return $this->look($item, $list, $who, $now, $read->state, $read->reason, $changes, $page->facts, $read->at);
    }

    private function searchAgain(StrategyWatchItem $item, StrategyWatchlist $list, Knowledge $who, WithinTheAim $allowance, RunAllowance $budget): string
    {
        $language = $item->language ?? 'en';
        $question = new Question([
            new AskedWord((string) $item->words, AskedWord::TYPED),
            ...$item->country === null ? [] : [new AskedWord(Vocabulary::place($item->country, $language), AskedWord::PLACE, $item->country)],
        ], in_array($item->kind, ['category', 'market', 'supplier', 'partner'], true) ? SearchRequest::PAGES : SearchRequest::NEWS, $language, $item->country);

        // Somebody may have written down since that it is a name of ours or of somebody we deal with.
        if ($this->words->whyNot($who, $question) !== null) {
            return $this->noAnswer($item, $who, StrategySearch::WITHHELD, QuerySanitiser::NOT_PUBLIC);
        }

        $answer = $this->search->find(new SearchRequest($question->words(), $language, $item->country, $question->kind, mayPay: $budget->mayPay(RunAllowance::PAID_SEARCH)), $allowance);
        $budget->heardSearch($answer);

        if (in_array($answer->state, [SearchAnswer::PAUSED, SearchAnswer::OVER_BUDGET], true)) {
            return $this->hold($item, $answer->reason ?? $answer->state, $budget->usedUp()?->again);
        }

        $item->searches()->create([
            'legal_entity_id' => $item->legal_entity_id, 'words' => $question->words(), 'origin' => array_map(static fn (AskedWord $one): array => $one->toKept(), $question->parts),
            'kind' => $question->kind, 'language' => $language, 'country' => $item->country, 'state' => $answer->state, 'reason' => $answer->reason, 'adapter' => $answer->adapter, 'asked' => $answer->asked,
            'cost' => $answer->currency === null ? null : $answer->cost, 'currency' => $answer->cost === null ? null : $answer->currency, 'asked_at' => now(),
            'hits' => array_map(static fn (SearchHit $one): array => ['address' => $one->address, 'title' => mb_substr($one->title, 0, 200)], array_slice($answer->hits, 0, 20)),
        ]);
        $this->paid($item, $answer);

        if ($answer->state !== SearchAnswer::ANSWERED) {
            return $this->noAnswer($item, $who, $answer->state, $answer->reason);
        }

        $known = $item->now['addresses'] ?? [];
        $seen = now()->format('Y-m-d H:i:s');
        // What was named before and could not be read yet comes first.
        $new = $item->now['waiting'] ?? [];

        foreach ($answer->hits as $hit) {
            $address = Address::of($hit->address);

            if ($address !== null && isset($known[$address->digest()])) {
                $known[$address->digest()]['seen'] = $seen;
            } elseif ($address !== null) {
                $new[$address->digest()] ??= ['address' => $address->url, 'title' => mb_substr($hit->title, 0, 200), 'tries' => 0];
            }
        }

        $new = array_filter($new, fn (array $one): bool => ($this->exclusions->whyLeftOut($who, $one['address'], $one['title']) ?? self::whyLeftOutOf($list, $one['address'])) === null);
        // The table keeps them in an order of its own, so those that were tried stand behind the others again.
        uasort($new, static fn (array $one, array $other): int => $one['tries'] <=> $other['tries']);
        // The first time only learns what is there.
        [$changes, $facts, $read, $waiting] = $item->now === null ? [[], [], 0, []] : $this->news($new, $allowance, $budget);
        $over = array_map(static fn (array $one): array => ['address' => $one['address'], 'title' => $one['title'], 'seen' => $seen], array_diff_key($new, $waiting));
        $now = ['addresses' => array_slice(self::seenLastFirst($over + $known), 0, self::KNOWN_ADDRESSES), 'waiting' => $waiting, 'found' => count($answer->hits), 'new' => count($new), 'read' => $read];

        return $this->look($item, $list, $who, $now, $answer->state, $waiting === [] ? $answer->reason : 'named_and_not_read', $changes, $facts);
    }

    /**
     * The addresses a followed word is known by, the one seen last first. The table that keeps them gives
     * them back in the order of their keys, which says nothing. One kept before this was noted has no time.
     *
     * @param  array<string, array{address: string, title: string, seen?: string}>  $addresses
     * @return array<string, array{address: string, title: string, seen?: string}>
     */
    public static function seenLastFirst(array $addresses): array
    {
        uasort($addresses, static fn (array $one, array $other): int => ($other['seen'] ?? '') <=> ($one['seen'] ?? ''));

        return $addresses;
    }

    /**
     * What a search named and nobody has read yet, as far as it can be read now.
     *
     * @param  array<string, array{address: string, title: string, tries: int}>  $new
     * @return array{0: list<array<string, mixed>>, 1: list<Observation>, 2: int, 3: array<string, array{address: string, title: string, tries: int}>} what is told, its facts, how many were read, and what still waits
     */
    private function news(array $new, WithinTheAim $allowance, RunAllowance $budget): array
    {
        /** @var list<SiteSeen> $pages */
        $pages = [];
        $unread = [];
        $waiting = $new;

        foreach (array_slice($new, 0, self::READ_OF_A_SEARCH) as $digest => $one) {
            $read = $this->reader->read(new PageRequest($one['address'], 'watchlist'), $allowance);
            $budget->heard($read);

            if (in_array($read->state, [PageRead::PAUSED, PageRead::OVER_BUDGET], true)) {
                break;
            }

            $page = $read->version === null ? null : $this->read->site([(int) $read->version->id]);
            $pages = $page === null ? $pages : [...$pages, $page];

            if ($page === null && $one['tries'] + 1 < self::TRIES) {
                // Behind the others, so that one that never answers does not stand in their way.
                unset($waiting[$digest]);
                $waiting[$digest] = [...$one, 'tries' => $one['tries'] + 1];

                continue;
            }

            unset($waiting[$digest]);
            $unread = $page === null ? [...$unread, $one] : $unread;
        }

        $named = $unread === [] ? [] : [[
            'kind' => 'new_find', 'weight' => StrategyWatchChange::MINOR, 'about' => mb_substr($unread[0]['title'], 0, 300), 'now' => mb_substr($unread[0]['address'], 0, 500), 'how_many' => count($unread),
            'names' => array_column($unread, 'title'),
        ]];

        if ($pages === []) {
            return [$named, [], 0, $waiting];
        }

        $titles = array_map(static fn (SiteSeen $one): string => trim((string) $one->versions[0]->title) ?: $one->host, $pages);

        return [[...$named, [
            'kind' => 'new_find', 'weight' => StrategyWatchChange::NOTABLE, 'about' => mb_substr($titles[0], 0, 300), 'now' => mb_substr((string) $pages[0]->versions[0]->page->address, 0, 500), 'how_many' => count($pages),
            'names' => $titles, 'published_on' => $pages[0]->versions[0]->published_on?->toDateString(), 'research_observation_id' => ($pages[0]->facts[0] ?? null)?->id, 'research_page_version_id' => (int) $pages[0]->versions[0]->id,
        ]], array_merge(...array_map(static fn (SiteSeen $one): array => $one->facts, $pages)), count($pages), $waiting];
    }

    /** What the list itself leaves out, and what stands below it. */
    private static function whyLeftOutOf(StrategyWatchlist $list, string $address): ?string
    {
        $host = (string) Address::of($address)?->host;

        return array_any($list->left_out, static fn (string $one): bool => $host === $one || str_ends_with($host, '.'.$one)) ? 'left_out_domain' : null;
    }

    /**
     * It was seen. Keep what it is, what changed, and when to look again.
     *
     * @param  array<string, mixed>  $now
     * @param  list<array<string, mixed>>  $changes
     * @param  list<Observation>  $facts
     */
    private function look(StrategyWatchItem $item, StrategyWatchlist $list, Knowledge $who, array $now, string $state, ?string $reason, array $changes, array $facts, ?CarbonImmutable $at = null): string
    {
        if ($item->way === StrategyWatchItem::LAW && $item->now !== null && $item->now['state'].implode($item->now['references']) !== $now['state'].implode($now['references'])) {
            $changes = [['kind' => 'law', 'weight' => $item->now['state'] === $now['state'] ? StrategyWatchChange::NOTABLE : StrategyWatchChange::MAJOR, 'before' => $item->now['state'], 'now' => $now['state'], 'place' => $item->country]];
        }

        $isFirst = $item->now === null;
        $every = $isFirst ? $item->every_hours : Rhythm::after($item, $changes !== [], $item->priority ?? $list->priority);
        $kept = DB::transaction(function () use ($item, $now, $state, $reason, $changes, $every, $at): array {
            $seenBefore = $item->seen_at;
            $item->forceFill([
                'now' => $now, 'before' => $changes === [] ? $item->before : $item->now, 'last_state' => $state, 'last_reason' => $reason, 'failures' => 0, 'visits' => $item->visits + 1,
                'changes' => $item->changes + count($changes), 'asked_at' => now(), 'seen_at' => $at ?? now(), 'changed_at' => $changes === [] ? $item->changed_at : now(),
                'research_page_version_id' => $now['version'] ?? null, 'every_hours' => $every, 'next_at' => now()->addHours($every),
            ])->save();

            return array_map(static fn (array $one): StrategyWatchChange => $item->seenChanges()->create([
                ...['names' => [], 'doubts' => [], 'research_page_version_id' => $now['version'] ?? null], ...$one,
                'legal_entity_id' => $item->legal_entity_id, 'seen_before_at' => $seenBefore, 'observed_at' => $at ?? now(), 'needs' => $item->needs,
            ]), $changes);
        });

        foreach ($kept as $one) {
            $this->tell($one, $item, $who, $facts, $every);
        }

        return $isFirst ? 'first' : ($kept === [] ? 'same' : 'changed');
    }

    /** @param  list<Observation>  $facts */
    private function tell(StrategyWatchChange $change, StrategyWatchItem $item, Knowledge $who, array $facts, int $every): void
    {
        foreach ($facts as $one) {
            if ($one->id === $change->research_observation_id) {
                $this->evidence->attach($change, $this->evidence->keep($who->company, EvidenceDraft::ofObservation(
                    $one, ChangeInASentence::seen($one), freshUntil: $this->clock->today($who->company)->addHours($every * 2)->toDateString(),
                    limitations: array_map(static fn (string $doubt): Said => Said::of('strategy_look.doubts.'.$doubt), $one->doubts),
                )), EvidenceKind::SUPPORTS);
            }
        }

        if ($item->way !== StrategyWatchItem::LAW) {
            $this->told->tell($who->company, new Change(
                Change::PUBLIC, $change->observed_at, $change->research_observation_id === null ? $change->getTable() : 'research_observations',
                $change->research_observation_id ?? (int) $change->id, ['change:'.$change->kind, 'watched:'.$item->kind, ...$item->strategy_party_id === null ? [] : ['party:'.$item->strategy_party_id]],
            ));
        }
    }

    /** Somebody was asked and there is no answer. It is never taken for a sign that nothing is there. */
    private function noAnswer(StrategyWatchItem $item, Knowledge $who, string $state, ?string $reason, ?int $version = null): string
    {
        $failures = $item->failures + 1;
        $lost = match (true) {
            $item->seen_at === null => null,
            // Twice in a row, because a site that is being rebuilt says the same for an afternoon.
            $state === PageRead::GONE && $item->last_state === PageRead::GONE => 'gone',
            $state === HowItStands::NOT_SHOWN => 'item_not_shown',
            default => null,
        };
        // Once, until it has been seen again.
        $isTold = $lost !== null && ! $item->seenChanges()->where('kind', $lost)->where('observed_at', '>', $item->seen_at)->exists();
        $item->forceFill([
            'last_state' => $state, 'last_reason' => $reason, 'failures' => $failures, 'visits' => $item->visits + 1, 'asked_at' => now(),
            'next_at' => now()->addHours(Rhythm::hoursAfterNoAnswer($item, $state, $failures)), 'changes' => $item->changes + ($isTold ? 1 : 0),
        ])->save();

        if ($isTold) {
            $this->tell($item->seenChanges()->create([
                'legal_entity_id' => $item->legal_entity_id, 'kind' => $lost, 'about' => $item->name, 'weight' => StrategyWatchChange::NOTABLE, 'names' => [], 'doubts' => [], 'seen_before_at' => $item->seen_at, 'research_page_version_id' => $version,
                'observed_at' => now(), 'needs' => $item->needs,
            ]), $item, $who, [], $item->every_hours);
        }

        return 'no_answer';
    }

    /** Nothing is given for it now. Nobody was asked, so it is no failure of the page. */
    private function hold(StrategyWatchItem $item, string $why, ?CarbonImmutable $again): string
    {
        $item->forceFill(['last_state' => 'held', 'last_reason' => mb_substr($why, 0, 64), 'next_at' => $again?->utc() ?? now()->addHours(3)])->save();

        return 'held';
    }

    /** @param  array<string, int>  $taken */
    private function count(StrategyWatchItem $item, array $taken, CarbonImmutable $today): void
    {
        $cost = $item->cost;
        $month = $today->format('Y-m');

        foreach (['pages' => Allowance::PAGES, 'searches' => Allowance::SEARCHES, 'renders' => Allowance::RENDERS] as $what => $unit) {
            $cost[$what] = ($cost[$what] ?? 0) + ($taken[$unit] ?? 0);
        }

        $cost['month_pages'] = ($cost['month'] ?? null) === $month ? ($cost['month_pages'] ?? 0) + ($taken[Allowance::PAGES] ?? 0) : ($taken[Allowance::PAGES] ?? 0);
        $cost['month'] = $month;
        $item->update(['cost' => $cost]);
    }

    private function paid(StrategyWatchItem $item, SearchAnswer $answer): void
    {
        if ($answer->cost !== null && $answer->currency !== null) {
            $cost = $item->cost;
            $cost['paid'][$answer->currency] = (string) BigDecimal::of($cost['paid'][$answer->currency] ?? '0')->plus($answer->cost);
            $item->cost = $cost;
        }
    }

    private function pagesOfTheMonth(StrategyWatchlist $list, CarbonImmutable $today): int
    {
        return (int) $list->items()->whateverItNeeds()->where('cost->month', $today->format('Y-m'))->sum(DB::raw("(cost->>'month_pages')::int"));
    }
}
