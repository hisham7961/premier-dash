<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Recovery;

/**
 * What the platform does when something goes wrong, line by line, as it is carried out: what is told, what goes on by
 * itself and what waits for a person. `Tests\Feature\Workforce\Recovery\WhatIsDoneTest` has a test for each line, and
 * `workforce_ops.recovery` the words.
 */
final class WhatIsDone
{
    /** @var array<string, array{by_itself: bool, whys: list<string>, asks: string}> what `asks` names is who has the next word */
    public const TABLE = [
        // Results are worked out from records. Words of a model are left out and said to be missing; nobody is asked in its place that was not approved.
        'model_does_not_answer' => ['by_itself' => true, 'whys' => ['provider_does_not_answer', 'no_words_that_fit'], 'asks' => 'nobody'],
        'data_missing_or_old' => ['by_itself' => false, 'whys' => ['needs_input', 'too_old', 'not_enough_data'], 'asks' => 'responsible'],
        'failed' => ['by_itself' => true, 'whys' => AfterAFailure::OF_THE_MOMENT, 'asks' => 'responsible'],
        'results_disagree' => ['by_itself' => false, 'whys' => ['figures_disagree'], 'asks' => 'reviewer'],
        'late_or_held_up_by_another' => ['by_itself' => false, 'whys' => ['after_another', 'what_it_needs_failed', 'what_it_needs_was_called_off'], 'asks' => 'manager'],
        'over_the_budget' => ['by_itself' => false, 'whys' => ['no_budget', 'budget_spent'], 'asks' => 'whoever_sets_budgets'],
        'quality_fails_again' => ['by_itself' => false, 'whys' => ['sent_back'], 'asks' => 'whoever_may_stop'],
        'worker_or_server_stopped' => ['by_itself' => true, 'whys' => ['the_worker_stopped', 'out_of_time'], 'asks' => 'nobody'],
    ];

    /** @return list<array{key: string, by_itself: bool, asks: string, what: array{en: string, ar: string}, done: array{en: string, ar: string}}> */
    public static function told(): array
    {
        $say = static fn (string $key): array => ['en' => (string) __('workforce_ops.recovery.'.$key, [], 'en'), 'ar' => (string) __('workforce_ops.recovery.'.$key, [], 'ar')];

        return array_map(static fn (string $key, array $line): array => ['key' => $key, 'by_itself' => $line['by_itself'], 'asks' => $line['asks'], 'what' => $say($key.'.what'), 'done' => $say($key.'.done')], array_keys(self::TABLE), self::TABLE);
    }
}
