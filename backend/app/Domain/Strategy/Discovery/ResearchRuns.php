<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Discovery;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Research\Allowance;
use App\Domain\Research\Limits\Errand;
use App\Domain\Research\Limits\ResearchAllowances;
use App\Domain\Research\Limits\ResearchModule;
use App\Domain\Research\Limits\RunAllowance;
use App\Domain\Research\Limits\UsedUp;
use App\Domain\Research\LinkRule;
use App\Domain\Research\PageRead;
use App\Domain\Research\PageReader;
use App\Domain\Research\PageRequest;
use App\Domain\Research\SearchAnswer;
use App\Domain\Research\SearchHit;
use App\Domain\Research\SearchRequest;
use App\Domain\Research\SiteReader;
use App\Domain\Research\Way\Address;
use App\Domain\Research\WebSearch;
use App\Domain\Strategy\Center\WhoAsked;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Parties\PartyRole;
use App\Domain\Strategy\Parties\PublicPlace;
use App\Domain\Strategy\Profile\Gap;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Watching\Watchlists;
use App\Models\ResearchPageVersion;
use App\Models\StrategyFind;
use App\Models\StrategyResearchRun;
use App\Models\StrategyResearchStep;
use App\Models\StrategySearch;
use App\Models\User;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Research for one company, from the question to what was found.
 *
 * A run is a row with its steps: searches to ask and sites to read. Each step is taken once, and taking it a second
 * time after a crash writes the same rows. It stops by itself when its time is over, when its aim has what it asked
 * for, or when the budget has no more, and goes on later from where it stopped.
 */
