<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Ai\Routing\ModelAdvice;
use App\Models\ResearchBudget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\StrategyEvaluationCases;
use Tests\Support\TestsNamedInDocuments;
use Tests\TestCase;

/** The page on what research may cost and on how the answers of the adviser are tested says what the code does. */
final class WhatTheEvaluationAsksIsDescribedTest extends TestCase
{
    use RefreshDatabase;
    use TestsNamedInDocuments;

    private const PAGE = 'docs/v5/RESEARCH_BUDGET_AND_AI_EVALUATION.md';

    #[Test]
    public function every_question_to_the_adviser_stands_there_once_among_those_of_its_kind(): void
    {
        $page = $this->document(self::PAGE);
        $table = explode('### How it is run', explode('| Kind | Cases |', $page)[1])[0];
        preg_match_all('/^\| [A-Z][^|]+ \| ([\d, to]+) \|/m', $table, $rows);
        $told = array_map(static fn (string $cases): array => array_merge(...array_map(static function (string $one): array {
            $ends = array_map(intval(...), explode(' to ', trim($one)));

            return array_map(static fn (int $nth): string => sprintf('strategy-%02d', $nth), range($ends[0], end($ends)));
        }, explode(',', $cases))), $rows[1]);
        $asked = [];

        foreach (StrategyEvaluationCases::all() as $case) {
            $asked[$case['kind']][] = $case['id'];
        }

        $inOrder = static function (array $groups): array {
            $groups = array_map(static function (array $ids): array {
                sort($ids);

                return $ids;
            }, array_values($groups));
            sort($groups);

            return $groups;
        };
        self::assertSame($inOrder($asked), $inOrder($told));
        self::assertStringContainsString(sprintf('There are %d questions, and %d of them are cases of their own.', count(StrategyEvaluationCases::all()), count(StrategyEvaluationCases::own())), $page);
    }

    #[Test]
    public function what_a_model_is_proposed_by_and_what_a_used_up_budget_does_are_the_ones_of_the_code(): void
    {
        $page = $this->document(self::PAGE);
        self::assertStringContainsString('Measured in the last '.ModelAdvice::MOST_DAYS.' days.', $page);
        self::assertStringContainsString('At least '.ModelAdvice::LEAST_ANSWERS.' of each.', $page);
        self::assertStringContainsString('the comparison of models wants '.ModelAdvice::LEAST_ANSWERS.' answers of each', (string) preg_replace('/\s+/', ' ', $page));

        self::assertSame(1, preg_match('/^\| What follows when it is used up \| ([^.|]+)\./m', $page, $what));
        self::assertCount(count(ResearchBudget::WHEN_USED_UP), (array) preg_split('/, (?:or )?/', $what[1]));
        self::assertTrue(Schema::hasTable('ai_spend'), 'The one ledger it names.');
    }

    #[Test]
    public function every_command_and_every_test_it_names_is_there(): void
    {
        $page = $this->document(self::PAGE);
        preg_match_all('/`(premier:[a-z-]+)/', $page, $commands);
        self::assertNotEmpty($commands[1]);
        self::assertSame([], array_values(array_diff(array_unique($commands[1]), array_keys(Artisan::all()))));

        preg_match_all('/`([A-Z]\w+Test)`/', $page, $classes);
        self::assertGreaterThan(10, count($classes[1]));

        foreach (array_unique($classes[1]) as $class) {
            self::assertArrayHasKey($class.'.php', self::tests());
        }
    }
}
