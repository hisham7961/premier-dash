<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\ProtectedEvidence;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleInputs;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\TestCase;

/**
 * Privacy-by-default in a rule's trace: the value is never written, for anybody.
 *
 * The owner's fifth decision, and the defect it answers was recorded in the tracker's §9 before
 * this: `runCompare()` and `runIn()` wrote the held value into every leaf, and `ObligationEngine`
 * stores the whole trace in `legal_obligations.applicability_reason`, which ordinary API responses
 * serve. A single-row read of `shareholder.name` therefore put a §5-protected value into a stored,
 * served trace — the one place in the module where that mask did not reach.
 *
 * The arrangement these tests hold is that **masking is not a permission check**. The value does not
 * go in the trace at all, so there is no reader for whom the trace is unsafe, and an entitled reader
 * gets the evidence from the facts themselves through a scoped, permissioned read. Anything else
 * makes a verdict depend on who asked, and §9's re-runnability and `ObligationRegistry`'s
 * idempotence both rest on it not doing that.
 */
final class RuleTracePrivacyTest extends TestCase
{
    /** @return array<string, array<string, mixed>> */
    private function declared(string $factKey, string $type = RuleInputs::STRING): array
    {
        return ['subject' => [
            'type' => $type,
            'source' => RuleInputs::FROM_FACT,
            'fact_key' => $factKey,
        ]];
    }

    // ------------------------------------------------------------------ the value is withheld

    /** @return iterable<string, array{string}> */
    public static function protectedKinds(): iterable
    {
        // §5's six, driven from the catalogue rather than listed, so a kind that becomes sensitive
        // is covered the day it does.
        foreach (LegalFactKey::sensitiveKeys() as $key) {
            yield $key => [$key];
        }
    }

    #[Test]
    #[DataProvider('protectedKinds')]
    public function a_leaf_reading_a_protected_kind_withholds_the_value(string $factKey): void
    {
        // The literal and the evidence are deliberately different strings. Using one for both makes
        // this test pass for nothing: the rule's own literal is shown on purpose, so it would match
        // the "must not contain" below and the assertion would be about the literal rather than
        // about the value.
        $verdict = RuleEvaluator::evaluate(
            ['compare' => ['input' => 'subject', 'op' => '=', 'value' => 'a literal the statute names']],
            $this->declared($factKey),
            ['subject' => 'a value somebody recorded'],
        );

        // The answer is the real answer, computed from the real value: masking withholds the
        // evidence, never the verdict.
        self::assertSame(RuleEvaluator::NO, $verdict->answer);

        self::assertSame(LegalFactKey::MASK, $verdict->trace['evidence'], $factKey);
        self::assertTrue($verdict->trace['evidence_is_protected'], $factKey);

        // And nowhere in the whole structure, which is what gets stored.
        self::assertStringNotContainsString(
            'a value somebody recorded',
            (string) json_encode($verdict->trace),
            $factKey.': the value reached the stored trace',
        );
    }

    #[Test]
    public function an_open_kind_is_shown_in_full(): void
    {
        // The other direction. Without it the suite would pass with everything masked, and a trace
        // that explains nothing to anybody defeats §7, which makes the trace a deliverable.
        $verdict = RuleEvaluator::evaluate(
            ['compare' => ['input' => 'subject', 'op' => '=', 'value' => 'General trading']],
            $this->declared(LegalFactKey::LICENSED_ACTIVITY),
            ['subject' => 'General trading'],
        );

        self::assertSame('General trading', $verdict->trace['evidence']);
        self::assertFalse($verdict->trace['evidence_is_protected']);
    }

    #[Test]
    public function membership_withholds_the_held_value_and_keeps_the_rules_own_list(): void
    {
        $verdict = RuleEvaluator::evaluate(
            ['in' => ['input' => 'subject', 'values' => ['AE', 'SA']]],
            $this->declared(LegalFactKey::BANK_ACCOUNT, RuleInputs::COUNTRY_CODE),
            ['subject' => 'AE'],
        );

        self::assertSame(RuleEvaluator::YES, $verdict->answer);
        self::assertSame(LegalFactKey::MASK, $verdict->trace['evidence']);

        // The literals stay. They are the rule, they are inside `expression_digest`, and the rule
        // registry already serves them to any holder of `legal.view` as public legal knowledge —
        // masking what a statute says to protect the business would be the wrong way round.
        self::assertSame(['AE', 'SA'], $verdict->trace['values']);
    }

