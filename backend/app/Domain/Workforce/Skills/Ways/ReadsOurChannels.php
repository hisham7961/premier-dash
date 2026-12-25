<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills\Ways;

use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Presence\Channels\ChannelState;
use App\Domain\Strategy\Presence\PresencePlaces;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Workforce\Skills\Part;
use App\Domain\Workforce\Skills\Parts;
use App\Domain\Workforce\Skills\Reading;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Skills\Words;
use App\Models\StrategyPresencePlace;

/** The public channels of a company as the strategic center keeps them: how often something appears there, and since when nothing did. What a network does not show stays unknown. */
final readonly class ReadsOurChannels implements Way
{
    public function takes(): array
    {
        return [];
    }

    public function requires(): array
    {
        return [];
    }

    public function gives(): array
    {
        return ['figures' => [], 'tables' => ['channels']];
    }

    public function named(): string
    {
        return 'channels';
    }

    public function take(SkillCall $call, Reading $reading): int
    {
        return app(Parts::class)->eachCompany($call, $reading, static function (Part $part) use ($reading): void {
            if (! app(StrategySwitch::class)->isOnFor($part->company)) {
                $reading->without(SkillResult::REFUSED, 'strategy_is_off');

                return;
            }

            $who = app(CompanyKnowledge::class)->of($part->company);
            $rows = [];

            foreach (PresencePlaces::ours()->whereIn('kind', StrategyPresencePlace::CHANNELS)->orderBy('id')->get() as $one) {
                $rhythm = app(ChannelState::class)->rhythm($who, $one);
                $none = ['state' => 'unavailable', 'reason' => 'channel_not_read'];
                $rows[] = [
                    'channel' => (string) ($one->name ?? $one->address), 'network' => ucfirst((string) $one->kind),
                    'posts' => Reading::cell($rhythm['posts'] ?? $none, 'count'), 'posts_a_week' => Reading::cell($rhythm['a_week'] ?? $none, 'count'),
                    'last_post_on' => $rhythm['last_on'] ?? null, 'longest_pause_days' => Reading::cell($rhythm['longest_pause_days'] ?? $none, 'days'),
                ];
                $reading->source('strategy_channel', (int) $one->id, (string) ($one->name ?? $one->address), $one->read_at?->toDateString());
            }

            $columns = array_map(static fn (string $key): array => [
                'key' => $key, 'kind' => match (true) {
                    in_array($key, ['channel', 'network'], true) => 'text', $key === 'last_post_on' => 'day', default => 'figure'
                },
                'label' => Words::called($key),
            ], array_keys($rows[0] ?? []));
            $reading->table('channels', $part, $columns, $rows);
        });
    }
}
