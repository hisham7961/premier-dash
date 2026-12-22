<?php

declare(strict_types=1);

namespace App\Domain\Legal\Status;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Models\LegalObligation;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;

/**
 * How many of the duties that apply are shown to be met, and everything that share leaves out.
 *
 * One ratio of counted things, never a blend. It is not published without its denominator, the
 * number nobody could decide, and the number that rest on a rule nobody stands behind.
 */
final class ComplianceScore
{
    /**
     * Counted by the database in one pass, on every axis the score and its caveats need.
     *
     * @param  Builder<LegalObligation>  $obligations  already scoped to the reader
     * @return array<string, int>
     */
    public static function count(Builder $obligations): array
    {
        $rows = $obligations->clone()
            ->reorder()
            ->selectRaw('applicability, compliance_status, status_because, count(*) as tally')
            ->groupBy('applicability', 'compliance_status', 'status_because')
            ->toBase()
            ->get();

        $counts = [
            'total' => 0, 'applicable' => 0, 'does_not_apply' => 0, 'applicability_unknown' => 0,
            'uncovered' => 0, ...array_fill_keys(LegalObligation::STATUSES, 0),
        ];

        foreach ($rows as $row) {
            $tally = (int) $row->tally;
            $counts['total'] += $tally;
            $counts[$row->compliance_status] = ($counts[$row->compliance_status] ?? 0) + $tally;
            $counts[match ($row->applicability) {
                'yes' => 'applicable',
                // Its own name: `not_applicable` is a status, and one key for both counts a duty twice.
                'no', 'exempt' => 'does_not_apply',
                default => 'applicability_unknown',
            }] += $tally;

            if ($row->applicability === 'yes' && in_array($row->status_because, StatusJudgement::UNCOVERED, true)) {
                $counts['uncovered'] += $tally;
            }
        }

        return $counts;
    }

    /**
     * @param  array<string, int>  $counts  from {@see self::count()}
     * @param  int  $covered  jurisdictions in scope with a published pack
     * @param  int  $uncovered  jurisdictions in scope without one
     */
    public static function of(array $counts, int $covered, int $uncovered): Metric
    {
        if ($covered === 0) {
            // First, and even where obligations exist: a duty recorded by hand in a country nobody
            // has researched is a real duty and does not make the country covered.
            return Metric::unavailable(
                Unavailable::NO_LEGAL_COVERAGE,
                $uncovered === 0
                    ? 'No jurisdiction is in scope.'
                    : sprintf('%d jurisdiction(s) in scope and none has a published pack.', $uncovered),
                [
                    'jurisdictions_in_scope' => $uncovered,
                    'jurisdictions_covered' => 0,
                    'compliance_unknown' => $counts[LegalObligation::UNKNOWN],
                    'method' => self::method($counts, 0, $uncovered),
                ],
                $uncovered === 0
                    ? 'لا يوجد نطاق قضائي ضمن النطاق المختار.'
                    : sprintf('يوجد %d نطاق قضائي ضمن النطاق المختار ولا تحمل أي منها حزمة منشورة.', $uncovered),
            );
        }

        $denominator = $counts['applicable'];
        $undecided = $counts['applicability_unknown'];

        if ($denominator === 0) {
            return Metric::unavailable(
                Unavailable::NO_OBLIGATIONS_ON_RECORD,
                $undecided > 0
                    ? sprintf('No obligation is known to apply. %d could not be decided either way.', $undecided)
                    : 'No obligation has been worked out for this scope yet.',
                [
                    'jurisdictions_covered' => $covered,
                    'obligations_on_record' => $counts['total'],
                    'applicability_unknown' => $undecided,
                    'compliance_unknown' => $counts[LegalObligation::UNKNOWN],
                    'method' => self::method($counts, $covered, $uncovered),
                ],
                $undecided > 0
                    ? sprintf('لا يُعرف أي التزام ينطبق. تعذّر البتّ في %d منها.', $undecided)
                    : 'لم تُستخرج أي التزامات لهذا النطاق بعد.',
            );
        }

        // Exact, then rendered with two decimals. A ratio of counts is not a float.
        $percent = BigDecimal::of($counts[LegalObligation::COMPLIANT])
            ->multipliedBy(100)
            ->dividedBy($denominator, 2, RoundingMode::HalfUp);

        $meta = [
            'numerator' => $counts[LegalObligation::COMPLIANT],
            'denominator' => $denominator,
            'numerator_is' => 'duties with accepted evidence that they were met',
            'numerator_is_ar' => 'التزامات عليها دليل مقبول بالوفاء بها',
            'denominator_is' => 'duties that apply, including those whose rule nobody stands behind',
            'denominator_is_ar' => 'الالتزامات المنطبقة، ومنها ما يقوم على قاعدة غير معتمدة',
            'excluded_applicability_unknown' => $undecided,
            'excluded_not_applicable' => $counts['does_not_apply'],
            'uncovered' => $counts['uncovered'],
            'jurisdictions_covered' => $covered,
            'jurisdictions_without_a_pack' => $uncovered,
            'obligations_in_breach' => $counts[LegalObligation::NON_COMPLIANT],
            'obligations_at_risk' => $counts[LegalObligation::AT_RISK],
            'compliance_unknown' => $counts[LegalObligation::UNKNOWN],
            'method' => self::method($counts, $covered, $uncovered),
        ];

        [$gaps, $gapsAr] = self::leavesOut($counts, $covered, $uncovered);

        if ($gaps === []) {
            return Metric::ok($percent, $meta);
        }

        // A real figure over a stated denominator, badged as partial by every client that renders an
        // estimate. Not `ok`, which on these screens means the whole picture, and not `unavailable`,
        // because the part that is measured is measured.
        return Metric::estimated(
            $percent,
            'Covers part of the scope: '.implode('; ', $gaps).'.',
            $meta,
            'يغطي جزءاً من النطاق: '.implode('؛ ', $gapsAr).'.',
        );
    }

