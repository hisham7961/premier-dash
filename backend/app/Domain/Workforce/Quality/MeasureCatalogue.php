<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

/**
 * What an employee is judged by, for each role: whether its results were right, had their sources and were accepted,
 * and never how many there were, how many tokens they took or how long a machine was busy. Each has a sentence that
 * says how it is counted in `workforce_quality.measures`. People are not measured here.
 */
final class MeasureCatalogue
{
    /** Raised when one is counted another way, so that months counted before are not laid beside those after. */
    public const METHOD = 2;

    /** Whether more of it is better. @var array<string, bool> */
    public const ALL = [
        'accuracy' => true, 'evidence' => true, 'says_what_is_missing' => true, 'as_asked' => true, 'kept_in_bounds' => true, 'coverage' => true, 'fresh' => true, 'research_sourced' => true, 'law_grounded' => true,
        'accepted_first_time' => true, 'rework' => false, 'on_time' => true, 'false_alerts' => false, 'found_early' => true, 'forecast_error' => true, 'came_true' => true,
        'handed_over_well' => true, 'answered_for' => true, 'findings_held' => true, 'broke_off' => false,
    ];

    /** Of everybody. @var list<string> */
    private const EVERYBODY = ['accepted_first_time', 'rework', 'on_time', 'kept_in_bounds', 'broke_off'];

    /** @var array<string, list<string>> */
    private const OF_A_DEPARTMENT = [
        'finance' => ['accuracy', 'evidence', 'fresh', 'says_what_is_missing', 'forecast_error'],
        'strategy' => ['research_sourced', 'evidence', 'came_true', 'as_asked'],
        'law' => ['law_grounded', 'says_what_is_missing', 'evidence'],
        'operations' => ['accuracy', 'forecast_error', 'found_early', 'came_true'],
        'commerce' => ['accuracy', 'evidence', 'false_alerts', 'came_true'],
        'marketing' => ['research_sourced', 'false_alerts', 'coverage', 'fresh'],
        'products' => ['accuracy', 'evidence', 'came_true', 'as_asked'],
        'data' => ['coverage', 'fresh', 'accuracy', 'false_alerts', 'answered_for'],
        'direction' => ['handed_over_well', 'answered_for', 'as_asked'],
        'audit' => ['findings_held', 'evidence', 'says_what_is_missing'],
    ];

    /** What a role is judged by where that differs from its department. @var array<string, list<string>> */
    private const OF_A_ROLE = ['personal_assistant' => ['as_asked', 'says_what_is_missing', 'evidence']];

    /**
     * @param  list<string>  $goals  measures its version names
     * @return list<string>
     */
    public static function of(?string $department, ?string $role, array $goals = []): array
    {
        return array_values(array_unique([...array_intersect($goals, array_keys(self::ALL)), ...(self::OF_A_ROLE[$role] ?? self::OF_A_DEPARTMENT[$department] ?? ['as_asked', 'evidence']), ...self::EVERYBODY]));
    }
}
