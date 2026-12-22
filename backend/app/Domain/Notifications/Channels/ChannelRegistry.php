<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Channels;

use InvalidArgumentException;

/**
 * The channel behind each word, and whether it can carry anything today.
 */
final class ChannelRegistry
{
    /** @var array<string, Channel> */
    private array $channels = [];

    public function __construct(Channel ...$channels)
    {
        foreach ($channels as $channel) {
            $this->channels[$channel->key()] = $channel;
        }

        $missing = array_diff(Channels::ALL, array_keys($this->channels));

        if ($missing !== []) {
            throw new InvalidArgumentException('No transport is registered for: '.implode(', ', $missing));
        }
    }

    public function get(string $channel): Channel
    {
        return $this->channels[$channel]
            ?? throw new InvalidArgumentException("There is no channel called '{$channel}'.");
    }

    /**
     * Every channel, with its state, for the screen that offers them.
     *
     * @return list<array{key: string, name: string, name_ar: string, available: bool, reason: ?string, reason_ar: ?string}>
     */
    public function describe(): array
    {
        return array_map(function (string $key): array {
            $label = Channels::label($key);
            $why = $this->get($key)->unavailableBecause();

            return [
                'key' => $key,
                'name' => $label['en'],
                'name_ar' => $label['ar'],
                'available' => $why === null,
                'reason' => $why['en'] ?? null,
                'reason_ar' => $why['ar'] ?? null,
            ];
        }, Channels::ALL);
    }

    /**
     * The chosen channels that cannot carry anything, with the reason in the reader's language.
     *
     * @param  list<string>  $chosen
     * @return array<string, string>
     */
    public function refusalsFor(array $chosen, string $locale): array
    {
        $refusals = [];

        foreach ($chosen as $key) {
            $why = $this->get($key)->unavailableBecause();

            if ($why !== null) {
                $refusals[$key] = $locale === 'ar' ? $why['ar'] : $why['en'];
            }
        }

        return $refusals;
    }
}
