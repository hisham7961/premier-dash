<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Office;

/**
 * Which question of the owner a page of the center answers, and which matter it is about.
 *
 * It goes by the address something leads to, which is the map of the center, so it knows no part by name. What
 * leads out of the center leads into the business.
 */
final class WhereItBelongs
{
    public const INSIDE = 'inside';

    public const OUTSIDE = 'outside';

    public const NEXT = 'next';

    public const TODO = 'todo';

    /** In the order in which the owner asks them. */
    public const QUESTIONS = [self::INSIDE, self::OUTSIDE, self::NEXT, self::TODO];

    public const PERFORMANCE = 'performance';

    public const COMPETITORS = 'competitors';

    public const OPPORTUNITIES = 'opportunities';

    public const PLANS = 'plans';

    public const REST = 'rest';

    /** The first word after `/strategy`, the question it answers and the matter it is about. */
    private const MAP = [
        '' => [self::INSIDE, self::REST], 'health' => [self::INSIDE, self::PLANS], 'briefing' => [self::INSIDE, self::REST], 'briefings' => [self::INSIDE, self::REST], 'office' => [self::INSIDE, self::REST],
        'onboarding' => [self::INSIDE, self::REST], 'knowledge' => [self::INSIDE, self::REST], 'assets' => [self::INSIDE, self::REST], 'brands' => [self::INSIDE, self::REST],

        'research' => [self::OUTSIDE, self::REST], 'finds' => [self::OUTSIDE, self::REST], 'coverage' => [self::OUTSIDE, self::REST], 'sources' => [self::OUTSIDE, self::REST], 'watchlists' => [self::OUTSIDE, self::REST],
        'watched' => [self::OUTSIDE, self::REST], 'presence' => [self::OUTSIDE, self::REST], 'channels' => [self::OUTSIDE, self::REST], 'reputation' => [self::OUTSIDE, self::REST], 'brand-score' => [self::OUTSIDE, self::REST],
        'competitors' => [self::OUTSIDE, self::COMPETITORS], 'comparisons' => [self::OUTSIDE, self::COMPETITORS], 'changes' => [self::OUTSIDE, self::COMPETITORS],

        'markets' => [self::NEXT, self::OPPORTUNITIES], 'gaps' => [self::NEXT, self::OPPORTUNITIES], 'expansion' => [self::NEXT, self::OPPORTUNITIES], 'pipeline' => [self::NEXT, self::OPPORTUNITIES],
        'opportunities' => [self::NEXT, self::OPPORTUNITIES], 'papers' => [self::NEXT, self::OPPORTUNITIES], 'partners' => [self::NEXT, self::OPPORTUNITIES], 'capital-options' => [self::NEXT, self::OPPORTUNITIES],
        'portfolio' => [self::NEXT, self::OPPORTUNITIES], 'guardians' => [self::NEXT, self::PERFORMANCE], 'incidents' => [self::NEXT, self::PERFORMANCE], 'forecasts' => [self::NEXT, self::PERFORMANCE],

        'plans' => [self::TODO, self::PLANS], 'objectives' => [self::TODO, self::PLANS], 'initiatives' => [self::TODO, self::PLANS], 'analyses' => [self::TODO, self::PLANS], 'remediation' => [self::TODO, self::PLANS],
        'war-room' => [self::TODO, self::PLANS], 'decisions' => [self::TODO, self::PLANS], 'accountability' => [self::TODO, self::PLANS],
        'workspace' => [self::TODO, self::REST], 'officer' => [self::TODO, self::REST], 'budget' => [self::TODO, self::REST], 'settings' => [self::TODO, self::REST],
    ];

    public static function question(?string $link): string
    {
        return self::at($link)[0];
    }

    public static function matter(?string $link): string
    {
        return self::at($link)[1];
    }

    /** @return list<string> the words after `/strategy` it knows, for the test that lays them beside the map of the center */
    public static function known(): array
    {
        return array_map(strval(...), array_keys(self::MAP));
    }

    /** @return array{0: string, 1: string} */
    private static function at(?string $link): array
    {
        $path = explode('/', trim((string) parse_url((string) $link, PHP_URL_PATH), '/'));

        return match ($path[0]) {
            'strategy' => self::MAP[$path[1] ?? ''] ?? [self::OUTSIDE, self::REST],
            'legal' => [self::NEXT, self::REST],
            '' => [self::INSIDE, self::REST],
            default => [self::INSIDE, self::PERFORMANCE],
        };
    }
}
