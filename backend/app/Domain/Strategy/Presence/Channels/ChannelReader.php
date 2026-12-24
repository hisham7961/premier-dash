<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence\Channels;

use App\Domain\Access\EntityClock;
use App\Domain\Research\Limits\RunAllowance;
use App\Domain\Research\Observation;
use App\Domain\Research\Observations;
use App\Domain\Research\PageRead;
use App\Domain\Research\PageReader;
use App\Domain\Research\PageRequest;
use App\Domain\Strategy\Presence\OurSide;
use App\Domain\Strategy\Presence\PublicWords;
use App\Domain\Strategy\Presence\Stops;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\ResearchPageVersion;
use App\Models\StrategyChannelFigure;
use App\Models\StrategyPresencePlace;
use App\Models\StrategySocialPost;
use Carbon\CarbonImmutable;

/**
 * Reads what a channel publishes for everybody, without an account: its feed.
 *
 * A network that shows its pages only to who signs in is told as that, and its posts are unknown. Nobody who
 * follows, comments or reacts is read, and there is nothing here that could post or react.
 */
final readonly class ChannelReader
{
    private const PURPOSE = 'presence';

    public function __construct(private PageReader $pages, private Observations $facts, private EntityClock $clock) {}

    /** @return array{state: string|null, new: int, was_asked: bool}|null null where nothing at all may be asked now */
    public function look(Knowledge $who, StrategyPresencePlace $channel, RunAllowance $allowance, int $maxAge = 0): ?array
    {
        $feed = $channel->kind === StrategyPresencePlace::FEED ? $channel->address : ($channel->feed_address ?? self::feedOf($channel->address));
        $read = $this->read($feed ?? $channel->address, $maxAge, $allowance);

        if ($feed === null && $read->version !== null) {
            $feed = $this->linkedFeed($read->version, $channel);

            if ($feed !== null) {
                $channel->update(['feed_address' => $feed]);
                $read = $this->read($feed, $maxAge, $allowance);
            }
        }

        if (Stops::theRound($read)) {
            return null;
        }

        if (Stops::wasNotAsked($read)) {
            // Its host rests or was paused. What was seen last stays what is known, and the others have their turn.
            $channel->update(['turn_at' => now(), ...$channel->state === null ? ['state' => $read->state, 'reason' => $read->reason] : []]);

            return ['state' => $channel->state, 'new' => 0, 'was_asked' => false];
        }

        $posts = $read->version === null ? [] : $this->posts($read->version);
        // A page without a feed was read and still says nothing of what is published.
        $isSilent = $read->version !== null && $read->version->kind !== 'feed' && $posts === [];
        $channel->update([
            'state' => $isSilent ? 'nothing_public' : $read->state, 'reason' => $read->reason === 'kept_copy_is_recent' ? null : $read->reason, 'tried_at' => now(), 'turn_at' => now(),
            ...$read->version !== null && ! $isSilent ? ['read_at' => $read->at] : [],
        ]);

        return ['state' => $channel->state, 'new' => $this->keep($who, $channel, $posts, $read->version, $read->page?->read_at?->toImmutable()), 'was_asked' => true];
    }

    private function read(string $address, int $maxAge, RunAllowance $allowance): PageRead
    {
        $read = $this->pages->read(new PageRequest($address, self::PURPOSE, $maxAge), $allowance);
        $allowance->heard($read);

        return $read;
    }

    /** @param  list<array<string, mixed>>  $posts */
    private function keep(Knowledge $who, StrategyPresencePlace $channel, array $posts, ?ResearchPageVersion $version, ?CarbonImmutable $seenAt): int
    {
        $today = $this->clock->today($who->company)->toDateString();
        $ours = $channel->isOurs() ? OurSide::of($who) : null;
        $new = 0;

        foreach ($posts as $post) {
            $row = [
                'title' => $post['title'] === null ? null : mb_substr($post['title'], 0, 500), 'format' => self::formatOf($post, $channel), 'language' => PublicWords::language((string) $post['title']),
                'topics' => PublicWords::topics((string) $post['title']), 'offer_keys' => $ours?->offersIn((string) $post['title']) ?? [], 'published_on' => $post['on'],
                'research_version_id' => $version?->id, 'last_seen_on' => $today, 'needs' => $channel->needs,
            ];
            $kept = StrategySocialPost::query()->whateverItNeeds()->createOrFirst(
                ['legal_entity_id' => $who->company->id, 'strategy_presence_place_id' => $channel->id, 'address_digest' => hash('sha256', $post['address'])],
                [...$row, 'address' => $post['address'], 'origin' => StrategyChannelFigure::SHOWN, 'first_seen_on' => $today],
            );
            // One that was known from an export only has now been shown to everybody.
            $kept->wasRecentlyCreated ? $new++ : $kept->update([...$row, 'origin' => StrategyChannelFigure::SHOWN]);

            if ($post['views'] !== null) {
                StrategyChannelFigure::query()->insertOrIgnore([
                    'legal_entity_id' => $who->company->id, 'strategy_presence_place_id' => $channel->id, 'strategy_social_post_id' => $kept->id, 'metric' => 'views', 'value' => $post['views'], 'origin' => StrategyChannelFigure::SHOWN,
                    'seen_on' => $seenAt === null ? $today : min($today, $seenAt->toDateString()), 'research_observation_id' => $post['seen'], 'needs' => json_encode($channel->needs), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        return $new;
    }

    /** @return list<array{title: string|null, address: string, on: string|null, views: string|null, seen: int|null, thing: string}> */
    private function posts(ResearchPageVersion $version): array
    {
        $all = [];

        foreach ($this->facts->of($version) as $one) {
            if (! in_array($one->thing, ['entry', 'video'], true) || $one->method !== Observation::FEED) {
                continue;
            }

            $all[$one->item] ??= ['title' => $one->about === '' ? null : $one->about, 'address' => null, 'on' => $one->publishedOn, 'views' => null, 'seen' => null, 'thing' => $one->thing];

            match ($one->kind) {
                'address' => $all[$one->item]['address'] = $one->value,
                'views' => [$all[$one->item]['views'], $all[$one->item]['seen']] = [$one->value, $one->id],
                default => null,
            };
        }

        return array_values(array_filter($all, static fn (array $one): bool => $one['address'] !== null));
    }

    private function linkedFeed(ResearchPageVersion $page, StrategyPresencePlace $channel): ?string
    {
        foreach ((array) $page->links as $link) {
            if (($link['rel'] ?? null) === 'feed' && (string) preg_replace('/^www\./', '', (string) parse_url((string) $link['to'], PHP_URL_HOST)) === $channel->host) {
                return $link['to'];
            }
        }

        return null;
    }

    /** Where a network names the feed of a channel by its number. */
    private static function feedOf(string $address): ?string
    {
        return preg_match('#youtube\.com/channel/(UC[\w-]{10,40})#', $address, $said) === 1 ? 'https://www.youtube.com/feeds/videos.xml?channel_id='.$said[1] : null;
    }

    /** @param  array<string, mixed>  $post */
    private static function formatOf(array $post, StrategyPresencePlace $channel): string
    {
        return match (true) {
            str_contains($post['address'], '/shorts/') => 'short_video',
            $post['thing'] === 'video' => 'video',
            $channel->kind === StrategyPresencePlace::FEED => 'article',
            default => 'unknown',
        };
    }
}
