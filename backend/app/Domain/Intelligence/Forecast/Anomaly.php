<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Forecast;

use Brick\Math\BigDecimal;
use JsonSerializable;

/**
 * One bucket that sat far enough from its own baseline to be worth a second look.
 *
 * Says what was measured, what the rest of the series would have led you to expect, and how
 * far apart those are — never why. The brief is explicit: *"Do not infer causation from
 * correlation."* An unusual month is a question, and this object is careful to pose it
 * rather than answer it.
 */
final class Anomaly implements JsonSerializable
{
    public const HIGH = 'unusually_high';

    public const LOW = 'unusually_low';

    /** The spread the score was divided by: the median absolute deviation, as designed. */
    public const MEDIAN_ABSOLUTE_DEVIATION = 'median_absolute_deviation';

    /**
     * The degenerate branch's spread: the MEAN absolute deviation, used where more than half the
     * buckets are identical and the median deviation is therefore zero.
     *
     * Named on every finding because the two are not interchangeable to a reader. In this branch,
     * with exactly one of n buckets differing by g, the mean absolute deviation is g/n and the
     * score is the consistency constant times n — 9.57 at twelve buckets, whatever g is. So the
     * score cancels the gap and measures the bucket count, which is why it is withheld here and
     * {@see self::$shareOfBaseline} published in its place.
     */
    public const MEAN_ABSOLUTE_DEVIATION = 'mean_absolute_deviation';

    public function __construct(
        public readonly string $bucket,
        public readonly string $direction,
        public readonly BigDecimal $observed,
        public readonly BigDecimal $expected,
        public readonly BigDecimal $deviation,
        /**
         * Kept on the object in both branches, because the caller orders findings by it and the
         * ordering by |score| is the same ordering by |gap| within one scan. It is published only
         * where it means what it says — see `jsonSerialize()`.
         */
        public readonly BigDecimal $score,
        public readonly string $spreadBasis = self::MEDIAN_ABSOLUTE_DEVIATION,
        /** The gap as a percentage of the baseline, where there is a baseline to take it of. */
        public readonly ?BigDecimal $shareOfBaseline = null,
    ) {}

    /** Whether the score published with this finding is a comparable statistic at all. */
    public function scoreDiscriminates(): bool
    {
        return $this->spreadBasis === self::MEDIAN_ABSOLUTE_DEVIATION;
    }

    /**
     * The spread this finding was scaled by, in the reader's own words.
     *
     * Lives here rather than in each detector's method sentence because the object is the only
     * thing that knows which branch produced it, and two hand-kept copies of the answer is how
     * the card came to name the median deviation for a score the mean deviation produced.
     */
    public function spreadName(bool $arabic = false): string
    {
        if ($this->scoreDiscriminates()) {
            return $arabic ? 'الانحراف المطلق الوسيط' : 'the median absolute deviation';
        }

        return $arabic ? 'الانحراف المطلق المتوسط' : 'the mean absolute deviation';
    }

    /**
     * Why the score is missing from this finding, where it is — one sentence for the card.
     *
     * Empty in the ordinary branch, because there is nothing to explain there.
     */
    public function spreadCaveat(bool $arabic = false): string
    {
        if ($this->scoreDiscriminates()) {
            return '';
        }

        return $arabic
            ? 'وأكثر من نصف الفترات متطابقة، فالانحراف الوسيط صفر وقد قيس التشتّت متوسطاً بدلاً '
                .'منه. والدرجة في هذه الحالة تتبع عدد الفترات لا حجم الفجوة، فلا تُنشر، وتُنشر '
                .'مكانها نسبة الفجوة إلى المعتاد، وهي ما يمكن للقارئ مقارنته. ويبقى الحدّ الأدنى '
                .'للماديّة — جزء من مئة من المعتاد — هو ما يقرّر ما يُعلَّم أصلاً.'
            : 'More than half the periods are identical, so the median deviation is nothing and '
                .'the spread was measured as a mean instead. In that case the score follows the '
                .'number of periods rather than the size of the gap, so it is withheld and the '
                .'gap is published as a share of the typical figure, which is what a reader can '
                .'compare. What decides whether a period is flagged at all is then the materiality '
                .'floor — a hundredth of the typical figure.';
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'bucket' => $this->bucket,
            'direction' => $this->direction,
            'observed' => $this->observed->__toString(),
            'expected' => $this->expected->__toString(),
            'deviation' => $this->deviation->__toString(),
            // How many typical deviations away this sits. Reported so a reader can tell a
            // bucket that is merely notable from one that is extraordinary, and so the
            // threshold is a number rather than a mood — and withheld in the mean-deviation
            // branch, where it can do neither: there the figure depends only on how many
            // buckets the series has, so a one per cent flicker and a tripling publish the
            // same 9.57 against a stated threshold of 3.5. A statistic that cannot tell those
            // apart is not reported as one.
            'score' => $this->scoreDiscriminates() ? $this->score->__toString() : null,
            // Which spread it was divided by, always. `removesSeason()` lets a caller say which
            // baseline was used; this says which spread, and the reader needs both to know what
            // the number in front of them is.
            'spread_basis' => $this->spreadBasis,
            // The quantity a reader can compare in either branch, and the only one in the mean
            // branch: how far the bucket sits from its baseline as a share of it.
            'gap_share_percent' => $this->shareOfBaseline?->__toString(),
        ];
    }
}
