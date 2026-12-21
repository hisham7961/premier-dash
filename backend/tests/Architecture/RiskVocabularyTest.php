<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Intelligence\CashFlow\Stratum;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Quality\Finding;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The risk register's words are the words the rest of the platform already uses — V4 §21.
 *
 * The matrix is explicit: *"build the vocabulary once and have the simulator read it, not a second
 * severity enum."* A second severity list is not untidiness — it is two screens disagreeing about
 * whether the same risk is critical, and an owner deciding what to do about the difference.
 *
 * `RiskVocabulary` **declares** severity and penalty basis rather than importing them, because
 * `ARCHITECTURE.md` lets `Legal` depend on `Access`, `Approvals` and `Money` and on nothing else —
 * and reaching into the analytics engine for an enum would be a real dependency bought for a word.
 *
 * This suite is what the import would have been. It sits outside both modules, so it may read
 * both, and it fails on drift in either direction: a sixth severity added to the Data Quality
 * Center and not here, or a fifth penalty basis added here and not to `Stratum`.
 */
final class RiskVocabularyTest extends TestCase
{
    #[Test]
    public function severity_is_the_data_quality_centres_severity(): void
    {
        // Same values, same order. The order matters as much as the membership: `severityRank()`
        // sorts a register by it, and two modules ranking `high` differently would put the same
        // two rows in different orders on two screens.
        self::assertSame(Finding::SEVERITIES, RiskVocabulary::SEVERITIES);

        self::assertSame(Finding::CRITICAL, RiskVocabulary::CRITICAL);
        self::assertSame(Finding::HIGH, RiskVocabulary::HIGH);
        self::assertSame(Finding::MEDIUM, RiskVocabulary::MEDIUM);
        self::assertSame(Finding::LOW, RiskVocabulary::LOW);
        self::assertSame(Finding::NONE, RiskVocabulary::NONE);
    }

    #[Test]
    public function penalty_basis_is_the_cash_flow_stratum(): void
    {
        // §35: a potential penalty is not an imposed penalty. `Stratum` already draws exactly
        // that line for cash flow, and the register draws it with the same four words.
        self::assertSame(Stratum::ALL, RiskVocabulary::PENALTY_BASES);

        self::assertSame(Stratum::ACTUAL, RiskVocabulary::IMPOSED);
        self::assertSame(Stratum::CONFIRMED, RiskVocabulary::AGREED);
        self::assertSame(Stratum::EXPECTED, RiskVocabulary::ESTIMATED_FROM_A_RULE);
        self::assertSame(Stratum::ASSUMED, RiskVocabulary::ASSUMED);
    }

    #[Test]
    public function only_one_basis_may_be_summed_as_imposed(): void
    {
        /*
         * R21.7's test is that a potential penalty is excluded from an imposed total. The honest
         * way to make that impossible is for "imposed" to mean one basis rather than a range
         * somebody later widens — a list of two is one edit away from being a list of three.
         */
        self::assertSame([Stratum::ACTUAL], RiskVocabulary::IMPOSED_BASES);
    }

    #[Test]
    public function a_suspicion_is_not_settled(): void
    {
        // The same asymmetry `LegalFactKey::AUTHORITATIVE` draws for a model's proposal: shown on
        // the register, excluded from anything that reads as a liability.
        self::assertNotContains(RiskVocabulary::POSSIBLE, RiskVocabulary::SETTLED);
        self::assertContains(RiskVocabulary::ESTABLISHED, RiskVocabulary::SETTLED);
        self::assertContains(RiskVocabulary::DETERMINED, RiskVocabulary::SETTLED);
    }

    #[Test]
    public function promotion_is_one_step_upward_and_nothing_else(): void
    {
        self::assertTrue(RiskVocabulary::mayPromoteTo(RiskVocabulary::POSSIBLE, RiskVocabulary::ESTABLISHED));
        self::assertTrue(RiskVocabulary::mayPromoteTo(RiskVocabulary::ESTABLISHED, RiskVocabulary::DETERMINED));

        // Not two at once: skipping `established` skips the attestation that makes `determined`
        // mean anything.
        self::assertFalse(RiskVocabulary::mayPromoteTo(RiskVocabulary::POSSIBLE, RiskVocabulary::DETERMINED));

        // And never downward. A determination is withdrawn by the authority that made it, which
        // is a correction with its own act, not a demotion.
        self::assertFalse(RiskVocabulary::mayPromoteTo(RiskVocabulary::DETERMINED, RiskVocabulary::ESTABLISHED));
        self::assertFalse(RiskVocabulary::mayPromoteTo(RiskVocabulary::ESTABLISHED, RiskVocabulary::ESTABLISHED));
    }

    #[Test]
    public function every_remediation_state_is_reachable_and_the_closed_ones_lead_nowhere(): void
    {
        $reachable = [RiskVocabulary::OPEN];

        foreach (RiskVocabulary::TRANSITIONS as $to) {
            $reachable = [...$reachable, ...$to];
        }

        foreach (RiskVocabulary::REMEDIATION_STATES as $state) {
            self::assertContains($state, $reachable, "[{$state}] cannot be reached from anywhere");
            self::assertArrayHasKey($state, RiskVocabulary::TRANSITIONS, "[{$state}] has no row of its own");
        }

        // Reopening is not an edge: letting `resolved → open` through would make the audit trail
        // read as though the risk had never closed.
        foreach (RiskVocabulary::CLOSED_STATES as $closed) {
            self::assertSame([], RiskVocabulary::TRANSITIONS[$closed], $closed);
        }
    }

    #[Test]
    public function nothing_computes_a_severity_from_a_likelihood(): void
    {
        /*
         * R21.17, of the whole module. A severity scaled by how likely something is stops being a
         * statement about consequence — and the Data Quality Center's own docblock makes the same
         * point about scaling by row count.
         *
         * Checked as source rather than behaviour because the thing being ruled out is a *line of
         * code*: any arithmetic putting the two together is wrong however it is reached.
         */
        $offences = [];

        foreach ($this->riskSources() as $path => $source) {
            $code = self::withoutComments($source);

            /*
             * A severity *assigned* from an expression mentioning likelihood, impact or
             * confidence. The assignment is the point: the first version of this check matched
             * any proximity and flagged the register's own list of writable column names, where
             * the four words sit side by side and nothing is computed from anything.
             */
            if (preg_match(
                "/(severity'\s*=>|severity\s*=[^=>])[^;\n]{0,80}(likelihood|confidence|financial_impact)/i",
                $code,
            ) === 1) {
                $offences[] = $path;
            }
        }

        self::assertSame([], $offences, implode("\n", $offences).' computes a severity from something else');
    }

    /** @return array<string, string> */
    private function riskSources(): array
    {
        $sources = [];

        /** @var \SplFileInfo $file */
        foreach (new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(app_path('Domain/Legal/Risk'), \FilesystemIterator::SKIP_DOTS),
        ) as $file) {
            if ($file->getExtension() === 'php') {
                $sources[$file->getFilename()] = (string) file_get_contents($file->getPathname());
            }
        }

        foreach (['LegalRisk.php', 'LegalRiskEvidence.php'] as $model) {
            $sources[$model] = (string) file_get_contents(app_path('Models/'.$model));
        }

        self::assertNotSame([], $sources, 'the risk module could not be read');

        return $sources;
    }

    private static function withoutComments(string $source): string
    {
        $code = '';

        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            $code .= is_array($token) ? $token[1] : $token;
        }

        return $code;
    }
}
