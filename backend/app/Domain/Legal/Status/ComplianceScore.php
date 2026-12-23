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
        return self::fold($obligations->clone()
            ->reorder()
            ->selectRaw('applicability, compliance_status, status_because, count(*) as tally')
            ->groupBy('applicability', 'compliance_status', 'status_because')
            ->toBase()
            ->get());
    }

    /**
     * The same counts from duties already read. A row stands for as many duties as its `tally` says,
     * and for one where it says nothing.
     *
     * @param  iterable<object>  $rows
     * @return array<string, int>
     */
    public static function fold(iterable $rows): array
    {
        $counts = [
            'total' => 0, 'applicable' => 0, 'does_not_apply' => 0, 'applicability_unknown' => 0,
            'uncovered' => 0, 'nothing_recorded' => 0, ...array_fill_keys(LegalObligation::STATUSES, 0),
        ];

        foreach ($rows as $row) {
            $tally = (int) ($row->tally ?? 1);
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

            if ($row->status_because === StatusJudgement::NOTHING_RECORDED && $row->compliance_status === LegalObligation::UNKNOWN) {
                $counts['nothing_recorded'] += $tally;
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
                $uncovered === 0 ? self::said('no_place', 'en') : self::said('no_rules_anywhere', 'en', $uncovered),
                [
                    'jurisdictions_in_scope' => $uncovered,
                    'jurisdictions_covered' => 0,
                    'compliance_unknown' => $counts[LegalObligation::UNKNOWN],
                    'method' => self::method($counts, 0, $uncovered),
                ],
                $uncovered === 0 ? self::said('no_place', 'ar') : self::said('no_rules_anywhere', 'ar', $uncovered),
            );
        }

        $denominator = self::measured($counts);
        $undecided = $counts['applicability_unknown'];

        if ($denominator === 0) {
            $why = static fn (string $locale): ?string => match (true) {
                $counts['nothing_recorded'] > 0 => self::said('nothing_recorded', $locale, $counts['nothing_recorded']),
                $undecided > 0 => self::said('none_known', $locale, $undecided),
                default => null,
            };

            return Metric::unavailable(
                Unavailable::NO_OBLIGATIONS_ON_RECORD,
                $why('en'),
                [
                    'jurisdictions_covered' => $covered,
                    'obligations_on_record' => $counts['total'],
                    'applicability_unknown' => $undecided,
                    'compliance_unknown' => $counts[LegalObligation::UNKNOWN],
                    'method' => self::method($counts, $covered, $uncovered),
                ],
                $why('ar'),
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
            'denominator_is' => 'duties that apply, including those whose rule nobody stands behind'
                .($counts['nothing_recorded'] > 0 ? ' and without those of earlier periods that nothing is recorded about' : ''),
            'denominator_is_ar' => 'الالتزامات المنطبقة، ومنها ما يقوم على قاعدة غير معتمدة'
                .($counts['nothing_recorded'] > 0 ? '، دون التزامات الفترات السابقة التي لا يوجد شيء مسجَّل عنها' : ''),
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

        $gaps = self::leavesOut($counts, $uncovered);

        if ($gaps === []) {
            return Metric::ok($percent, $meta);
        }

        // A real figure over a stated denominator, badged as partial by every client that renders an
        // estimate. Not `ok`, which on these screens means the whole picture, and not `unavailable`,
        // because the part that is measured is measured.
        return Metric::estimated(
            $percent,
            self::together($gaps, 'en'),
            $meta,
            self::together($gaps, 'ar'),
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
            'denominator' => self::measured($counts),
            'coverage' => ['jurisdictions_covered' => $covered, 'jurisdictions_without_rules' => $uncovered],
            'exclusions' => [
                'not_applicable' => $counts['does_not_apply'],
                'could_not_be_decided' => $counts['applicability_unknown'],
                'nothing_recorded' => $counts['nothing_recorded'],
            ],
            'unknown_count' => $counts[LegalObligation::UNKNOWN],
            'how_this_was_measured' => [
                'en' => 'Duties with accepted evidence that they were met, divided by all the duties that apply. '
                    .'Every duty counts the same. What could not be decided is left out and counted beside it, and so is '
                    .'a duty of an earlier period that nothing is recorded about.',
                'ar' => 'عدد الالتزامات التي عليها دليل مقبول بالوفاء بها، مقسومًا على كل الالتزامات المنطبقة. '
                    .'لكل التزام الوزن نفسه، وما تعذّر البتّ فيه يبقى خارج النسبة ويُذكر عدده بجانبها، وكذلك التزام فترة '
                    .'سابقة لا يوجد شيء مسجَّل عنه.',
            ],
        ];
    }

    /**
     * The duties the share is about. One of an earlier period that nobody has said a word about was not
     * let pass here, so it does not pull the share down, and it is not met either.
     *
     * @param  array<string, int>  $counts
     */
    private static function measured(array $counts): int
    {
        return $counts['applicable'] - $counts['nothing_recorded'];
    }

    /**
     * What keeps the share from being the whole picture, and how many there are of each.
     *
     * @param  array<string, int>  $counts
     * @return array<string, int>
     */
    private static function leavesOut(array $counts, int $uncovered): array
    {
        return array_filter([
            'no_rules_here' => $uncovered,
            'undecided' => $counts['applicability_unknown'],
            'nobody_stands_behind' => $counts['uncovered'],
            'nothing_recorded' => $counts['nothing_recorded'],
        ]);
    }

    /** @param  array<string, int>  $gaps */
    private static function together(array $gaps, string $locale): string
    {
        return implode(' ', array_map(
            static fn (string $code, int $count): string => self::said($code, $locale, $count),
            array_keys($gaps),
            $gaps,
        ));
    }

    private static function said(string $code, string $locale, int $count = 1): string
    {
        return trans_choice('monitoring.share.'.$code, $count, ['count' => $count], $locale);
    }
}