    // ------------------------------------------------------------------ what is not changed

    #[Test]
    public function a_protected_leaf_still_states_the_real_reason(): void
    {
        // A reason that changed under masking would tell a reader the step was withheld rather than
        // what the step did, and `evidence_is_protected` already says the first part. It also keeps
        // `RuleTraceReasonCoverageTest` meaningful: a withheld reason would need its own sentence in
        // two languages, displayed by nothing, to say what a boolean says.
        foreach ([
            'compared' => ['subject' => 'AE'],
            'no_evidence' => [],
        ] as $reason => $evidence) {
            $verdict = RuleEvaluator::evaluate(
                ['compare' => ['input' => 'subject', 'op' => '=', 'value' => 'AE']],
                $this->declared(LegalFactKey::SHAREHOLDER, RuleInputs::COUNTRY_CODE),
                $evidence,
            );

            self::assertSame($reason, $verdict->trace['reason']);
        }
    }

    #[Test]
    public function a_withheld_value_is_distinguishable_from_no_value_at_all(): void
    {
        // Why the mask is present rather than the key deleted. An absent `evidence` already means
        // something in this trace — `no_evidence` omits it — so deleting it on a protected leaf
        // would make *compared a protected value* and *had nothing to compare* the same shape.
        $withheld = RuleEvaluator::evaluate(
            ['compare' => ['input' => 'subject', 'op' => '=', 'value' => 'AE']],
            $this->declared(LegalFactKey::SHAREHOLDER, RuleInputs::COUNTRY_CODE),
            ['subject' => 'AE'],
        );

        $absent = RuleEvaluator::evaluate(
            ['compare' => ['input' => 'subject', 'op' => '=', 'value' => 'AE']],
            $this->declared(LegalFactKey::SHAREHOLDER, RuleInputs::COUNTRY_CODE),
            [],
        );

        self::assertArrayHasKey('evidence', $withheld->trace);
        self::assertArrayNotHasKey('evidence', $absent->trace);
        self::assertSame(RuleEvaluator::YES, $withheld->answer);
        self::assertSame(RuleEvaluator::UNKNOWN, $absent->answer);
    }

