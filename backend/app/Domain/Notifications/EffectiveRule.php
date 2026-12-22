<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Notifications\Channels\Channels;
use Carbon\CarbonImmutable;

/**
 * The settings that actually apply to one person, one company and one alert type.
 *
 * Resolved from the rule rows by precedence; see RuleResolver. Everything is already
 * decided by the time the dispatcher sees it, so the dispatcher never has to reason about
 * which row won.
 */
final readonly class EffectiveRule
{
    /**
     * @param  list<string>  $channels
     */
    public function __construct(
        public bool $enabled,
        public array $channels,
        public ?string $thresholdAmount,
        public ?string $thresholdCurrency,
        public ?string $thresholdQty,
        public ?int $thresholdDays,
        public ?string $quietHoursStart,
        public ?string $quietHoursEnd,
        public int $maxPerDay,
    ) {}

    public function wantsPush(): bool
    {
        return in_array(Channels::PUSH, $this->channels, true);
    }

    /**
     * The channels that leave the application: everything this person chose except the inbox.
     *
     * @return list<string>
     */
    public function outwardChannels(): array
    {
        return array_values(array_diff($this->channels, [Channels::IN_APP]));
    }

    public function wantsInApp(): bool
    {
        // An alert with no in-app record would be a push nobody can go back and read, so
        // the in-app row is written whatever the channels say. The channel list decides
        // whether a push goes out on top of it.
        return true;
    }

    /**
     * Whether the given local time falls inside the quiet window.
     *
     * The window may wrap midnight — 22:00 to 07:00 is the default — so a plain "between"
     * comparison would be wrong for most of the night.
     */
    public function isQuietAt(CarbonImmutable $localTime): bool
    {
        if ($this->quietHoursStart === null || $this->quietHoursEnd === null) {
            return false;
        }

        $now = $localTime->format('H:i');
        $start = substr($this->quietHoursStart, 0, 5);
        $end = substr($this->quietHoursEnd, 0, 5);

        if ($start === $end) {
            return false;
        }

        return $start < $end
            ? ($now >= $start && $now < $end)
            : ($now >= $start || $now < $end);
    }
}
