<?php

declare(strict_types=1);

namespace Tests\Unit\Intelligence;

use App\Domain\Intelligence\Segmentation\RfmSettings;
use App\Domain\Intelligence\Segmentation\SegmentRules;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The rule table, walked exhaustively.
 *
 * A segmentation that answers "unclassified" for some corner of the score space is a
 * segmentation with a hole in it, and the hole is always found by a customer rather than by
 * the author. All 125 combinations are tried here, which is cheap and settles it.
 */
final class SegmentRulesTest extends TestCase
{
    #[Test]
    public function every_score_combination_matches_a_rule(): void
    {
        $matched = [];

        for ($r = 1; $r <= 5; $r++) {
            for ($f = 1; $f <= 5; $f++) {
                for ($m = 1; $m <= 5; $m++) {
                    $rule = SegmentRules::match($r, $f, $m);
                    self::assertArrayHasKey('id', $rule, "R{$r} F{$f} M{$m} produced no rule.");
                    $matched[$rule['id']] = ($matched[$rule['id']] ?? 0) + 1;
                }
            }
        }

        self::assertSame(125, array_sum($matched));
    }

    #[Test]
    public function no_rule_in_the_table_is_unreachable(): void
    {
        $reached = [];

        for ($r = 1; $r <= 5; $r++) {
            for ($f = 1; $f <= 5; $f++) {
                for ($m = 1; $m <= 5; $m++) {
                    $reached[SegmentRules::match($r, $f, $m)['id']] = true;
                }
            }
        }

        foreach (SegmentRules::all() as $rule) {
            self::assertArrayHasKey(
                $rule['id'],
                $reached,
                "The rule '{$rule['id']}' can never fire: an earlier rule covers everything it would admit.",
            );
        }
    }

    #[Test]
    public function the_earlier_rule_wins_where_two_would_admit_the_same_scores(): void
    {
        // R5 F5 M5 satisfies both `champions` and `loyal`. Order decides, and the order is
        // the narrower rule first.
        self::assertSame('champions', SegmentRules::match(5, 5, 5)['id']);
        // R5 F1 satisfies `new`, `big_spender` (when M is high) and `potential_loyalist`.
        self::assertSame('new', SegmentRules::match(5, 1, 5)['id']);
        self::assertSame('big_spender', SegmentRules::match(4, 1, 5)['id']);
        self::assertSame('potential_loyalist', SegmentRules::match(4, 1, 2)['id']);
        // A dormant big buyer is "cannot lose", not merely "at risk".
        self::assertSame('cannot_lose', SegmentRules::match(1, 5, 5)['id']);
        self::assertSame('at_risk', SegmentRules::match(1, 5, 2)['id']);
        self::assertSame('lost', SegmentRules::match(1, 1, 3)['id']);
        self::assertSame('hibernating', SegmentRules::match(2, 1, 3)['id']);
    }

    #[Test]
    public function a_rule_reads_as_a_condition_in_both_languages(): void
    {
        $champions = SegmentRules::all()[0];

        self::assertSame('R 4–5 and F 4–5 and M 4–5', SegmentRules::condition($champions));
        self::assertSame('حداثة 4–5 وتكرار 4–5 وقيمة 4–5', SegmentRules::condition($champions, true));

        // A dimension the rule does not constrain is left out rather than written as 1–5.
        $lost = SegmentRules::match(1, 1, 1);
        self::assertSame('R = 1 and F = 1', SegmentRules::condition($lost));
    }

    #[Test]
    public function the_default_thresholds_score_the_boundaries_the_way_they_read(): void
    {
        $settings = RfmSettings::defaults();

        // Recency: 30 / 60 / 120 / 240 days. The cut point itself belongs to the better band.
        self::assertSame(5, $settings->recencyScore(0));
        self::assertSame(5, $settings->recencyScore(30));
        self::assertSame(4, $settings->recencyScore(31));
        self::assertSame(4, $settings->recencyScore(60));
        self::assertSame(3, $settings->recencyScore(61));
        self::assertSame(2, $settings->recencyScore(240));
        self::assertSame(1, $settings->recencyScore(241));
        self::assertSame(1, $settings->recencyScore(5000));

        // Frequency: above 1 / 2 / 4 / 8 orders. One order is the lowest band.
        self::assertSame(1, $settings->frequencyScore(1));
        self::assertSame(2, $settings->frequencyScore(2));
        self::assertSame(3, $settings->frequencyScore(3));
        self::assertSame(3, $settings->frequencyScore(4));
        self::assertSame(4, $settings->frequencyScore(5));
        self::assertSame(4, $settings->frequencyScore(8));
        self::assertSame(5, $settings->frequencyScore(9));

        // Monetary: above 1,000 / 5,000 / 20,000 / 50,000 of the thresholds' currency.
        self::assertSame(1, $settings->monetaryScore('1000'));
        self::assertSame(2, $settings->monetaryScore('1000.001'));
        self::assertSame(3, $settings->monetaryScore('5000.001'));
        self::assertSame(5, $settings->monetaryScore('50000.001'));
    }

    #[Test]
    public function a_band_states_its_own_boundaries(): void
    {
        $settings = RfmSettings::defaults();

        self::assertSame(['score' => 5, 'from' => '0', 'to' => '30', 'unit' => 'days', 'from_exclusive' => false], $settings->recencyBand(5));
        self::assertSame(['score' => 3, 'from' => '61', 'to' => '120', 'unit' => 'days', 'from_exclusive' => false], $settings->recencyBand(3));
        self::assertSame(['score' => 1, 'from' => '241', 'to' => null, 'unit' => 'days', 'from_exclusive' => false], $settings->recencyBand(1));

        self::assertSame(['score' => 1, 'from' => null, 'to' => '1', 'unit' => 'orders', 'from_exclusive' => true], $settings->frequencyBand(1));
        self::assertSame(['score' => 5, 'from' => '50000', 'to' => null, 'unit' => 'KWD', 'from_exclusive' => true], $settings->monetaryBand(5));
    }
}
