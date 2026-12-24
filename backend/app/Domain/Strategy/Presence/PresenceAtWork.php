<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence;

use App\Domain\Access\EntityClock;
use App\Domain\Research\Limits\Errand;
use App\Domain\Research\Limits\ResearchAllowances;
use App\Domain\Research\Limits\ResearchModule;
use App\Domain\Research\Limits\RunAllowance;
use App\Domain\Research\PageRead;
use App\Domain\Strategy\Center\Changes;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Presence\Advice\Adviser;
use App\Domain\Strategy\Presence\Channels\ChannelReader;
use App\Domain\Strategy\Presence\Reputation\MentionScout;
use App\Domain\Strategy\Presence\Sites\PageKinds;
use App\Domain\Strategy\Presence\Sites\SiteJudge;
use App\Domain\Strategy\Presence\Sites\SiteWalk;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Purpose;
use App\Domain\Strategy\Said;
use App\Models\StrategyPresencePlace;
use App\Models\StrategySiteCheck;
use App\Models\User;
use Illuminate\Support\Collection;

/** One round of looking at our public presence, whoever began it: a turn, or a person at the screen. */
final readonly class PresenceAtWork
{
    /** A site is gone through page by page this often. Whether it answers is asked four times a day. */
    private const WALK_AFTER_DAYS = 6;

    private const SITES_A_DAY = 3;

    /** In hours. What had its turn is not tried again on the same day. */
    private const ANOTHER_DAY = 20;

    /** What is kept of single looks at pages. The findings and scores that came of them stay. */
    public const KEPT_DAYS = 400;

    public function __construct(
        private ResearchAllowances $allowances, private PresencePlaces $places, private SiteWalk $walk, private SiteJudge $judge, private Findings $findings,
        private ChannelReader $channels, private MentionScout $scout, private Adviser $adviser, private BrandScore $score, private Changes $changes, private EntityClock $clock,
    ) {}

    /** Whether each site of ours answers. @return array{asked: int, silent: int, is_over: bool} */
    public function knock(Knowledge $who, string $slot, Turn|\DateTimeInterface $until): array
    {
        $told = ['asked' => 0, 'silent' => 0, 'is_over' => false];
        $allowance = $this->open($who, 'door.'.$slot);

        foreach (PresencePlaces::ours()->whateverItNeeds()->where('kind', StrategyPresencePlace::SITE)->orderBy('id')->get() as $site) {
            $check = Turn::isOver($until) ? null : $this->walk->knock($who, $site, $allowance, 'door.'.$slot);

            if ($check === null) {
                $told['is_over'] = true;

                break;
            }

            $told['asked'] += Sites\SiteState::wasAsked($check) ? 1 : 0;
            $told['silent'] += Sites\SiteState::isDown($check) ? 1 : 0;
            $this->judgeTheDoor($who, $site->refresh(), $check);
        }

        return $told;
    }

    /**
     * The sites whose turn it is, ours before those of peers, and every channel that was not read today.
     *
     * @param  StrategyPresencePlace|null  $only  one site or channel a person asked for
     * @return array{sites: int, pages: int, channels: int, posts: int, found: int, is_over: bool}
     */
    public function read(Knowledge $who, Turn|\DateTimeInterface $until, ?StrategyPresencePlace $only = null, ?User $by = null): array
    {
        $told = ['sites' => 0, 'pages' => 0, 'channels' => 0, 'posts' => 0, 'found' => 0, 'is_over' => false];
        $only === null && $this->places->follow($who);
        $day = $this->clock->today($who->company)->toDateString();
        $run = ($only === null ? 'daily' : 'place-'.$only->id.'-'.now()->format('Hi')).'.'.$day;
        $allowance = $this->open($who, $run, $by);

        foreach ($this->whoseTurn($only) as $site) {
            if (Turn::isOver($until)) {
                return ['is_over' => true] + $told;
            }

            $walk = $this->walk->through($who, $site, $allowance, 'walk.'.$run);
            $told['sites'] += $walk['pages'] > 0 ? 1 : 0;
            $told['pages'] += $walk['pages'];

            // Where its first page did not come, the pages of an earlier day say nothing of today.
            $told['found'] += match (true) {
                $walk['home'] === null => 0,
                ! $site->isOurs() => $walk['answered'] ? $this->tellOfPeer($who, $site) : 0,
                $walk['answered'] => $this->judgeOne($who, $site->refresh()),
                default => $this->judgeTheDoor($who, $site->refresh(), $walk['home']),
            };

            if ($walk['is_over']) {
                return ['is_over' => true] + $told;
            }
        }

        $channels = PresencePlaces::all()->whateverItNeeds()->where('is_followed', true)->whereIn('kind', StrategyPresencePlace::CHANNELS)
            ->when($only === null, static fn ($some) => $some->where(static fn ($any) => $any->whereNull('turn_at')->orWhere('turn_at', '<', now()->subHours(self::ANOTHER_DAY))), static fn ($some) => $some->whereKey($only->id))
            ->orderByRaw('strategy_party_id is not null')->orderByRaw('turn_at nulls first')->orderBy('id')->get();

        foreach ($channels as $channel) {
            $look = Turn::isOver($until) ? null : $this->channels->look($who, $channel, $allowance);

            if ($look === null) {
                return ['is_over' => true] + $told;
            }

            $told['channels'] += $look['was_asked'] ? 1 : 0;
            $told['posts'] += $look['new'];
        }

        return $told;
    }

    /** @return array{searches: int, pages: int, new: int, is_over: bool, could_not: list<Said>} */
    public function lookForMentions(Knowledge $who, string $slot, Turn|\DateTimeInterface $until): array
    {
        return $this->scout->look($who, $this->open($who, 'mentions.'.$slot), $until);
    }

    /** Everything that is worked out from what was read, without reading anything. @return int how many pieces of advice are new */
    public function think(Knowledge $who, bool $anew = false): int
    {
        if (! $who->isReadyFor(Purpose::PRESENCE)->mayBegin()) {
            return 0;
        }

        if ($anew) {
            $this->places->follow($who);
            PresencePlaces::ours()->whateverItNeeds()->where('kind', StrategyPresencePlace::SITE)->whereNotNull('round')->get()->each(fn (StrategyPresencePlace $one): int => $this->judgeOne($who, $one, isOfToday: false));
        }

        $new = $this->adviser->advise($who);
        $this->score->keep($who);
        StrategySiteCheck::query()->whateverItNeeds()->where('legal_entity_id', $who->company->id)->where('checked_at', '<', now()->subDays(self::KEPT_DAYS))->delete();

        return $new;
    }

    /** What one look at the first page says, and nothing of the pages behind it. */
    private function judgeTheDoor(Knowledge $who, StrategyPresencePlace $site, StrategySiteCheck $home): int
    {
        $kinds = SiteJudge::toldAtTheDoor($home);
        $found = array_values(array_filter($this->judge->whetherItAnswers($site, collect([$home]), $this->earlier($site, $home)), static fn (FindingDraft $one): bool => in_array($one->kind, $kinds, true)));

        return $this->findings->after($who, $site, $found, new Seen($home->round, $home->checked_on->toDateString(), kinds: $kinds));
    }

    /** @param  bool  $isOfToday  false where nothing was read and only the profile is another one: then the pages are held against it as they were on their day, and how the site answers since is left alone */
    private function judgeOne(Knowledge $who, StrategyPresencePlace $site, bool $isOfToday = true): int
    {
        $checks = StrategySiteCheck::query()->whateverItNeeds()->where('strategy_presence_place_id', $site->id)->where('round', $site->round)->orderBy('id')->get();
        $home = $checks->firstWhere('kind', PageKinds::HOME);

        if ($home === null) {
            return 0;
        }

        $parts = (array) $site->walked;
        $has = static fn (string $what): bool => count($parts) === 3 && array_all($parts, static fn (array $one): bool => $one[$what] ?? false);
        $not = $isOfToday ? [] : SiteJudge::AT_THE_DOOR;
        $found = array_values(array_filter($this->judge->judge($who, $site, $checks, $this->earlier($site, $home)), static fn (FindingDraft $one): bool => ! in_array($one->kind, $not, true)));

        return $this->findings->after($who, $site, $found, new Seen((string) $site->round, $home->checked_on->toDateString(), $has('is_all'), $has('came_all'), not: $not, subjects: $this->judge->seenIn($who, $checks)));
    }

    /** What another part of the center may want to know as well: a page of a competitor that says something new. */
    private function tellOfPeer(Knowledge $who, StrategyPresencePlace $site): int
    {
        foreach (StrategySiteCheck::query()->whateverItNeeds()->where('strategy_presence_place_id', $site->id)->where('round', $site->refresh()->round)->where('state', PageRead::READ)->whereNotNull('research_version_id')->orderBy('id')->get() as $one) {
            $this->changes->tell($who->company, new Change(Change::PUBLIC, now()->toDateTimeImmutable(), 'research_page_versions', (int) $one->research_version_id));
        }

        return 0;
    }

    /** @return Collection<int, StrategySiteCheck> earlier looks that learned something, the newest first */
    private function earlier(StrategyPresencePlace $site, StrategySiteCheck $than): Collection
    {
        return StrategySiteCheck::query()->whateverItNeeds()->where('strategy_presence_place_id', $site->id)->where('kind', PageKinds::HOME)->where('checked_at', '<', $than->checked_at)->whereKeyNot($than->id)
            ->orderByDesc('checked_at')->limit(30)->get()->reject(Sites\SiteState::isNotKnown(...))->take(3)->values();
    }

    /** @return Collection<int, StrategyPresencePlace> */
    private function whoseTurn(?StrategyPresencePlace $only): Collection
    {
        if ($only !== null) {
            return $only->isASite() ? collect([$only]) : collect();
        }

        return PresencePlaces::all()->whateverItNeeds()->where('is_followed', true)->where('kind', StrategyPresencePlace::SITE)
            ->where(static fn ($any) => $any->whereNull('walked_at')->orWhere('walked_at', '<', now()->subDays(self::WALK_AFTER_DAYS)))
            // One that did not answer is tried again another day and does not keep the others waiting.
            ->where(static fn ($any) => $any->whereNull('turn_at')->orWhere('turn_at', '<', now()->subHours(self::ANOTHER_DAY)))
            ->orderByRaw('turn_at is not null and (walked_at is null or turn_at > walked_at)')
            ->orderByRaw('strategy_party_id is not null')->orderByRaw('turn_at nulls first')->orderBy('id')->limit(self::SITES_A_DAY)->get();
    }

    private function open(Knowledge $who, string $run, ?User $by = null): RunAllowance
    {
        return $this->allowances->open(Errand::for($who->company, ResearchModule::PRESENCE, 'presence.'.$run, askedBy: $by));
    }
}
