<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy\Place;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyMention;
use App\Models\StrategyPresenceFinding;
use App\Models\StrategyPresencePlace;
use App\Models\StrategySocialPost;
use Carbon\CarbonImmutable;

/**
 * What the public sees of the company of invention: its site, one channel, and what others wrote about it. The neighbour
 * is seen as well, and in a worse state, so that whoever mixes the two says something wrong. Nothing here was ever on
 * the internet: the addresses end in a way no address ends.
 */
final readonly class PresenceOfInvention
{
    public const SITE = 'soap.practice.invalid';

    public const WROTE_OF_US = 'soap-reader.practice.invalid';

    /** Days before today on which the channel said something. */
    public const POSTS = [20, 13, 6, 4];

    public function __construct(private LegalEntityContext $entities) {}

    public function show(LegalEntity $company, LegalEntity $neighbour, CarbonImmutable $today): void
    {
        $lastMonth = $today->startOfMonth()->subMonth();
        $yesterday = $today->subDay()->addHours(9)->utc();

        $this->entities->runOnly((int) $company->id, function () use ($company, $today, $yesterday, $lastMonth): void {
            $site = $this->site($company, self::SITE, 'Practice Soap House online', $yesterday);
            $this->finding($site, 'page_is_gone', Severity::HIGH, ['address' => 'https://'.self::SITE.'/delivery'], $today->subDays(5));
            $this->finding($site, 'kept_from_search', Severity::MEDIUM, ['address' => 'https://'.self::SITE.'/laurel'], $today->subDays(5));
            $this->channel($company, 'Practice Soap', $today, self::POSTS, $yesterday);
            $this->mention($company, self::WROTE_OF_US, null, $lastMonth->addDays(9));
            $this->mention($company, 'market.practice.invalid', 'unknown_seller', $lastMonth->addDays(19));
        });
        $this->entities->runOnly((int) $neighbour->id, function () use ($neighbour, $today, $yesterday, $lastMonth): void {
            $site = $this->site($neighbour, 'candle.practice.invalid', 'Practice Candle Works online', $yesterday);
            $this->finding($site, 'page_is_gone', Severity::CRITICAL, ['address' => 'https://candle.practice.invalid/Lantern'], $today->subDays(3));
            $this->channel($neighbour, 'Practice Candle', $today, [2, 1], $yesterday);
            $this->mention($neighbour, 'Candle-reader.practice.invalid', 'concern', $lastMonth->addDays(14));
        });
    }

    private function site(LegalEntity $of, string $host, string $name, CarbonImmutable $on): StrategyPresencePlace
    {
        return StrategyPresencePlace::query()->create(self::at('https://'.$host.'/') + [
            'legal_entity_id' => $of->id, 'kind' => StrategyPresencePlace::SITE, 'host' => $host, 'name' => $name, 'state' => 'read', 'tried_at' => $on, 'read_at' => $on, 'walked_at' => $on,
        ]);
    }

    /** @param  array<string, string>  $with */
    private function finding(StrategyPresencePlace $on, string $kind, string $severity, array $with, CarbonImmutable $day): void
    {
        StrategyPresenceFinding::query()->create([
            'legal_entity_id' => $on->legal_entity_id, 'strategy_presence_place_id' => $on->id, 'kind' => $kind, 'severity' => $severity, 'nature' => 'fact', 'address' => $with['address'], 'digest' => hash('sha256', $kind.$with['address']),
            'said' => Said::of('strategy_presence.found.'.$kind, $with)->toKept(), 'confidence' => Confidence::of(Confidence::HIGH, Said::of('strategy_presence.sure.it_was_read'))->toKept(),
            'first_seen_on' => $day->toDateString(), 'last_seen_on' => $day->toDateString(),
        ]);
    }

    /** @param  list<int>  $posts  days before today */
    private function channel(LegalEntity $of, string $name, CarbonImmutable $today, array $posts, CarbonImmutable $on): void
    {
        $address = 'https://network.practice.invalid/'.str_replace(' ', '.', strtolower($name));
        $channel = StrategyPresencePlace::query()->create(self::at($address) + [
            'legal_entity_id' => $of->id, 'kind' => 'instagram', 'host' => 'network.practice.invalid', 'name' => $name, 'state' => 'read', 'tried_at' => $on, 'read_at' => $on,
        ]);

        foreach ($posts as $before) {
            $day = $today->subDays($before)->toDateString();
            StrategySocialPost::query()->create(self::at($address.'/'.$day) + [
                'legal_entity_id' => $of->id, 'strategy_presence_place_id' => $channel->id, 'title' => $name.' '.$day, 'format' => 'picture', 'language' => 'ar', 'topics' => ['how_to'], 'offer_keys' => [],
                'published_on' => $day, 'origin' => 'public', 'first_seen_on' => $day, 'last_seen_on' => $day,
            ]);
        }
    }

    private function mention(LegalEntity $of, string $host, ?string $issue, CarbonImmutable $day): void
    {
        StrategyMention::query()->create(self::at('https://'.$host.'/of-the-house') + [
            'legal_entity_id' => $of->id, 'host' => $host, 'title' => 'About '.$host, 'kind' => $issue === 'unknown_seller' ? 'shop' : 'article', 'nature' => $issue === null ? 'fact' : 'possible_issue', 'issue' => $issue,
            'strength' => 'moderate', 'signs' => [], 'named' => [], 'concerns' => [], 'first_seen_on' => $day->toDateString(), 'last_seen_on' => $day->toDateString(), 'found_by' => 'search',
        ]);
    }

    /** @return array{address: string, address_digest: string} */
    private static function at(string $address): array
    {
        return ['address' => $address, 'address_digest' => hash('sha256', $address)];
    }
}