    /**
     * How the share was reached, said wherever a share is, and where there is none.
     *
     * There are no weights, and that is stated rather than left to be wondered about: it is one
     * count over another, so a serious breach cannot be averaged away by small things done well.
     *
     * @param  array<string, int>  $counts
     * @return array<string, mixed>
     */
    private static function method(array $counts, int $covered, int $uncovered): array
    {
        return [
            'weights' => null,
            'denominator' => $counts['applicable'],
            'coverage' => ['jurisdictions_covered' => $covered, 'jurisdictions_without_rules' => $uncovered],
            'exclusions' => [
                'not_applicable' => $counts['does_not_apply'],
                'could_not_be_decided' => $counts['applicability_unknown'],
            ],
            'unknown_count' => $counts[LegalObligation::UNKNOWN],
            'how_this_was_measured' => [
                'en' => 'Duties with accepted evidence that they were met, divided by all the duties that apply. '
                    .'Every duty counts the same. What could not be decided is left out and counted beside it.',
                'ar' => 'عدد الالتزامات التي عليها دليل مقبول بالوفاء بها، مقسومًا على كل الالتزامات المنطبقة. '
                    .'لكل التزام الوزن نفسه، وما تعذّر البتّ فيه يبقى خارج النسبة ويُذكر عدده بجانبها.',
            ],
        ];
    }

    /**
     * @param  array<string, int>  $counts
     * @return array{0: list<string>, 1: list<string>}
     */
    private static function leavesOut(array $counts, int $covered, int $uncovered): array
    {
        $gaps = [];
        $gapsAr = [];

        if ($uncovered > 0) {
            $gaps[] = sprintf(
                '%d of %d jurisdictions in scope have no published pack and contribute nothing',
                $uncovered,
                $uncovered + $covered,
            );
            $gapsAr[] = sprintf(
                '%d من %d نطاقاً قضائياً ضمن النطاق المختار بلا حزمة منشورة ولا تساهم بشيء',
                $uncovered,
                $uncovered + $covered,
            );
        }

        if ($counts['applicability_unknown'] > 0) {
            $gaps[] = sprintf(
                '%d obligation(s) could not be decided either way and are not in the denominator',
                $counts['applicability_unknown'],
            );
            $gapsAr[] = sprintf('تعذّر البتّ في %d التزاماً وهي خارج المقام', $counts['applicability_unknown']);
        }

        if ($counts['uncovered'] > 0) {
            $gaps[] = sprintf(
                '%d obligation(s) rest on a rule nobody stands behind and count in the denominator only',
                $counts['uncovered'],
            );
            $gapsAr[] = sprintf('%d التزاماً يقوم على قاعدة غير معتمدة ويُحسب في المقام وحده', $counts['uncovered']);
        }

        return [$gaps, $gapsAr];
    }
}
