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
        $why = $this->exclusions->whyLeftOut($who, $item->address, $item->name) ?? (in_array((string) Address::of((string) $item->address)?->host, $list->left_out, true) ? 'left_out_domain' : null);

        if ($why !== null) {
            return $this->noAnswer($item, $who, PageRead::REFUSED, $why);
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
        $new = [];

        foreach ($answer->hits as $hit) {
            $address = Address::of($hit->address);

            if ($address !== null && ! isset($known[$address->digest()]) && $this->exclusions->whyLeftOut($who, $hit->address, $hit->title) === null) {
                $new[$address->digest()] = ['address' => $address->url, 'title' => mb_substr($hit->title, 0, 200)];
            }
        }

        [$changes, $facts, $read] = $item->now === null ? [[], [], 0] : $this->news($new, $allowance, $budget);
        $now = ['addresses' => array_slice($new + $known, 0, self::KNOWN_ADDRESSES), 'found' => count($answer->hits), 'new' => count($new), 'read' => $read];

        return $this->look($item, $list, $who, $now, $answer->state, $answer->reason, $changes, $facts);
    }

    /**
     * What a search named for the first time, as far as it could be read.
     *
     * @param  array<string, array{address: string, title: string}>  $new
     * @return array{0: list<array<string, mixed>>, 1: list<Observation>, 2: int}
     */
    private function news(array $new, WithinTheAim $allowance, RunAllowance $budget): array
    {
        /** @var list<SiteSeen> $pages */
        $pages = [];

        foreach (array_slice($new, 0, self::READ_OF_A_SEARCH) as $one) {
            $read = $this->reader->read(new PageRequest($one['address'], 'watchlist'), $allowance);
            $budget->heard($read);
            $page = $read->version === null ? null : $this->read->site([(int) $read->version->id]);
            $pages = $page === null ? $pages : [...$pages, $page];
        }

        if ($pages === []) {
            return [[], [], 0];
        }

        $titles = array_map(static fn (SiteSeen $one): string => trim((string) $one->versions[0]->title) ?: $one->host, $pages);

        return [[[
            'kind' => 'new_find', 'weight' => StrategyWatchChange::NOTABLE, 'about' => mb_substr($titles[0], 0, 300), 'now' => mb_substr((string) $pages[0]->versions[0]->page->address, 0, 500), 'how_many' => count($pages),
            'names' => $titles, 'published_on' => $pages[0]->versions[0]->published_on?->toDateString(), 'research_observation_id' => ($pages[0]->facts[0] ?? null)?->id, 'research_page_version_id' => (int) $pages[0]->versions[0]->id,
        ]], array_merge(...array_map(static fn (SiteSeen $one): array => $one->facts, $pages)), count($pages)];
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
    private function noAnswer(StrategyWatchItem $item, Knowledge $who, string $state, ?string $reason): string
    {
        $failures = $item->failures + 1;
        // Twice in a row, because a site that is being rebuilt says the same for an afternoon.
        $isGone = $state === PageRead::GONE && $item->last_state === PageRead::GONE && $failures === 2 && $item->seen_at !== null;
        $item->forceFill([
            'last_state' => $state, 'last_reason' => $reason, 'failures' => $failures, 'visits' => $item->visits + 1, 'asked_at' => now(),
            'next_at' => now()->addHours(Rhythm::hoursAfterNoAnswer($item, $state, $failures)), 'changes' => $item->changes + ($isGone ? 1 : 0),
        ])->save();

        if ($isGone) {
            $this->tell($item->seenChanges()->create([
                'legal_entity_id' => $item->legal_entity_id, 'kind' => 'gone', 'about' => $item->name, 'weight' => StrategyWatchChange::NOTABLE, 'names' => [], 'doubts' => [], 'seen_before_at' => $item->seen_at,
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
