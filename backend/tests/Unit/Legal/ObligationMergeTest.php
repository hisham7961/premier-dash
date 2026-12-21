<?php

declare(strict_types=1);

namespace Tests\Unit\Legal;

use App\Domain\Legal\Obligations\ObligationMerge;
use App\Models\LegalObligation;
use App\Models\LegalObligationContribution;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The order a merged obligation's answer is reached in — V4 §15, and §9's rule restated.
 *
 * A unit test with no database, because the policy is a pure function of what each rule answered
 * and nothing about it should need a row. The engine tests cover it end to end; this covers the
 * shapes the engine does not reach — above all the empty one, which `ObligationEngine` cannot
 * produce because it records a line before it merges, and which would be the quietest possible way
 * for an obligation nobody has decided to come out as `not applicable`.
 */
final class ObligationMergeTest extends TestCase
{
    #[Test]
    public function nothing_recorded_is_unknown_and_never_no(): void
    {
        [$answer, $deciding] = ObligationMerge::decide([]);

        // The one that no engine test can reach. `no` here would mean an obligation with no rule
        // behind it at all came out as "the law does not reach this entity" — §9's forbidden
        // conversion, reached by an empty list.
        self::assertSame('unknown', $answer);
        self::assertNull($deciding);
        self::assertSame(LegalObligation::UNKNOWN, ObligationMerge::statusFor($answer));
    }

    #[Test]
    public function a_yes_wins_over_everything(): void
    {
        foreach ([['no', 'yes'], ['unknown', 'yes'], ['no', 'unknown', 'yes']] as $answers) {
            [$answer, $deciding] = ObligationMerge::decide($this->lines($answers));

            self::assertSame('yes', $answer, 'a rule requiring the filing is not outvoted');
            self::assertSame('yes', $deciding?->applicability);
        }
    }

    #[Test]
    public function an_unknown_beats_a_no(): void
    {
        // §9: "no implicit conversion of unknown to not applicable". A rule that could not be
        // evaluated has established nothing, and combining nothing with a `no` is not a `no`.
        [$answer] = ObligationMerge::decide($this->lines(['no', 'unknown', 'no']));

        self::assertSame('unknown', $answer);
        self::assertSame(LegalObligation::UNKNOWN, ObligationMerge::statusFor($answer));
    }

    #[Test]
    public function only_an_unbroken_wall_of_no_is_a_no(): void
    {
        [$answer] = ObligationMerge::decide($this->lines(['no', 'no', 'no']));

        self::assertSame('no', $answer);
        self::assertSame(LegalObligation::NOT_APPLICABLE, ObligationMerge::statusFor($answer));
    }

    #[Test]
    public function a_stored_answer_outside_the_three_makes_it_unknown_rather_than_throwing(): void
    {
        // The CHECK constraint refuses one, so this is a row changed outside this platform. One
        // corrupted line should make one obligation unknown, not abort an entity's evaluation.
        [$answer, $deciding] = ObligationMerge::decide($this->lines(['maybe']));

        self::assertSame('unknown', $answer);
        self::assertNull($deciding);
    }

    #[Test]
    public function the_deciding_line_is_the_first_recorded_one_that_answered_it(): void
    {
        // Deterministic rather than arbitrary. Two rules that both say yes are both cited on their
        // own lines, and which of them the row names changes nothing about what is owed — but it
        // must not change between two runs that saw the same thing.
        $lines = $this->lines(['yes', 'yes'], firstId: 40);

        [, $deciding] = ObligationMerge::decide($lines->reverse());

        self::assertSame(40, $deciding?->id, 'the order they arrive in does not decide');
    }

    #[Test]
    public function nothing_merged_is_ever_called_compliant(): void
    {
        // §9: compliance requires evidence, which no engine has. Whatever the lines say.
        foreach (['yes', 'no', 'unknown', 'maybe'] as $answer) {
            self::assertNotSame(LegalObligation::COMPLIANT, ObligationMerge::statusFor($answer));
        }
    }

    #[Test]
    public function only_the_activities_a_rule_actually_read_are_reported(): void
    {
        $lines = $this->lines(['yes', 'yes', 'yes']);
        $lines[0]->activity_code = '';
        $lines[1]->activity_code = 'cosmetics';
        $lines[2]->activity_code = 'trading';

        // The general rule read no activity and is not reported as having contributed an empty one:
        // naming an activity a rule did not read would invent a reason the filing is owed.
        self::assertSame(['cosmetics', 'trading'], ObligationMerge::activities($lines));
    }

    #[Test]
    public function one_activity_two_rules_is_reported_once(): void
    {
        $lines = $this->lines(['yes', 'no']);
        $lines[0]->activity_code = 'cosmetics';
        $lines[1]->activity_code = 'cosmetics';

        self::assertSame(['cosmetics'], ObligationMerge::activities($lines));
    }

    /**
     * Unsaved contribution rows carrying the answers given, with ascending ids.
     *
     * @param  list<string>  $answers
     * @return Collection<int, LegalObligationContribution>
     */
    private function lines(array $answers, int $firstId = 1): Collection
    {
        return collect($answers)->values()->map(function (string $answer, int $index) use ($firstId) {
            $line = new LegalObligationContribution;
            $line->id = $firstId + $index;
            $line->applicability = $answer;
            $line->activity_code = LegalObligationContribution::NO_ACTIVITY;

            return $line;
        });
    }
}
