<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleVerdict;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Every reason the engine can write into a trace has a sentence, in both languages.
 *
 * §7 makes the trace a deliverable: a reader asking *why am I registered for VAT* is owed the state
 * of every condition. A trace node carries a machine key, and a key with no sentence behind it
 * reaches that reader as a bare `no_member_is_in_the_list_but_the_record_is_open` — which is worse
 * than silence, because it looks like a defect in the answer rather than a gap in the dictionary.
 *
 * Nothing in PHP connects the two. The reasons are string literals inside `RuleEvaluator`'s arms,
 * and the sentences are rows in two language files; a reason added without a sentence is invisible
 * until somebody opens the one obligation that used that branch. Read off the source for the reason
 * `DataQualityCoverageTest` and `DerivedFigureCoverageTest` do: the reasons are private to the
 * methods that emit them, and exposing them as a constant to be checked would widen the class's
 * surface to satisfy a test.
 *
 * **Arabic is the product's default language**, so parity is not a courtesy here: a missing Arabic
 * sentence is a missing sentence for the primary audience. Until this file existed nothing held the
 * two legal dictionaries in step at all.
 */
final class RuleTraceReasonCoverageTest extends TestCase
{
    /** @return list<string> */
    private function reasonsTheEngineCanEmit(): array
    {
        // Two classes, not one. `RuleEvaluator` builds every trace a rule produces, and
        // `RuleVerdict` builds the one a rule that could not be run produces — which the first
        // version of this file did not read, so that reason had no sentence and nothing said so.
        $source = '';

        foreach ([RuleEvaluator::class, RuleVerdict::class] as $class) {
            $source .= (string) file_get_contents((string) (new ReflectionClass($class))->getFileName());
        }

        // A reason is written three ways in this engine and all three must be found, or the test
        // holds less than it claims to: a plain `'reason' => 'compared'`, a ternary
        // (`$answer === null ? 'unknown_comparison' : 'compared'`), and a `match (true)` whose arms
        // each yield one. Every one of them is written on a single line except the `match`, which
        // runs to its closing brace — so the span is the line, or the block, and every string
        // literal inside it is a reason. Bounding it any more loosely runs past the end of the
        // expression and picks up whatever is written next, which is how this test first passed
        // while finding `answer`.
        $reasons = [];

        foreach (explode("'reason' => ", $source) as $index => $tail) {
            if ($index === 0) {
                continue;
            }

            $span = str_starts_with($tail, 'match (')
                ? substr($tail, 0, (int) strpos($tail, "\n            },"))
                : substr($tail, 0, (int) strpos($tail, "\n"));

            preg_match_all("/'([a-z_]+)'/", $span, $found);

            foreach ($found[1] as $reason) {
                $reasons[] = $reason;
            }

            // A reason may be written as a constant rather than a literal, and `RuleVerdict` writes
            // one that way. The first version of this read literals only, so that reason had no
            // sentence and this test passed anyway — which is the failure mode the whole file exists
            // to prevent, found in the file itself.
            preg_match_all('/(?:self|RuleVerdict|RuleEvaluator)::([A-Z][A-Z0-9_]*)/', $span, $named);

            foreach ($named[1] as $constant) {
                // The three answers are never reasons. They appear inside a reason's own expression
                // — `runBranch()` asks `$answer === self::UNKNOWN` to choose between two reasons —
                // and reading them as reasons would demand sentences for `yes`, `no` and `unknown`
                // that nothing would ever display.
                if (in_array($constant, ['YES', 'NO', 'UNKNOWN', 'ANSWERS'], true)) {
                    continue;
                }

                foreach ([RuleVerdict::class, RuleEvaluator::class] as $class) {
                    if (defined($class.'::'.$constant)) {
                        $value = constant($class.'::'.$constant);

                        if (is_string($value)) {
                            $reasons[] = $value;
                        }

                        break;
                    }
                }
            }
        }

        sort($reasons);

        return array_values(array_unique($reasons));
    }

