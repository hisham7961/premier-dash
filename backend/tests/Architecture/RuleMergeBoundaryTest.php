<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Approvals\ApprovalOperation;
use App\Models\LegalRuleMergeReview;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Nothing merges two rules on a resemblance — V4 §15's R15.12.
 *
 * §15 verbatim: "do not treat similar rules as identical without review", and R15.12 asks for "an
 * architecture or unit test [that] asserts no path merges on a similarity score alone". This is it.
 *
 * Merging is done by writing `legal_rules.obligation_identity`: two rules carrying the same one
 * produce one obligation. So the question "can anything merge on a score?" is exactly the question
 * "what writes that column?", and there are meant to be two answers and no others — a curator
 * typing it when the rule is created or amended, through `LegalRuleRegistry`, and a reviewer
 * approving a proposal, through `RuleMergeReviews`.
 *
 * The failure this rules out is specific and plausible: a nightly job, a seeder or an AI tool that
 * notices two rules with near-identical titles and sets the identity itself. Every entity in the
 * jurisdiction would stop owing one of the two filings, with nothing on any screen saying a machine
 * decided that — §4's false clean bill, and §35's "an AI suggestion is not law", in one write.
 */
final class RuleMergeBoundaryTest extends TestCase
{
    /** The two classes allowed to write the column, and nothing else. */
    private const WRITERS = [
        'app/Domain/Legal/LegalRuleRegistry.php',
        'app/Domain/Legal/Rules/RuleMergeReviews.php',
    ];

    #[Test]
    public function only_the_registry_and_an_approved_review_write_the_merge_identity(): void
    {
        $offenders = [];

        foreach ($this->phpFiles(base_path('app')) as $path => $source) {
            if (in_array($path, self::WRITERS, true)) {
                continue;
            }

            /*
             * Reading it is fine and has to be: the engine reads it to build the obligation key, the
             * controllers show a curator what a rule declares, and the validator names it to accept
             * one. What is refused is a *write* — the column inside the array handed to `forceFill`,
             * `update`, `create`, `updateOrCreate` or `fill`.
             *
             * Matched as "a write verb, then this column before the statement ends", which is what
             * an assignment to it actually looks like in this codebase. A reader's `=> $rule->...`
             * is on the other side of the arrow and does not match.
             */
            if (preg_match(
                "/->(?:forceFill|fill|update|create|updateOrCreate)\s*\(\s*\[[^\]]*'obligation_identity'\s*=>/s",
                $source,
            ) === 1) {
                $offenders[] = $path;
            }
        }

        self::assertSame([], $offenders, implode("\n", $offenders)."\nwrites the merge identity");
    }

    #[Test]
    public function the_review_cannot_decide_itself(): void
    {
        /*
         * The other half: a review is decided by a person holding `legal.approve_rules`, through an
         * approval that needs a second one. A model may raise the pair and may not decide it, which
         * is why `raised_by_kind` exists at all.
         */
        $source = (string) file_get_contents(app_path('Domain/Legal/Rules/RuleMergeReviews.php'));

        self::assertStringContainsString('$this->approvals->consume(', $source, 'approving a merge consumes an approval');
        self::assertStringNotContainsString('similarity', $source, 'nothing here scores a resemblance');
        self::assertStringNotContainsString('levenshtein', $source);
        self::assertStringNotContainsString('similar_text', $source);
    }

    #[Test]
    public function the_merge_approval_needs_a_second_person_and_a_qualified_reviewer(): void
    {
        // Unlike activating a single rule version, which says what one rule requires. This says two
        // rules are one question, and getting it wrong removes a filing from every entity in the
        // jurisdiction at once.
        self::assertTrue(
            ApprovalOperation::needsASecondPerson(ApprovalOperation::RULE_MERGE),
            'a merge is not a one-person decision',
        );
        self::assertTrue(
            ApprovalOperation::needsAQualifiedReviewer(ApprovalOperation::RULE_MERGE),
            'and not an unqualified one',
        );
        self::assertTrue(
            ApprovalOperation::isSingleUse(ApprovalOperation::RULE_MERGE),
            'one approval merges one pair',
        );
        self::assertSame(
            'legal.approve_rules',
            ApprovalOperation::permissionFor(ApprovalOperation::RULE_MERGE),
        );
    }

    #[Test]
    public function a_model_may_raise_a_pair_and_may_not_be_recorded_as_deciding_one(): void
    {
        // §7's line, on the table: `ai_proposed` is a way a review is *raised*. Nothing anywhere
        // records it as a way one is decided.
        self::assertContains(LegalRuleMergeReview::AI_PROPOSED, LegalRuleMergeReview::RAISED_BY_KINDS);
        self::assertNotContains(LegalRuleMergeReview::AI_PROPOSED, LegalRuleMergeReview::STATUSES);
    }

    /** @return array<string, string> repo-relative path => source */
    private function phpFiles(string $root): array
    {
        $files = [];

        /** @var \SplFileInfo $file */
        foreach (new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
        ) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $path = str_replace(base_path().'/', '', $file->getPathname());
            $files[$path] = (string) file_get_contents($file->getPathname());
        }

        self::assertNotSame([], $files, 'the application could not be read');

        return $files;
    }
}
