<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing;

use App\Domain\Analytics\Support\Metric;
use Brick\Math\BigDecimal;

/**
 * Whether people have seen an advertisement too often: each sees it more times, fewer click, and an order costs more.
 *
 * Pure: the earlier and the later half of the same days in, one word out. Three signs that go together make tiredness
 * likely and prove nothing. A season that ended, an empty shelf or another budget in the same days explains them as
 * well, and then that is what is said first.
 */
final class Fatigue
{
    /** Days it has to have been shown, and times shown in each half. */
    public const LEAST_DAYS = 14;

    public const LEAST_SHOWN = 5000;

    /** Out of a hundred, for each sign. */
    public const MOVED = 15;

    public const TOO_LITTLE = 'too_little';

    public const TIRES = 'tires';

    public const EXPLAINED = 'explained';

    public const WATCH = 'watch';

    public const STEADY = 'steady';

    /** The figure of each sign, and whether it is worse when it rises. */
    public const SIGNS = ['ad_frequency' => true, 'ad_click_rate' => false, 'ad_cost_per_claimed_order' => true];

    /**
     * @param  array<string, Metric>  $earlier  the figures of `SIGNS` and `ad_impressions` of the first half
     * @param  array<string, Metric>  $later
     * @param  int  $days  on how many it was shown
     * @param  bool  $isExplained  something else happened in these days that would look the same
     * @return array{state: string, signs: list<string>, unknown: list<string>, moved: array<string, ?BigDecimal>}
     */
    public static function of(array $earlier, array $later, int $days, bool $isExplained): array
    {
        $signs = $unknown = $moved = [];

        foreach (self::SIGNS as $figure => $isWorseUp) {
            $by = $moved[$figure] = isset($earlier[$figure], $later[$figure]) ? Pooled::moved($earlier[$figure], $later[$figure]) : null;

            if ($by === null) {
                $unknown[] = $figure;
            } elseif (($isWorseUp ? $by : $by->negated())->isGreaterThanOrEqualTo(self::MOVED)) {
                $signs[] = $figure;
            }
        }

        $isShownEnough = array_all([$earlier['ad_impressions'], $later['ad_impressions']], static fn (Metric $one): bool => $one->isAvailable() && BigDecimal::of((string) $one->decimal())->isGreaterThanOrEqualTo(self::LEAST_SHOWN));

        return ['state' => match (true) {
            $days < self::LEAST_DAYS || ! $isShownEnough => self::TOO_LITTLE,
            // Without the first there is no tiredness: fewer clicks alone are any of a dozen things.
            array_diff(['ad_frequency', 'ad_click_rate'], $signs) === [] => $isExplained ? self::EXPLAINED : self::TIRES,
            $signs !== [] => self::WATCH,
            default => self::STEADY,
        }, 'signs' => $signs, 'unknown' => $unknown, 'moved' => $moved];
    }
}
