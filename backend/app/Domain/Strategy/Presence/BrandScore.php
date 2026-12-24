<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence;

use App\Domain\Access\EntityClock;
use App\Domain\Research\PageRead;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Presence\Channels\ChannelState;
use App\Domain\Strategy\Presence\Reputation\Mentions;
use App\Domain\Strategy\Presence\Sites\SiteState;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\Score;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Domain\Strategy\Standing;
use App\Models\StrategyFeedbackSum;
use App\Models\StrategyMention;
use App\Models\StrategyPresenceFinding;
use App\Models\StrategyPresencePlace;
use App\Models\StrategyScore;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * How the company stands in public, from six parts anybody can work out again.
 *
 * It says nothing of sales and nothing of what people think. A part of which too little was seen is unknown and
 * says why: it takes its weight out, and with too few parts there is no score.
 */
final readonly class BrandScore
{
    public const MODEL = 'presence.brand';

    /** By how much each part weighs to begin with. Changed by a person, with a reason and an approval. */
    public const WEIGHTS = ['visibility' => '20', 'sites' => '25', 'content' => '20', 'rhythm' => '10', 'feedback' => '15', 'position' => '10'];

    public const LEAST_COVERAGE = '60';

    /** A look older than this says little of today. */
    private const FRESH_DAYS = SiteState::FRESH_DAYS;

    /** Ratings that were seen or brought longer ago are the voices of another time. */
    private const RATINGS_WITHIN_DAYS = 180;

    /** Fewer ratings than this are a few voices. */
    private const ENOUGH_RATINGS = 20;

    public function __construct(private ScoreDesk $scores, private SiteState $sites, private ChannelState $channels, private EvidenceDesk $evidence, private EntityClock $clock) {}

    /**
     * @param  string|null  $brand  the key of one brand, or null for everything of the company
     * @return array{score: Score, basis: array<string, array{said: Said, some: int|null, of: int|null, peers: int|null, places: list<int>}>}
     */
    public function work(Knowledge $who, ?string $brand = null): array
    {
        $places = PresencePlaces::ours()->when($brand !== null, static fn (Builder $some): Builder => $some->where('brand_key', $brand))->orderBy('id')->get();
        $sites = $places->where('kind', StrategyPresencePlace::SITE)->values();
        $basis = [
            'visibility' => $this->visibility($places), 'sites' => $this->soundness($who, $sites), 'content' => $this->content($who, $sites),
            'rhythm' => $this->rhythm($who, $places->whereIn('kind', StrategyPresencePlace::CHANNELS)->values()), 'feedback' => $this->feedback($who, $places, $brand), 'position' => $this->position($who, $sites),
        ];
        $inputs = array_map(static fn (array $one): string|Said => $one['value'] ?? $one['said'], $basis);
        $blockers = [];

        // Something that stops everybody who comes stands beside any score.
        if (StrategyPresenceFinding::query()->where('state', StrategyPresenceFinding::OPEN)->where('severity', 'critical')->whereIn('strategy_presence_place_id', $places->pluck('id'))->exists()) {
            $blockers[] = Said::of('strategy_presence.score.a_site_is_down');
        }

        return [
            'score' => $this->scores->work(self::MODEL, $inputs, $who->company, $blockers),
            'basis' => array_map(static fn (array $one): array => array_diff_key($one, ['value' => 1]) + ['some' => null, 'of' => null, 'peers' => null, 'places' => []], $basis),
        ];
    }

    /** Kept for the company as it stands today, with what each part was worked out from. */
    public function keep(Knowledge $who): StrategyScore
    {
        ['score' => $score, 'basis' => $basis] = $this->work($who);
        $kept = $this->scores->keep($score, $who, null, array_values(array_unique(PresencePlaces::ours()->get()->flatMap(static fn (StrategyPresencePlace $one): array => $one->needs)->all())));

        foreach ($score->parts as $part) {
            if ($part->value !== null) {
                $of = $basis[$part->key];
                $this->evidence->attach($kept, $this->evidence->keep($who->company, new EvidenceDraft(
                    EvidenceKind::ESTIMATE, ['method' => self::MODEL.'.'.$part->key, 'inputs' => ['some' => $of['some'], 'of' => $of['of'], 'peers' => $of['peers'], 'places' => $of['places']]],
                    Standing::ESTIMATED, $of['said'], $part->value, 'percent', happenedFrom: $this->clock->today($who->company)->toDateString(),
                    confidence: Confidence::of(Confidence::MEDIUM, Said::of('strategy_presence.sure.only_what_was_read')), needs: $kept->needs,
                )), EvidenceKind::SUPPORTS);
            }
        }

        return $kept;
    }

    /** Of the addresses that are ours and let a program look, how many opened. One that wants an account first is not counted either way. */
    private function visibility(Collection $places): array
    {
        $looked = $places->filter(static fn (StrategyPresencePlace $one): bool => $one->tried_at?->isAfter(now()->subDays(self::FRESH_DAYS)) === true && ! in_array($one->state, [PageRead::REFUSED, PageRead::BLOCKED, PageRead::NEEDS_A_BROWSER], true));

        if ($looked->isEmpty()) {
            return self::unknown($places->isEmpty() ? 'no_address' : 'not_looked_at');
        }

        $open = $looked->filter(static fn (StrategyPresencePlace $one): bool => in_array($one->state, [PageRead::READ, PageRead::UNCHANGED, 'nothing_public'], true));

        return self::known('visibility', $open->count(), $looked->count(), $looked);
    }

    /** Of the pages that were asked for, how many came and had nothing on them that is wrong for sure. */
    private function soundness(Knowledge $who, Collection $sites): array
    {
        $fresh = $sites->filter(SiteState::wasWalkedLately(...))->values();
        $walks = $fresh->map($this->sites->lastWalk(...))->flatten(1);

        if ($walks->isEmpty()) {
            return self::whyNotWalked($sites);
        }

        $wrong = StrategyPresenceFinding::query()->whereIn('strategy_presence_place_id', $sites->pluck('id'))->where('state', StrategyPresenceFinding::OPEN)
            ->where('nature', StrategyPresenceFinding::FACT)->whereIn('severity', ['critical', 'high', 'medium'])->whereNotNull('address')->distinct()->pluck('address')->all();
        // Of a page that did not come nothing is known but that it is gone or fails. One that was closed to us is neither.
        $known = $walks->filter(static fn ($one): bool => $one->research_version_id !== null || $one->state === PageRead::GONE || SiteState::isDown($one));
        $sound = $known->reject(static fn ($one): bool => $one->research_version_id === null || in_array($one->address, $wrong, true));
        $left = $walks->count() - $known->count();

        return $known->isEmpty() ? self::unknown('site_not_read')
            : self::known($left === 0 ? 'sites' : 'sites_and_some_unread', $sound->count(), $known->count(), $fresh, ['left' => $left, 'on' => $this->readSince($who, $fresh)]);
    }

    /** Of what a page can say of itself to a search engine and to somebody who listens, how much is said. */
    private function content(Knowledge $who, Collection $sites): array
    {
        [$some, $of] = [0, 0];
        $fresh = $sites->filter(SiteState::wasWalkedLately(...))->values();

        foreach ($fresh as $site) {
            foreach (array_intersect_key($this->sites->measures($site), array_flip(['described', 'for_phones', 'product_data', 'rules'])) as $one) {
                $some += (int) $one['some'];
                $of += $one['some'] === null ? 0 : (int) $one['of'];
            }
        }

        return $of === 0 ? self::whyNotWalked($sites) : self::known('content', $some, $of, $fresh, ['on' => $this->readSince($who, $fresh)]);
    }

    /** Of the last weeks, in how many something was published. */
    private function rhythm(Knowledge $who, Collection $channels): array
    {
        [$some, $of, $read] = [0, 0, collect()];

        foreach ($channels as $channel) {
            $isRead = ChannelState::whyUnread($channel) === null && $channel->read_at?->isAfter(now()->subDays(self::FRESH_DAYS)) === true;
            $rhythm = $isRead ? $this->channels->rhythm($who, $channel) : null;

            if ($rhythm !== null) {
                $some += $rhythm['weeks_with_a_post'];
                $of += $rhythm['weeks'];
                $read->push($channel);
            }
        }

        return $of === 0 ? self::unknown($channels->isEmpty() ? 'no_channel' : 'no_channel_read') : self::known('rhythm', min($some, $of), $of, $read);
    }

    /**
     * The middle of the ratings that were seen lately, each as often as it was given. One shop shows the same voices
     * on each of its pages of an article, and a listing with a question about it says nothing of the article yet.
     */
    private function feedback(Knowledge $who, Collection $places, ?string $brand): array
    {
        [$sum, $count] = [BigRational::zero(), 0];
        $since = $this->clock->today($who->company)->subDays(self::RATINGS_WITHIN_DAYS)->toDateString();
        $listings = StrategyMention::query()->whereNotNull('rating')->whereNotNull('rating_of')->where('rating_of', '>', 1)->where('rating_count', '>', 0)->where('state', '!=', StrategyMention::SET_ASIDE)
            ->when($brand !== null, static fn (Builder $some): Builder => $some->whereJsonContains('named', $brand))
            ->where('last_seen_on', '>=', $since)->orderByDesc('last_seen_on')->orderByDesc('id')->get()
            ->reject(static fn (StrategyMention $one): bool => Mentions::asksTheLaw($one))
            ->unique(static function (StrategyMention $one): string {
                $articles = collect($one->named)->filter(static fn (string $key): bool => str_starts_with($key, 'offer:'))->sort()->values()->all();

                // Where no article is known, two pages with the same votes are one, and with others they may be of two articles.
                return implode("\n", [$one->host, ...$articles === [] ? [...collect($one->named)->sort()->values()->all(), $one->rating, $one->rating_count] : $articles]);
            });

        foreach ($listings as $one) {
            $share = BigRational::of((string) $one->rating)->minus(1)->dividedBy(BigRational::of((string) $one->rating_of)->minus(1));
            $sum = $sum->plus($share->multipliedBy((int) $one->rating_count));
            $count += (int) $one->rating_count;
        }

        // Of one channel the newest export counts. An older one can hold the same voices.
        $sums = StrategyFeedbackSum::query()->whereIn('strategy_presence_place_id', $places->pluck('id'))->whereNotNull('rating')->whereRaw('coalesce(days_to, created_at::date) >= ?', [$since])->orderByDesc('strategy_channel_import_id')->get()->groupBy('strategy_presence_place_id')
            ->flatMap(static fn (Collection $same): Collection => $same->where('strategy_channel_import_id', $same->first()->strategy_channel_import_id));

        foreach ($sums as $one) {
            $sum = $sum->plus(BigRational::of((string) $one->rating)->minus(1)->dividedBy(4)->multipliedBy($one->with_rating));
            $count += $one->with_rating;
        }

        if ($count < self::ENOUGH_RATINGS) {
            return ['value' => null, 'said' => Said::of('strategy_presence.score.unknown.too_few_ratings', ['count' => $count, 'least' => self::ENOUGH_RATINGS]), 'some' => $count];
        }

        $value = (string) $sum->dividedBy($count)->multipliedBy(100)->toScale(2, RoundingMode::HalfUp);

        return ['value' => (string) BigDecimal::of($value)->clamp(0, 100), 'said' => Said::of('strategy_presence.score.basis.feedback', ['count' => $count, 'days' => self::RATINGS_WITHIN_DAYS]), 'some' => $count, 'places' => $sums->pluck('strategy_presence_place_id')->unique()->map(intval(...))->values()->all()];
    }

    /** Of the measures that can be laid beside confirmed competitors, in how many we stand at least as well as their middle. */
    private function position(Knowledge $who, Collection $sites): array
    {
        [$some, $of, $peers] = [0, 0, 0];

        $fresh = $sites->filter(SiteState::wasWalkedLately(...))->values();

        foreach ($fresh as $site) {
            $beside = $this->sites->besidePeers($who, $site);
            $told = array_filter($beside['measures'], static fn (array $one): bool => $one['stands'] !== null);
            $some += count(array_filter($told, static fn (array $one): bool => $one['stands'] !== 'worse'));
            $of += count($told);
            $peers = max($peers, ...[0, ...array_column($told, 'among')]);
        }

        return $of === 0 ? ($fresh->isEmpty() && $sites->contains(static fn (StrategyPresencePlace $one): bool => $one->walked_at !== null) ? self::whyNotWalked($sites) : self::unknown('no_peer'))
            : ['peers' => $peers] + self::known('position', $some, $of, $fresh, ['peers' => $peers, 'on' => $this->readSince($who, $fresh)]);
    }

    /** @param  array<string, mixed>  $with */
    private static function known(string $part, int $some, int $of, Collection $places, array $with = []): array
    {
        return [
            'value' => (string) BigDecimal::of($some)->multipliedBy(100)->dividedBy($of, 2, RoundingMode::HalfUp),
            'said' => Said::of('strategy_presence.score.basis.'.$part, ['some' => $some, 'of' => $of, ...$with]), 'some' => $some, 'of' => $of, 'places' => $places->pluck('id')->map(intval(...))->values()->all(),
        ];
    }

    /** The day of the oldest of these readings. @param  Collection<int, StrategyPresencePlace>  $sites */
    private function readSince(Knowledge $who, Collection $sites): string
    {
        $zone = $this->clock->today($who->company)->getTimezone();

        return $sites->min(static fn (StrategyPresencePlace $one): string => $one->walked_at->setTimezone($zone)->toDateString());
    }

    /** @param  Collection<int, StrategyPresencePlace>  $sites */
    private static function whyNotWalked(Collection $sites): array
    {
        return self::unknown($sites->isEmpty() ? 'no_site' : ($sites->contains(static fn (StrategyPresencePlace $one): bool => $one->walked_at !== null) ? 'not_walked_lately' : 'not_walked'));
    }

    private static function unknown(string $why): array
    {
        return ['value' => null, 'said' => Said::of('strategy_presence.score.unknown.'.$why)];
    }
}
