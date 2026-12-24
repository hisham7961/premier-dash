<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence\Channels;

use App\Domain\Access\EntityClock;
use App\Domain\Research\PageRead;
use App\Domain\Strategy\Presence\PresencePlaces;
use App\Domain\Strategy\Presence\PublicWords;
use App\Domain\Strategy\Presence\Written;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyChannelFigure as Figure;
use App\Models\StrategyPresencePlace;
use App\Models\StrategySocialPost;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What a channel does and what of it is seen: how often, about what, in which form, and which reactions are
 * shown. A reaction is told with how many posts it was shown on and the day it was read; a hidden one is
 * unknown and lowers nothing.
 */
final readonly class ChannelState
{
    private const DAYS = 90;

    private const WEEKS = 8;

    /** A post of yesterday has not been seen yet by most who will see it. */
    private const SETTLED_AFTER_DAYS = 7;

    /** Fewer posts than this are told and not compared. */
    public const ENOUGH = 5;

    public function __construct(private EntityClock $clock) {}

    /** What is not known without an account or an export, always told beside what is. @return list<array{metric: string, said: Said}> */
    public static function notKnown(bool $hasAnExport): array
    {
        return $hasAnExport ? [] : array_map(static fn (string $one): array => ['metric' => $one, 'said' => Said::of('strategy_presence.metrics.'.$one)], Figure::OWN_ONLY);
    }

    /** Whether its posts can be read at all, and why not. */
    public static function whyUnread(StrategyPresencePlace $channel): ?Said
    {
        return match (true) {
            in_array($channel->state, [PageRead::READ, PageRead::UNCHANGED], true) => null,
            $channel->state === null => Said::of('strategy_presence.channel.not_looked_at'),
            $channel->state === 'nothing_public', $channel->state === PageRead::BLOCKED, $channel->state === PageRead::NEEDS_A_BROWSER => Said::of('strategy_presence.channel.only_with_an_account'),
            $channel->reason !== null => Said::of('strategy_presence.channel.not_read', ['why' => Said::of('strategy_fetch.why.'.$channel->reason)]),
            default => Said::of('strategy_presence.channel.not_read_now'),
        };
    }

    /** Told up to the day it was last read: of the days since nothing is known. @return array<string, mixed>|null null where nothing of it could be read */
    public function rhythm(Knowledge $who, StrategyPresencePlace $channel): ?array
    {
        $all = $this->knownOf([$channel->id]);

        if ($all->isEmpty() || $channel->read_at === null) {
            return null;
        }

        $here = $this->clock->today($who->company);
        $today = CarbonImmutable::parse(min($here->toDateString(), $channel->read_at->setTimezone($here->getTimezone())->toDateString()));
        $today = $today->max(CarbonImmutable::parse($all->max('published_on')->toDateString()));

        $oldest = CarbonImmutable::parse($all->min('published_on')->toDateString());
        // A feed shows its last posts only. Before the oldest of them nothing is known.
        $since = $oldest->max($today->subDays(self::DAYS));
        $posts = $all->filter(static fn (StrategySocialPost $one): bool => $one->published_on->toDateString() >= $since->toDateString())->sortBy(static fn (StrategySocialPost $one): string => $one->published_on->toDateString())->values();
        $days = max(7, (int) $since->diffInDays($today) + 1);
        $pauses = $posts->map(static fn (StrategySocialPost $one): string => $one->published_on->toDateString())->push($today->toDateString())->sliding(2)
            ->map(static fn (Collection $pair): int => (int) CarbonImmutable::parse($pair->first())->diffInDays(CarbonImmutable::parse($pair->last())))->all();
        $weeks = min(self::WEEKS, intdiv((int) $oldest->diffInDays($today), 7) + 1);
        $count = static fn (\Closure $of): array => $posts->flatMap($of)->countBy()->sortDesc()->all();

        return [
            'since' => $since->toDateString(), 'until' => $today->toDateString(), 'posts' => $posts->count(),
            'a_week' => (string) BigDecimal::of($posts->count() * 7)->dividedBy($days, 1, RoundingMode::HalfUp),
            'last_on' => $all->max('published_on')->toDateString(), 'longest_pause_days' => max([0, ...$pauses]),
            'weeks' => $weeks, 'weeks_with_a_post' => $all->filter(static fn (StrategySocialPost $one): bool => $one->published_on->toDateString() > $today->subWeeks($weeks)->toDateString())
                ->countBy(static fn (StrategySocialPost $one): int => intdiv((int) CarbonImmutable::parse($one->published_on->toDateString())->diffInDays($today), 7))->count(),
            'formats' => $count(static fn (StrategySocialPost $one): array => [$one->format]),
            'topics' => $count(static fn (StrategySocialPost $one): array => $one->topics === [] ? ['other'] : $one->topics),
            'weekdays' => $count(static fn (StrategySocialPost $one): array => [$one->published_on->dayOfWeekIso]),
            'languages' => $count(static fn (StrategySocialPost $one): array => [(string) $one->language]),
            'offers' => $count(static fn (StrategySocialPost $one): array => $one->offer_keys),
            'said' => Said::of($oldest->greaterThan($today->subDays(self::DAYS)) ? 'strategy_presence.channel.shows_its_last_posts' : 'strategy_presence.channel.of_these_days', ['since' => $since->toDateString()]),
        ];
    }

    /**
     * The reactions that are shown, by the form of the post: the middle one, on how many of how many posts it was
     * shown, and when it was read. Posts of the last days are left out.
     *
     * @return list<array{format: string, metric: string, middle: int|null, shown_on: int, of: int, read_on: string|null, said: Said}>
     */
    public function reactions(Knowledge $who, StrategyPresencePlace $channel): array
    {
        $settled = $this->clock->today($who->company)->subDays(self::SETTLED_AFTER_DAYS)->toDateString();
        $posts = $this->postsOf([$channel->id])->filter(static fn (StrategySocialPost $one): bool => $one->published_on->toDateString() <= $settled);

        if ($posts->isEmpty()) {
            return [];
        }

        $newest = Figure::query()->whereIn('strategy_social_post_id', $posts->pluck('id'))->where('origin', Figure::SHOWN)->orderByDesc('seen_on')->orderByDesc('id')->get()
            ->unique(static fn (Figure $one): string => $one->strategy_social_post_id.$one->metric)->groupBy('metric');
        $all = [];

        foreach ($posts->groupBy('format') as $format => $same) {
            foreach (['views', 'likes', 'comments'] as $metric) {
                $shown = ($newest[$metric] ?? collect())->whereIn('strategy_social_post_id', $same->pluck('id'));
                $all[] = [
                    'format' => (string) $format, 'metric' => $metric, 'middle' => Written::middle($shown->map(static fn (Figure $one): int => (int) $one->value)->values()->all()),
                    'shown_on' => $shown->count(), 'of' => $same->count(), 'read_on' => $shown->max('seen_on')?->toDateString(),
                    'said' => Said::of($shown->isEmpty() ? 'strategy_presence.channel.hidden' : 'strategy_presence.channel.shown', ['shown' => $shown->count(), 'of' => $same->count()]),
                ];
            }
        }

        return $all;
    }

    /**
     * Channels of confirmed competitors on the same network, by the same measures. What is shown there is held
     * against ours only for the same form of post, and only where enough of them show it.
     *
     * @return list<array<string, mixed>>
     */
    public function besidePeers(Knowledge $who, StrategyPresencePlace $channel): array
    {
        $ours = collect($this->reactions($who, $channel))->keyBy(static fn (array $one): string => $one['format'].$one['metric']);

        return PresencePlaces::ofPeers()->where('legal_entity_id', $who->company->id)->where('kind', $channel->kind)->orderBy('id')->get()
            ->map(fn (StrategyPresencePlace $one): array => [
                'place_id' => (int) $one->id, 'party_id' => (int) $one->strategy_party_id, 'name' => $one->name, 'name_ar' => $one->name_ar, 'address' => $one->address,
                'why_not_read' => self::whyUnread($one), 'read_at' => $one->read_at?->toIso8601String(), 'rhythm' => $this->rhythm($who, $one),
                'reactions' => array_map(static fn (array $theirs): array => [...$theirs, 'compares' => $theirs['shown_on'] >= self::ENOUGH && ($ours[$theirs['format'].$theirs['metric']]['shown_on'] ?? 0) >= self::ENOUGH],
                    $this->reactions($who, $one)),
            ])->values()->all();
    }

    /** @return list<string> what peers write about and we do not, where both were read */
    public function topicsOnlyOfPeers(Knowledge $who): array
    {
        $ours = $this->knownOf(PresencePlaces::ours()->pluck('id')->all())->flatMap(static fn (StrategySocialPost $one): array => $one->topics)->unique()->all();
        $theirs = $this->knownOf(PresencePlaces::ofPeers()->pluck('id')->all())->flatMap(static fn (StrategySocialPost $one): array => $one->topics)->countBy();

        return array_values(array_filter(PublicWords::allTopics(), static fn (string $one): bool => ($theirs[$one] ?? 0) >= 3 && ! in_array($one, $ours, true)));
    }

    /**
     * The posts of the days that are known of a channel: from the oldest one it showed to everybody on. One that is
     * known from an export alone counts within these days and says nothing of the weeks between it and them.
     *
     * @param  array<int>  $places
     * @return Collection<int, StrategySocialPost>
     */
    public function knownOf(array $places): Collection
    {
        return $this->postsOf($places)->groupBy('strategy_presence_place_id')->flatMap(static function (Collection $its): Collection {
            $since = self::knownSince($its);

            return $since === null ? collect() : $its->filter(static fn (StrategySocialPost $one): bool => $one->published_on->toDateString() >= $since);
        })->sortByDesc(static fn (StrategySocialPost $one): string => $one->published_on->toDateString())->values();
    }

    /** @param  Collection<int, StrategySocialPost>  $posts  of one channel */
    private static function knownSince(Collection $posts): ?string
    {
        return $posts->where('origin', Figure::SHOWN)->min(static fn (StrategySocialPost $one): string => $one->published_on->toDateString());
    }

    /**
     * @param  array<int>  $places
     * @return Collection<int, StrategySocialPost> those with a day, the newest first
     */
    public function postsOf(array $places): Collection
    {
        return StrategySocialPost::query()->whereIn('strategy_presence_place_id', $places)->whereNotNull('published_on')->orderByDesc('published_on')->orderByDesc('id')->limit(1_000)->get();
    }
}