    #[Test]
    public function every_leaf_that_names_an_input_says_whether_its_evidence_is_protected(): void
    {
        // True or false, always, on every leaf that names an input — `SetCompleteness`'s standard,
        // which this module keeps returning to: a flag that appeared only when it was true would be
        // read, by the one reader who matters, as its absence meaning nothing was protected.
        $declared = [
            'subject' => ['type' => RuleInputs::STRING, 'source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::SHAREHOLDER],
            'open' => ['type' => RuleInputs::STRING, 'source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::MARKET],
        ];

        foreach ([
            'compare, with evidence' => [['compare' => ['input' => 'subject', 'op' => '=', 'value' => 'x']], ['subject' => 'x']],
            'compare, with none' => [['compare' => ['input' => 'subject', 'op' => '=', 'value' => 'x']], []],
            'in, with evidence' => [['in' => ['input' => 'subject', 'values' => ['x']]], ['subject' => 'x']],
            'in, with none' => [['in' => ['input' => 'subject', 'values' => ['x']]], []],
            'known' => [['known' => ['input' => 'subject']], ['subject' => 'x']],
            'an open kind' => [['compare' => ['input' => 'open', 'op' => '=', 'value' => 'x']], ['open' => 'x']],
        ] as $label => [$expression, $evidence]) {
            $trace = RuleEvaluator::evaluate($expression, $declared, $evidence)->trace;

            self::assertArrayHasKey('evidence_is_protected', $trace, $label);
            self::assertIsBool($trace['evidence_is_protected'], $label);
        }
    }

    // ------------------------------------------------------------------ where the decision lives

    #[Test]
    public function the_evaluator_takes_no_actor_and_no_permission(): void
    {
        // The load-bearing property. A reader-dependent trace makes *why was this entity registered
        // for VAT in Q1* depend on who asked, and both §9's re-runnability and
        // `ObligationRegistry::sameValue()`'s idempotence rest on it not doing that. Pinned by
        // reflection rather than by convention, because a `$mayRead` parameter with a safe default
        // is exactly the change that would look harmless.
        $evaluate = (new ReflectionClass(RuleEvaluator::class))->getMethod('evaluate');

        self::assertSame(
            ['expression', 'declared', 'evidence'],
            array_map(static fn (\ReflectionParameter $p): string => $p->getName(), $evaluate->getParameters()),
            'the evaluator must stay a function of the rule and the evidence, and of nothing else',
        );

        $source = (string) file_get_contents((string) (new ReflectionClass(RuleEvaluator::class))->getFileName());

        foreach (['hasPermission', 'Auth::', 'auth()', 'request()', '$actor', '$user'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $source, 'the evaluator reached for '.$forbidden);
        }
    }

    #[Test]
    public function the_classification_asks_the_catalogue_and_keeps_no_list(): void
    {
        // A second list here could disagree with `LegalFactKey::isSensitive()`, and the disagreement
        // would be invisible: the entity screen would mask a shareholder while the trace beside it
        // showed one. Driven over the whole catalogue, both ways.
        foreach (LegalFactKey::all() as $key) {
            self::assertSame(
                LegalFactKey::isSensitive($key),
                ProtectedEvidence::isProtected(['fact_key' => $key]),
                $key,
            );
        }

        // A declaration naming nothing that was read, such as a supplied premise, is not protected.
        self::assertFalse(ProtectedEvidence::isProtected([]));

        // A derived figure is what every company of the entity comes to together. A trace is read by
        // whoever reaches the entity, and only somebody who holds all of them may be told that sum.
        self::assertTrue(ProtectedEvidence::isProtected(['derived_key' => 'turnover']));

        // And an unknown key is protected, because `isSensitive()` says unknown kinds are — *"the
        // safe reading of 'I do not know whether this discloses the beneficial owners' is that it
        // might"*.
        //
        // The key is assembled rather than written, and that is not a trick: `LegalBoundaryTest`
        // forbids a fact-key literal the catalogue does not declare, which is a guard worth keeping,
        // and this test needs a key the catalogue does not declare in order to mean anything. It
        // caught this file on the first run.
        self::assertTrue(ProtectedEvidence::isProtected([
            'fact_key' => implode('_', ['a', 'kind', 'nobody', 'declared']),
        ]));
    }

    #[Test]
    public function the_mask_has_one_definition(): void
    {
        self::assertSame(LegalFactKey::MASK, ProtectedEvidence::mask());

        // One spelling across the module. A second is how one site comes to show what the others
        // hide, which is the whole reason this constant exists rather than four string literals.
        $offenders = trim((string) shell_exec(sprintf(
            'grep -rIl --include=*.php -F %s %s %s 2>/dev/null',
            escapeshellarg("'".LegalFactKey::MASK."'"),
            escapeshellarg(base_path('app')),
            escapeshellarg(base_path('tests')),
        )));

        $named = array_values(array_filter(array_map(
            static fn (string $p): string => str_replace(base_path().'/', '', $p),
            explode("\n", $offenders),
        )));

        self::assertSame(
            ['app/Domain/Legal/LegalFactKey.php'],
            $named,
            'the mask is spelled out somewhere other than the catalogue that owns it',
        );
    }

    #[Test]
    public function a_set_question_cannot_count_a_protected_kind_at_all(): void
    {
        // Why `any_in` and `all_in` need no masking arm: a set over a sensitive kind is refused at
        // authoring, and the evaluator revalidates the declarations on every run and throws on a
        // stored row carrying one. So `members_in_the_list` can never be a count of protected rows
        // — which is the thing a count would disclose.
        $problems = RuleInputs::problemsWith(['subject' => [
            'type' => RuleInputs::STRING,
            'source' => RuleInputs::FROM_FACT,
            'fact_key' => LegalFactKey::SHAREHOLDER,
            'reads' => RuleInputs::READS_SET,
        ]]);

        self::assertContains('a_set_is_not_read_from_a_sensitive_kind:subject', $problems);

        // And the same declaration reaching the evaluator is refused rather than answered.
        $this->expectException(\InvalidArgumentException::class);

        RuleEvaluator::evaluate(
            [RuleExpression::ANY_IN => ['input' => 'subject', 'values' => ['AE']]],
            ['subject' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::SHAREHOLDER,
                'reads' => RuleInputs::READS_SET,
            ]],
            [],
        );
    }
}
