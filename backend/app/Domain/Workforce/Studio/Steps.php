<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Studio;

use App\Domain\Workforce\Staff\StaffPlaces;

/** The steps in which an employee is written down: what is said in each, and to which one something that is missing belongs. */
final class Steps
{
    private const TERMS = [
        'who' => [], 'where' => ['activities', 'brands'], 'duties' => ['duties', 'goals'], 'skills' => ['skills', 'sources', 'permissions'], 'level' => ['level', 'may_begin', 'limits'],
        'costs' => ['budget', 'model'], 'rhythm' => ['schedules', 'triggers'], 'results' => ['results'], 'voice' => ['language', 'tone', 'instructions'], 'training' => ['training', 'review', 'escalate_to'],
    ];

    /** What belongs to a step by its key. What is named nowhere is about its place. */
    private const PROBLEMS = [
        'who' => ['name_it', 'words_too_long', 'name_of_a_colleague', 'name_is_taken', 'look_not_known', 'say_whose_assistant', 'has_an_assistant_already', 'officer_is_here_already'],
        'duties' => ['name_its_duties', 'line_without_words', 'line_too_long', 'measure_not_known', 'target_not_a_number', 'list_too_long'],
        'skills' => ['name_a_skill', 'skill_is_not_there', 'skill_not_known', 'permission_not_known', 'permission_is_for_people_only', 'source_not_known', 'skill_has_changed'],
        'level' => ['level_not_known', 'begins_nothing_at_this_level', 'act_not_known', 'limit_out_of_bounds'],
        'costs' => ['budget_not_an_amount', 'budget_without_currency', 'budget_out_of_order', 'model_not_known'],
        'rhythm' => ['schedule_not_understood', 'trigger_not_understood'],
        'results' => ['result_not_understood'],
        'voice' => ['instructions_too_long', 'a_secret_in_the_words', 'words_give_no_right', 'language_not_known', 'tone_not_known'],
        'training' => ['training_not_understood', 'review_not_known', 'sensitive_work_is_looked_at_by_a_person'],
    ];

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::TERMS);
    }

    /** @return list<string> */
    public static function terms(string $step): array
    {
        return self::TERMS[$step];
    }

    /** @return list<string> columns of the employee or of its place */
    public static function words(string $step): array
    {
        return match ($step) {
            'who' => ['name_en', 'name_ar', 'title_en', 'title_ar', 'about_en', 'about_ar', 'look'],
            'where' => StaffPlaces::KEYS,
            default => [],
        };
    }

    public static function ofTerm(string $term): string
    {
        return (string) array_find_key(self::TERMS, static fn (array $terms): bool => in_array($term, $terms, true));
    }

    public static function ofProblem(string $problem): string
    {
        return array_find_key(self::PROBLEMS, static fn (array $these): bool => in_array($problem, $these, true)) ?? 'where';
    }
}
