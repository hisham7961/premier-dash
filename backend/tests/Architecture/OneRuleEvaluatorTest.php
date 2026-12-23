<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleInputs;
use App\Models\LegalRuleVersion;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * §2: one engine works out what a rule answers. A module that read an expression its own way would
 * sooner or later tell one company two things about the same duty.
 */
final class OneRuleEvaluatorTest extends TestCase
{
    /**
     * Those that go through the parts of an expression, and what for. None of them answers it.
     *
     * @var array<string, string>
     */
    private const READS_THE_PARTS = [
        'Domain/Ai/Research/RulesInBrief.php' => 'Tells a model how an expression is written.',
        'Domain/Legal/Packs/PackComparison.php' => 'Writes out the conditions of two versions, to show what changed between them.',
        'Domain/Legal/Rules/Ordering.php' => 'Says for the evaluator whether every way to break a tie comes to one answer.',
        'Domain/Legal/Rules/RuleGrammar.php' => 'Lists the parts for the form a rule is written in.',
        'Domain/Legal/Rules/RuleReach.php' => 'Says which companies a rule can speak about at all.',
        'Domain/Legal/Rules/RuleWords.php' => 'Puts an expression into a sentence.',
        'Domain/Legal/Simulation/LawfulPlanning.php' => 'Says of an answer the evaluator gave which of its inputs decided it.',
        'Http/Controllers/Api/V1/Legal/LegalRuleController.php' => 'Hands the list of parts to a client.',
    ];

    #[Test]
    public function an_answer_about_a_rule_is_made_by_one_class(): void
    {
        $made = array_keys(array_filter(self::code(), static fn (string $code): bool => preg_match('/new\s+\\\\?(?:[A-Za-z]+\\\\)*RuleVerdict\s*\(/', $code) === 1));

        // The verdict itself says "could not be evaluated", which is no answer.
        self::assertSame(['Domain/Legal/Rules/RuleEvaluator.php'], $made);
    }

    #[Test]
    public function whoever_goes_through_an_expression_says_what_for(): void
    {
        $parts = '/RuleExpression::(?:ALL|ANY|NOT|IN|ANY_IN|ALL_IN|ANY_RANKED_IN|ALL_RANKED_IN|OPERATORS|COMPARISONS)\b/';
        $found = array_keys(array_filter(self::code(), static fn (string $code): bool => preg_match($parts, $code) === 1));
        $found = array_values(array_diff($found, ['Domain/Legal/Rules/RuleEvaluator.php', 'Domain/Legal/Rules/RuleExpression.php']));
        sort($found);

        self::assertSame(array_keys(self::READS_THE_PARTS), $found, 'Ask RuleEvaluator for the answer. Whoever only draws or describes an expression is named here with what for.');
    }

    #[Test]
    public function the_same_question_about_the_same_version_has_one_answer_whoever_asks_and_in_whatever_order(): void
    {
        $version = (new LegalRuleVersion)->forceFill([
            'expression' => ['all' => [
                ['compare' => ['input' => 'turnover', 'op' => '>=', 'value' => '375000.01']],
                ['any' => [['in' => ['input' => 'activity', 'values' => ['trading', 'import']]], ['known' => ['input' => 'people']]]],
            ]],
            'inputs' => [
                'turnover' => ['type' => RuleInputs::DECIMAL, 'source' => RuleInputs::FROM_SUPPLIED, 'unit' => 'currency:AED'],
                'activity' => ['type' => RuleInputs::STRING, 'source' => RuleInputs::FROM_SUPPLIED],
                'people' => ['type' => RuleInputs::INTEGER, 'source' => RuleInputs::FROM_SUPPLIED],
            ],
        ]);

        foreach (['375000.01' => RuleEvaluator::YES, '375000.009999' => RuleEvaluator::NO] as $turnover => $answer) {
            $evidence = ['turnover' => ['value' => (string) $turnover, 'unit' => 'currency:AED'], 'activity' => 'import'];
            $verdict = $version->evaluate($evidence);

            self::assertSame($answer, $verdict->answer);
            self::assertSame($verdict->toArray(), $version->evaluate(array_reverse($evidence, true))->toArray());
            self::assertSame($verdict->toArray(), RuleEvaluator::evaluate($version->expression, $version->inputs, $evidence)->toArray());
        }

        $open = $version->evaluate(['activity' => 'import']);
        self::assertSame(RuleEvaluator::UNKNOWN, $open->answer);
        self::assertEqualsCanonicalizing(['turnover', 'people'], $open->missing);
    }

    /** @return array<string, string> what the application says without its comments, by path */
    private static function code(): array
    {
        $root = app_path();
        $code = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (str_ends_with((string) $file, '.php')) {
                $code[str_replace($root.'/', '', (string) $file)] = php_strip_whitespace((string) $file);
            }
        }

        ksort($code);

        return $code;
    }
}
