<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Requirements;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Modules\Requirements\RequirementVocabulary as Words;
use App\Models\ComplianceRequirement;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Where a set of requirements stands, one class of source at a time.
 *
 * There is no figure over all of them. A share that mixed a law with a policy the business wrote
 * for itself would let ninety met house rules hide one unmet statute.
 */
final class RequirementSummary
{
    /**
     * @param  iterable<ComplianceRequirement>  $rows
     * @return list<array<string, mixed>> In the order the classes are declared, those with rows only.
     */
    public static function bySource(iterable $rows): array
    {
        $grouped = [];

        foreach ($rows as $row) {
            $grouped[$row->source_class][] = $row;
        }

        $labels = Words::sourceLabels();
        $classes = [];

        foreach (Words::SOURCE_CLASSES as $class) {
            if (! isset($grouped[$class])) {
                continue;
            }

            $counts = self::counts($grouped[$class]);

            $classes[] = [
                'source_class' => $class,
                'label' => $labels[$class]['en'],
                'label_ar' => $labels[$class]['ar'],
                'total' => count($grouped[$class]),
                'by_status' => $counts,
                'met_share' => self::metShare($counts),
            ];
        }

        return $classes;
    }

    /**
     * @param  iterable<ComplianceRequirement>  $rows
     * @return array<string, int> Every status, including the ones nothing has.
     */
    public static function counts(iterable $rows): array
    {
        $counts = array_fill_keys(Words::STATUSES, 0);

        foreach ($rows as $row) {
            $counts[$row->status]++;
        }

        return $counts;
    }

    /**
     * The share that is met, of what applies or may apply.
     *
     * One nobody has assessed is in the denominator and never in the numerator, so a register
     * where nothing has been looked at reads as nought of many and never as a hundred per cent.
     *
     * @param  array<string, int>  $counts
     */
    public static function metShare(array $counts): Metric
    {
        $owed = array_sum($counts) - $counts[Words::NOT_APPLICABLE];

        if ($owed === 0) {
            return Metric::unavailable(
                Unavailable::NO_OBLIGATIONS_ON_RECORD,
                'Nothing here is recorded as applying, so there is nothing to measure.',
                [],
                'لا يوجد ما هو مسجّل على أنه ينطبق، فلا شيء يُقاس.',
            );
        }

        $open = $counts[Words::UNKNOWN] + $counts[Words::NEEDS_REVIEW] + $counts[Words::BLOCKED];
        $meta = ['numerator' => $counts[Words::MET], 'denominator' => $owed, 'not_assessed' => $open];
        $share = BigDecimal::of($counts[Words::MET])->multipliedBy(100)->dividedBy($owed, 2, RoundingMode::HalfUp);

        return $open === 0
            ? Metric::ok($share, $meta)
            : Metric::estimated(
                $share,
                sprintf('%d of %d have no current assessment and are not counted as met.', $open, $owed),
                $meta,
                sprintf('%d من %d بلا تقييم حالي، ولا تُحتسب ضمن المستوفى.', $open, $owed),
            );
    }
}
