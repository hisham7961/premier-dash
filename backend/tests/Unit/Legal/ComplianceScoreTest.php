<?php

declare(strict_types=1);

namespace Tests\Unit\Legal;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Status\ComplianceScore;
use App\Domain\Legal\Status\StatusJudgement;
use App\Models\LegalObligation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\DecidesWithoutADatabase;
use Tests\TestCase;

/**
 * How many of the duties that apply are shown to be met, counted by hand.
 *
 * What nobody could decide is said beside the share and is in neither of its two numbers, and where
 * there is nothing to count there is no share: never nought and never a hundred.
 */
final class ComplianceScoreTest extends TestCase
{
    use DecidesWithoutADatabase;

    /** @return iterable<string, array{0: int, 1: int, 2: string}> met, still to be met, and the share */
    public static function shares(): iterable
    {
        yield 'every one of three' => [3, 0, '100.00'];
        yield 'none of three' => [0, 3, '0.00'];
        yield 'one of three, 33.333' => [1, 2, '33.33'];
        yield 'two of three, 66.666' => [2, 1, '66.67'];
        // 100 / 800 is 0.125, exactly between two hundredths.
        yield 'one of eight hundred, on the half' => [1, 799, '0.13'];
    }

    #[Test]
    #[DataProvider('shares')]
    public function the_share_is_one_count_over_another(int $met, int $open, string $share): void
    {
        $score = ComplianceScore::of(self::counted([self::met($met), self::open($open)]), covered: 1, uncovered: 0);

        self::assertSame([Metric::OK, $share], [$score->state, $score->decimal()]);
        self::assertSame([$met, $met + $open], [$score->meta['numerator'], $score->meta['denominator']]);
    }

    #[Test]
    public function a_duty_nobody_could_decide_is_in_neither_number_and_the_share_says_so(): void
    {
        $counts = self::counted([
            self::met(1), self::open(1),
            self::duties(2, 'unknown', LegalObligation::UNKNOWN, StatusJudgement::UNDECIDED),
            self::duties(1, 'no', LegalObligation::NOT_APPLICABLE, StatusJudgement::NOT_REACHED),
            self::duties(1, 'exempt', LegalObligation::NOT_APPLICABLE, StatusJudgement::EXEMPTED),
        ]);
        $score = ComplianceScore::of($counts, covered: 1, uncovered: 0);

        // One of the two that apply. With the unknown ones among them it would be 25, and with them
        // taken for met it would be 75.
        self::assertSame([Metric::ESTIMATED, '50.00'], [$score->state, $score->decimal()]);
        self::assertSame([6, 2, 2, 2], [$counts['total'], $counts['applicable'], $counts['applicability_unknown'], $counts['does_not_apply']]);
        self::assertSame('2 duties could not be decided either way, so they are not counted.', $score->basis);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', (string) $score->basisAr);
    }

    #[Test]
    public function a_duty_of_an_earlier_period_with_nothing_recorded_is_in_neither_number(): void
    {
        $untold = self::duties(4, 'yes', LegalObligation::UNKNOWN, StatusJudgement::NOTHING_RECORDED);
        $counts = self::counted([self::met(1), self::open(1), $untold]);
        $score = ComplianceScore::of($counts, covered: 1, uncovered: 0);

        // One of two. With the four among them it would be 16.67 and call them missed.
        self::assertSame('50.00', $score->decimal());
        self::assertSame([6, 4, 2], [$counts['applicable'], $counts['nothing_recorded'], $score->meta['denominator']]);

        $none = ComplianceScore::of(self::counted([$untold]), covered: 1, uncovered: 0);
        self::assertSame([Metric::UNAVAILABLE, Unavailable::NO_OBLIGATIONS_ON_RECORD], [$none->state, $none->reason]);
    }

    #[Test]
    public function a_duty_whose_rule_nobody_stands_behind_applies_and_is_not_met(): void
    {
        foreach (StatusJudgement::UNCOVERED as $because) {
            $score = ComplianceScore::of(self::counted([
                self::met(1), self::duties(1, 'yes', LegalObligation::UNDER_REVIEW, $because),
            ]), covered: 1, uncovered: 0);

            self::assertSame([Metric::ESTIMATED, '50.00', 1], [$score->state, $score->decimal(), $score->meta['uncovered']], $because);
        }
    }

    #[Test]
    public function where_no_rule_was_approved_there_is_no_share_whatever_is_on_record(): void
    {
        foreach ([[self::met(5)], [self::open(5)], []] as $rows) {
            $score = ComplianceScore::of(self::counted($rows), covered: 0, uncovered: 1);

            self::assertSame([Metric::UNAVAILABLE, Unavailable::NO_LEGAL_COVERAGE, null], [$score->state, $score->reason, $score->decimal()]);
        }
    }

    #[Test]
    public function where_nothing_is_known_to_apply_there_is_no_share_either(): void
    {
        $undecided = self::duties(3, 'unknown', LegalObligation::UNKNOWN, StatusJudgement::UNDECIDED);
        $score = ComplianceScore::of(self::counted([$undecided]), covered: 1, uncovered: 0);

        self::assertSame([Metric::UNAVAILABLE, Unavailable::NO_OBLIGATIONS_ON_RECORD, null], [$score->state, $score->reason, $score->decimal()]);
        self::assertSame(3, $score->meta['compliance_unknown']);
    }

    private static function met(int $many): object
    {
        return self::duties($many, 'yes', LegalObligation::COMPLIANT, StatusJudgement::FULFILMENT_SHOWN);
    }

    private static function open(int $many): object
    {
        return self::duties($many, 'yes', LegalObligation::PENDING, StatusJudgement::NOTHING_YET);
    }

    private static function duties(int $many, string $applicability, string $status, string $because): object
    {
        return (object) ['applicability' => $applicability, 'compliance_status' => $status, 'status_because' => $because, 'tally' => $many];
    }

    /**
     * @param  list<object>  $rows
     * @return array<string, int>
     */
    private static function counted(array $rows): array
    {
        return ComplianceScore::fold($rows);
    }
}
