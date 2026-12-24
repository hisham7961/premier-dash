<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile;

use InvalidArgumentException;

/** What a profile is wanted for, and which of its sections that takes. */
final class Purpose
{
    public const RESEARCH = 'research';

    public const MATCHING = 'matching';

    public const COMPARISON = 'comparison';

    public const PRESENCE = 'presence';

    public const MARKET = 'market';

    public const OPPORTUNITY = 'opportunity';

    public const AUTOPILOT = 'autopilot';

    public const PLANNING = 'planning';

    public const BOARD = 'board';

    /**
     * Without the first list nothing can be said to be about this company. Without the second it can, and
     * what comes of it is broad and says so.
     *
     * @var array<string, array{0: list<string>, 1: list<string>}>
     */
    private const TAKES = [
        self::RESEARCH => [[Section::ACTIVITIES], [Section::BRANDS, Section::OFFERS, Section::MARKETS, Section::GOALS]],
        self::MATCHING => [[Section::ACTIVITIES, Section::OFFERS, Section::MARKETS], [Section::BRANDS, Section::SEGMENTS, Section::CHANNELS]],
        self::COMPARISON => [[Section::OFFERS, Section::MARKETS], [Section::BRANDS, Section::SEGMENTS, Section::CHANNELS]],
        self::PRESENCE => [[Section::ASSETS], [Section::BRANDS, Section::POSITIONING, Section::MARKETS]],
        self::MARKET => [[Section::ACTIVITIES, Section::OFFERS], [Section::MARKETS, Section::GOALS, Section::LIMITS]],
        self::OPPORTUNITY => [[Section::ACTIVITIES, Section::OFFERS, Section::MARKETS], [Section::GOALS, Section::LIMITS]],
        self::AUTOPILOT => [[Section::ACTIVITIES], [Section::GOALS, Section::LIMITS]],
        self::PLANNING => [[Section::ACTIVITIES, Section::GOALS], [Section::OFFERS, Section::MARKETS, Section::LIMITS]],
        self::BOARD => [[Section::ACTIVITIES, Section::GOALS], [Section::OFFERS, Section::MARKETS, Section::LIMITS]],
    ];

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::TAKES);
    }

    /** @return list<string> */
    public static function cannotDoWithout(string $purpose): array
    {
        return self::takes($purpose)[0];
    }

    /** @return list<string> */
    public static function isBroadWithout(string $purpose): array
    {
        return self::takes($purpose)[1];
    }

    /** @return array{0: list<string>, 1: list<string>} */
    private static function takes(string $purpose): array
    {
        return self::TAKES[$purpose] ?? throw new InvalidArgumentException("Nothing says what '{$purpose}' takes of a profile.");
    }
}