final readonly class ResearchRuns
{
    /** A step that was begun this long ago is no longer being worked on. */
    private const CUT_OFF_MINUTES = 16;

    private const MOST_TAKES = 3;

    /** What was read in the last week is good enough to find somebody. */
    private const MAX_AGE = 604_800;

    /** Pages of a site beside the one that was found. */
    private const OF_ONE_SITE = 3;

    /** Where a site says who it is, what it sells and where. */
    private const TELLS_WHO = [
        '#^/(?:(?:en|ar)(?:[-_][a-z]{2})?/?)?$#i', '#/(?:about|who-we-are|company|contact|stores?|branches)#i',
        '#/(?:products?|shop|catalog(?:ue)?|collections?|brands?|services?|pricing|plans?|wholesale|distribut)#i',
    ];

    public function __construct(
        private ResearchPlanner $planner,
        private QuerySanitiser $words,
        private Exclusions $exclusions,
        private WebSearch $search,
        private PageReader $reader,
        private SiteReader $sites,
        private ResearchAllowances $allowances,
        private WhatWasRead $read,
        private FindsDesk $finds,
        private Watchlists $lists,
        private EntityClock $clock,
        private AuditLogger $audit,
    ) {}

    /**
     * Write down what is to be asked and read. The same aim on the same day is the same run.
     *
     * @return array{0: StrategyResearchRun|null, 1: list<string>, 2: ResearchPlan} the run, what stands in the way, and the plan
     */
    public function start(Knowledge $who, Aim $aim, ?User $by): array
    {
        $plan = $this->planner->plan($who, $aim);

        if (! $plan->mayBegin()) {
            return [null, $plan->problems, $plan];
        }

        $run = DB::transaction(function () use ($who, $aim, $by, $plan): StrategyResearchRun {
            $run = StrategyResearchRun::query()->whateverItNeeds()->createOrFirst([
                'legal_entity_id' => $who->company->id, 'aim_digest' => $aim->digest(), 'asked_on' => $this->clock->today($who->company)->toDateString(),
            ], [
                'profile_version_id' => $who->versionId, 'kind' => $aim->kind, 'aim' => $aim->toKept(), 'state' => StrategyResearchRun::WAITING, 'is_exploratory' => $plan->isExploratory(),
                'gaps' => array_map(static fn (Gap $one): array => ['section' => $one->section, 'kind' => $one->kind], $plan->readiness->gaps),
                'limits' => $aim->limits, 'asked_by' => $by?->id,
            ]);

            if (! $run->wasRecentlyCreated) {
                return $run;
            }

            foreach ($plan->seeds as $address) {
                $this->toRead($run, $address);
            }

            foreach ($plan->questions as $one) {
                $search = $run->searches()->create([
                    'legal_entity_id' => $run->legal_entity_id, 'words' => $one->words(), 'origin' => array_map(static fn (AskedWord $part): array => $part->toKept(), $one->parts),
                    'kind' => $one->kind, 'language' => $one->language, 'country' => $one->country, 'state' => StrategySearch::WAITING,
                ]);
                $this->step($run, ['kind' => StrategyResearchStep::SEARCH, 'strategy_search_id' => $search->id, 'digest' => hash('sha256', 'search '.$search->id)]);
            }

            $this->audit->log('strategy.research.started', $run, ['kind' => $run->kind, 'searches' => count($plan->questions), 'addresses' => count($plan->seeds)], actor: $by);

            return $run->refresh();
        });

        return [$run, [], $plan];
    }

    /** Take step after step until the run is over, its time is up or nothing more is given. */
    public function carryOn(StrategyResearchRun $run, Knowledge $who, Turn|\DateTimeInterface $until): StrategyResearchRun
    {
        $lock = self::lock($run);

        if (! $lock->get()) {
            return $run->refresh();
        }

        try {
            return $this->work($run, $who, $until);
        } finally {
            $lock->release();
        }
    }

    private function work(StrategyResearchRun $run, Knowledge $who, Turn|\DateTimeInterface $until): StrategyResearchRun
    {
        $asked = [$run->asked_by === null ? null : (int) $run->asked_by, (int) $run->legal_entity_id];

        if (! WhoAsked::stands(...$asked)) {
            StrategyResearchRun::query()->whateverItNeeds()->whereKey($run->id)->whereIn('state', StrategyResearchRun::OPEN)
                ->update(['state' => StrategyResearchRun::STOPPED, 'reason' => 'asked_by_nobody_who_may', 'ended_at' => now(), 'again_at' => null]);

            return $run->refresh();
        }

        // Work that may not look outside leaves it as it is, for whoever may.
        if (! WhoAsked::stillMay(...$asked)) {
            return $run;
        }

        // It is asked in the same statement whether it is still open: somebody may have stopped it a moment ago.
        $isOpen = StrategyResearchRun::query()->whateverItNeeds()->whereKey($run->id)->whereIn('state', StrategyResearchRun::OPEN)
            ->update(['state' => StrategyResearchRun::RUNNING, 'reason' => null, 'again_at' => null, 'started_at' => $run->started_at ?? now()]) === 1;
        $run->refresh();

        if (! $isOpen) {
            return $run;
        }

        $budget = $this->allowances->open(Errand::for($who->company, ResearchModule::DISCOVERY, 'look.run.'.$run->id, askedBy: $run->askedBy));
        $allowance = new WithinTheAim($budget, $run->limits, $run->taken);
        $before = $run->taken;

        while (! Turn::isOver($until) && ($step = $this->next($run)) !== null) {
            if ($run->refresh()->state === StrategyResearchRun::STOPPED) {
                $step->update(['state' => StrategyResearchStep::WAITING]);

                return $run;
            }

            $isDone = $step->kind === StrategyResearchStep::SEARCH ? $this->ask($run, $step, $who, $allowance, $budget) : $this->look($run, $step, $who, $allowance, $budget);
            $before = $this->count($run, $before, $allowance->taken());

            if (! $isDone) {
                return $this->rest($run, $step, $budget->usedUp());
            }
        }

        if ($this->isOver($run)) {
            return $this->finish($run, $who);
        }

        return $run->refresh();
    }

    public function isBeingWorkedOn(StrategyResearchRun $run): bool
    {
        $lock = self::lock($run);

        return ! $lock->get() || ! $lock->release();
    }

    /** One worker at a time, or each would take the whole of what the run may take. The lock of one that was killed ends by itself. */
    private static function lock(StrategyResearchRun $run): Lock
    {
        return Cache::lock('strategy.look.run.'.$run->id, self::CUT_OFF_MINUTES * 60);
    }

    /**
     * Add what was taken since the last time to what the run says.
     *
     * @param  array<string, int>  $before
     * @param  array<string, int>  $now
     * @return array<string, int>
     */
    private function count(StrategyResearchRun $run, array $before, array $now): array
    {
        DB::transaction(static function () use ($run, $before, $now): void {
            $held = StrategyResearchRun::query()->whateverItNeeds()->lockForUpdate()->findOrFail($run->id);
            $taken = $held->taken;

            foreach ($now as $unit => $amount) {
                $taken[$unit] = ($taken[$unit] ?? 0) + $amount - ($before[$unit] ?? 0);
            }

            $held->update(['taken' => $taken]);
        });

        return $now;
    }

    public function stop(StrategyResearchRun $run, User $by): bool
    {
        $isStopped = StrategyResearchRun::query()->whereKey($run->id)->whereIn('state', StrategyResearchRun::OPEN)
            ->update(['state' => StrategyResearchRun::STOPPED, 'reason' => 'stopped_by_a_person', 'stopped_by' => $by->id, 'ended_at' => now(), 'again_at' => null]) === 1;

        if ($isStopped) {
            $this->audit->log('strategy.research.stopped', $run->refresh(), actor: $by);
        }

        return $isStopped;
    }

    /**
     * Do not wait for the hour it was put off to, or ask again what nobody had answered. What was done stays done.
     *
     * @return bool whether there is anything left to do, and nobody at it
     */
    public function again(StrategyResearchRun $run, User $by): bool
    {
        return DB::transaction(function () use ($run, $by): bool {
            $held = StrategyResearchRun::query()->lockForUpdate()->findOrFail($run->id);

            if ($held->state === StrategyResearchRun::STOPPED || $this->isBeingWorkedOn($held)) {
                return false;
            }

            if (! in_array($held->state, StrategyResearchRun::OPEN, true)) {
                $unanswered = $held->steps()->where('state', StrategyResearchStep::NOT_DONE)->whereIn('came_to', [SearchAnswer::NO_PROVIDER, SearchAnswer::FAILED])->get();
                $held->searches()->whereKey($unanswered->pluck('strategy_search_id')->filter()->all())->update(['state' => StrategySearch::WAITING, 'reason' => null]);
                $held->steps()->whereKey($unanswered->modelKeys())->update(['state' => StrategyResearchStep::WAITING, 'came_to' => null, 'reason' => null, 'done_at' => null, 'takes' => 0]);

                if ($unanswered->isEmpty()) {
                    return false;
                }
            }

            // It is done for whoever set it going last, and their right is the one it rests on.
            $held->update(['state' => StrategyResearchRun::WAITING, 'reason' => null, 'again_at' => null, 'ended_at' => null, 'asked_by' => $by->id]);
            $this->audit->log('strategy.research.again', $held, actor: $by);
            $run->refresh();

            return true;
        });
    }

    /** For a run whose worker was killed. What it had done stays. */
    public function wasCutOff(StrategyResearchRun $run): void
    {
        StrategyResearchRun::query()->whateverItNeeds()->whereKey($run->id)->where('state', StrategyResearchRun::RUNNING)
            ->update(['state' => StrategyResearchRun::PAUSED, 'reason' => 'cut_off', 'again_at' => now()->addMinutes(self::CUT_OFF_MINUTES)]);
    }

    private function next(StrategyResearchRun $run): ?StrategyResearchStep
    {
        return DB::transaction(function () use ($run): ?StrategyResearchStep {
            $run->steps()->where('state', StrategyResearchStep::RUNNING)->where('taken_at', '<', now()->subMinutes(self::CUT_OFF_MINUTES))->where('takes', '>=', self::MOST_TAKES)
                ->update(['state' => StrategyResearchStep::NOT_DONE, 'reason' => 'cut_off', 'done_at' => now()]);
            $step = $run->steps()->where(static fn ($open) => $open->where('state', StrategyResearchStep::WAITING)
                ->orWhere(static fn ($left) => $left->where('state', StrategyResearchStep::RUNNING)->where('taken_at', '<', now()->subMinutes(self::CUT_OFF_MINUTES))))
                // Whatever is known by its address first, and then one search after the other with what it led to.
                ->orderByRaw("case when kind = 'read' then 0 else 1 end")->orderBy('position')->lock('for update skip locked')->first();
            $step?->update(['state' => StrategyResearchStep::RUNNING, 'taken_at' => now(), 'takes' => $step->takes + 1]);

            return $step;
        });
    }

    /** @return bool whether the step is over. If not, nothing more is given now */
    private function ask(StrategyResearchRun $run, StrategyResearchStep $step, Knowledge $who, WithinTheAim $allowance, RunAllowance $budget): bool
    {
        $search = $step->search;
        $question = new Question(array_map(AskedWord::fromKept(...), $search->origin), $search->kind, $search->language, $search->country);

        // What was public when it was planned may not be public now.
        if ($this->words->whyNot($who, $question) !== null) {
            $search->forceFill(['state' => StrategySearch::WITHHELD, 'reason' => QuerySanitiser::NOT_PUBLIC, 'words' => null, 'origin' => []])->save();

            return $this->over($step, false, reason: QuerySanitiser::NOT_PUBLIC);
        }

        if (! $allowance->hasLeft(Allowance::PAGES)) {
            $search->update(['state' => StrategySearch::NOT_ASKED, 'reason' => 'nothing_left_to_read_with']);

            return $this->over($step, false, reason: 'nothing_left_to_read_with');
        }

        $seeds = array_values(array_filter($run->aim['seeds'] ?? [], fn (string $one): bool => $this->words->whyNotAddress($who, $one) === null));
        $answer = $this->search->find(new SearchRequest($question->words(), $search->language, $search->country, $search->kind, within: $seeds, mayPay: $budget->mayPay(RunAllowance::PAID_SEARCH)), $allowance);
        $budget->heardSearch($answer);

        if ($answer->state === SearchAnswer::PAUSED || ($answer->state === SearchAnswer::OVER_BUDGET && $budget->isOver())) {
            return false;
        }

        $search->forceFill([
            'state' => $answer->state, 'reason' => $answer->reason ?? ($answer->state === SearchAnswer::OVER_BUDGET ? $allowance->why() : null), 'adapter' => $answer->adapter, 'asked' => $answer->asked,
            'cost' => $answer->cost !== null && $answer->currency !== null ? $answer->cost : null, 'currency' => $answer->cost !== null ? $answer->currency : null, 'asked_at' => now(),
            'hits' => array_map(static fn (SearchHit $one): array => ['address' => $one->address, 'title' => mb_substr($one->title, 0, 200)], array_slice($answer->hits, 0, 20)),
        ])->save();
        $new = 0;

        foreach ($answer->hits as $hit) {
            $new += $this->isWorthReading($run, $who, $hit) && $this->toRead($run, $hit->address) ? 1 : 0;
        }

        return $this->over($step, $answer->state === SearchAnswer::ANSWERED, $answer->state, $answer->reason, told: ['hits' => count($answer->hits), 'to_read' => $new]);
    }

    /** @return bool as above */
    private function look(StrategyResearchRun $run, StrategyResearchStep $step, Knowledge $who, WithinTheAim $allowance, RunAllowance $budget): bool
    {
        // An address somebody typed is asked about again, like the words of a search. One that was found is public.
        $isTyped = array_any($run->aim['seeds'] ?? [], static fn (string $one): bool => Address::of($one)?->url === $step->address);
        $why = $this->exclusions->whyLeftOut($who, $step->address) ?? ($isTyped ? $this->words->whyNotAddress($who, (string) $step->address) : null);

        if ($why !== null) {
            return $this->over($step, false, reason: $why);
        }

        $read = $this->reader->read(new PageRequest((string) $step->address, 'discovery', $budget->maxAge ?? self::MAX_AGE, $allowance->hasLeft(Allowance::RENDERS)), $allowance);
        $budget->heard($read);

        if (in_array($read->state, [PageRead::PAUSED, PageRead::OVER_BUDGET], true) && ($budget->isOver() || $read->reason === UsedUp::PAUSED || $read->reason === 'research_is_off')) {
            return false;
        }

        if ($read->version === null) {
            return $this->over($step, false, $read->state, $read->reason);
        }

        $versions = [$read->version];

        foreach ($this->isASiteToWalk($run, $step) ? $this->sites->follow($read->version, new LinkRule(self::TELLS_WHO, 'discovery', most: self::OF_ONE_SITE, maxAge: $budget->maxAge ?? self::MAX_AGE), $allowance) : [] as $more) {
            $budget->heard($more);
            $versions = [...$versions, ...$more->version === null ? [] : [$more->version]];
        }

        $ids = array_values(array_unique(array_map(static fn (ResearchPageVersion $one): int => (int) $one->id, $versions)));
        $site = $this->read->site($ids);
        $came = $site === null ? ['finds' => [], 'left_out' => null] : $this->finds->take($run, $who, $site);

        return $this->over($step, true, $read->state, $came['left_out'], $ids, ['finds' => count($came['finds']), 'pages' => count($ids)]);
    }

    /**
     * @param  list<int>  $versions
     * @param  array<string, int>  $told
     */
    private function over(StrategyResearchStep $step, bool $isDone, ?string $cameTo = null, ?string $reason = null, array $versions = [], array $told = []): bool
    {
        $step->update([
            'state' => $isDone ? StrategyResearchStep::DONE : StrategyResearchStep::NOT_DONE, 'came_to' => $cameTo, 'reason' => $reason, 'versions' => $versions, 'told' => $told, 'done_at' => now(),
        ]);

        return true;
    }

    /** Nothing more is given for now. The step waits, and the run says until when. */
    private function rest(StrategyResearchRun $run, StrategyResearchStep $step, ?UsedUp $no): StrategyResearchRun
    {
        $step->update(['state' => StrategyResearchStep::WAITING, 'takes' => max(0, $step->takes - 1)]);
        // Somebody may have stopped it while the step was on its way, and then it stays stopped.
        StrategyResearchRun::query()->whateverItNeeds()->whereKey($run->id)->whereIn('state', StrategyResearchRun::OPEN)->update([
            'state' => StrategyResearchRun::PAUSED, 'reason' => match ($no?->code) {
                null => 'research_is_paused',
                UsedUp::LIMIT => 'budget_used_up',
                default => $no->code,
            },
            // Without a day of its own it is asked again tomorrow, and nobody is troubled in between.
            'again_at' => $no?->again?->utc() ?? now()->addHours($no === null || $no->code === UsedUp::PAUSED ? 1 : 12),
        ]);

        return $run->refresh();
    }

    private function isOver(StrategyResearchRun $run): bool
    {
        return ! $run->steps()->whereIn('state', [StrategyResearchStep::WAITING, StrategyResearchStep::RUNNING])->exists();
    }

    private function finish(StrategyResearchRun $run, Knowledge $who): StrategyResearchRun
    {
        if ($run->kind === AimKind::MARKET) {
            $this->finds->markets($run, $who);
        }

        foreach ($run->finds()->whateverItNeeds()->where('strength', StrategyFind::STRONG)->with('party')->get() as $find) {
            if (in_array($find->decision(), [StrategyFind::SUGGESTED, StrategyFind::CONFIRMED], true)) {
                $this->lists->suggest($who, $find, $this->pricesOn($find));
            }
        }

        $answered = $run->searches()->where('state', SearchAnswer::ANSWERED)->exists();
        $read = $run->steps()->where('kind', StrategyResearchStep::READ)->where('state', StrategyResearchStep::DONE)->exists();
        StrategyResearchRun::query()->whateverItNeeds()->whereKey($run->id)->whereIn('state', StrategyResearchRun::OPEN)->update($answered || $read
            ? ['state' => StrategyResearchRun::FINISHED, 'reason' => null, 'ended_at' => now()]
            // Nobody answered and nothing was read. That is no finding that there is nothing.
            : ['state' => StrategyResearchRun::FAILED, 'reason' => $run->searches()->exists() && ! $run->searches()->where('state', '!=', SearchAnswer::NO_PROVIDER)->exists() ? 'nobody_to_search_with' : 'nothing_could_be_read', 'ended_at' => now()]);

        return $run->refresh();
    }

    /** @return list<array{address: string, name: string}> what was seen with a price on the pages of somebody who competes */
    private function pricesOn(StrategyFind $find): array
    {
        $priced = [];

        foreach ($find->kind !== PartyRole::COMPETITOR ? [] : $this->read->site($find->versions)->facts ?? [] as $one) {
            if ($one->kind === 'price' && $one->thing === 'product' && $one->isSure()) {
                $priced[$one->about] ??= ['version' => $one->versionId, 'name' => mb_substr($one->about, 0, 300)];
            }
        }

        $addresses = WhatWasRead::addresses(array_column($priced, 'version'));

        return array_values(array_map(static fn (array $one): array => ['address' => $addresses[$one['version']], 'name' => $one['name']], $priced));
    }

    /** A site is read once in a run, and one a person decided against is not read again to be found again. */
    private function isWorthReading(StrategyResearchRun $run, Knowledge $who, SearchHit $hit): bool
    {
        $place = PublicPlace::of($hit->address);

        if ($place === null || $this->exclusions->whyLeftOut($who, $hit->address, $hit->title) !== null) {
            return false;
        }

        if ($run->steps()->where('kind', StrategyResearchStep::READ)->count() >= ($run->limits['sites'] ?? Aim::USUAL['sites'])) {
            return false;
        }

        $isParty = AimKind::role($run->kind) !== null;

        if ($isParty && $place->ownDomain() !== null && $run->steps()->where('kind', StrategyResearchStep::READ)->pluck('address')->contains(static fn (string $one): bool => PublicPlace::of($one)?->isTheSameAs($place) === true)) {
            return false;
        }

        return ! StrategyFind::query()->whateverItNeeds()->where('legal_entity_id', $who->company->id)->where('kind', $run->kind)->where('host', Address::of($hit->address)?->host)
            ->with('party')->get()->contains(static fn (StrategyFind $one): bool => in_array($one->decision(), [StrategyFind::REJECTED, StrategyFind::EXCLUDED], true));
    }

    /** Somebody with a site of their own is known by more than the page that was found. */
    private function isASiteToWalk(StrategyResearchRun $run, StrategyResearchStep $step): bool
    {
        return (AimKind::role($run->kind) !== null || $run->kind === AimKind::SOURCE) && PublicPlace::of($step->address)?->ownDomain() !== null;
    }

    private function toRead(StrategyResearchRun $run, string $written): bool
    {
        $address = Address::of($written);

        return $address !== null && $this->step($run, ['kind' => StrategyResearchStep::READ, 'address' => $address->url, 'digest' => $address->digest()]);
    }

    /** @param  array<string, mixed>  $what */
    private function step(StrategyResearchRun $run, array $what): bool
    {
        return $run->steps()->createOrFirst(['digest' => $what['digest']], [
            ...$what, 'legal_entity_id' => $run->legal_entity_id, 'position' => (int) $run->steps()->max('position') + 1, 'state' => StrategyResearchStep::WAITING,
        ])->wasRecentlyCreated;
    }
}