    #[Test]
    public function the_engine_emits_the_reasons_this_test_thinks_it_does(): void
    {
        // A guard on the guard. An extractor that silently stops matching leaves a coverage test
        // that passes while checking nothing, so the list is pinned whole rather than counted —
        // and it is pinned here rather than read from a constant, because a constant the engine and
        // the test shared would make them agree by construction instead of by inspection.
        //
        // One of each shape is in this list on purpose: `always` is a plain literal, `compared`
        // comes out of a ternary, and the three set reasons come out of a `match (true)`. A span
        // bounded too loosely also fails here, by finding something that is not a reason.
        self::assertSame([
            'a_child_is_unknown',
            'a_member_is_in_the_list',
            'a_member_is_outside_the_list',
            'always',
            'an_unrecorded_row_would_change_this',
            'compared',
            'every_admissible_selection_agrees_despite_the_tie',
            'every_child_agrees',
            'every_member_is_in_the_list_and_the_record_is_closed',
            'every_member_is_in_the_list_but_the_record_is_open',
            'incomparable',
            'knowledge',
            'membership',
            'negated',
            'no_evidence',
            'no_member_is_in_the_list_and_the_record_is_closed',
            'no_member_is_in_the_list_but_the_record_is_open',
            'settled_by_a_child',
            'the_order_is_tied_where_the_rule_cuts_it',
            'the_order_rests_on_rows_nobody_promised_were_all_of_them',
            'the_selection_is_settled',
            // Declared in `RuleVerdict` rather than in an arm of the evaluator, which is exactly
            // what reading both classes is here to notice.
            'the_stored_rule_could_not_be_evaluated',
            'unknown_comparison',
            'unknown_operator',
        ], $this->reasonsTheEngineCanEmit());
    }

    #[Test]
    public function no_sentence_is_written_for_a_reason_the_engine_cannot_emit(): void
    {
        // The other direction, which matters because a dictionary with rows nothing reaches is a
        // dictionary a translator spends time on for nothing — and because a reason *renamed* in
        // the engine leaves its old sentence behind, where it reads as proof the rename was
        // finished.
        /** @var array<string, mixed> $en */
        $en = require dirname(__DIR__, 2).'/lang/en/legal.php';

        $sentences = array_map(
            static fn (string $key): string => substr($key, strlen('rule_trace_')),
            array_values(preg_grep('/^rule_trace_/', array_keys($en)) ?: []),
        );

        sort($sentences);

        // Both directions in one assertion: a reason with no sentence reaches a reader as a machine
        // key, and a sentence with no reason is either a translator's wasted hour or the leftover of
        // a rename that was never finished.
        self::assertSame($this->reasonsTheEngineCanEmit(), $sentences);
    }

    #[Test]
    public function every_reason_has_a_sentence_in_english_and_in_arabic(): void
    {
        /** @var array<string, mixed> $en */
        $en = require dirname(__DIR__, 2).'/lang/en/legal.php';
        /** @var array<string, mixed> $ar */
        $ar = require dirname(__DIR__, 2).'/lang/ar/legal.php';

        foreach ($this->reasonsTheEngineCanEmit() as $reason) {
            self::assertArrayHasKey('rule_trace_'.$reason, $en, $reason.' has no English sentence');
            self::assertArrayHasKey('rule_trace_'.$reason, $ar, $reason.' has no Arabic sentence');
        }
    }

    #[Test]
    public function the_two_legal_dictionaries_hold_the_same_keys(): void
    {
        /** @var array<string, mixed> $en */
        $en = require dirname(__DIR__, 2).'/lang/en/legal.php';
        /** @var array<string, mixed> $ar */
        $ar = require dirname(__DIR__, 2).'/lang/ar/legal.php';

        self::assertSame([], array_values(array_diff(array_keys($en), array_keys($ar))), 'missing from Arabic');
        self::assertSame([], array_values(array_diff(array_keys($ar), array_keys($en))), 'missing from English');
    }
}
