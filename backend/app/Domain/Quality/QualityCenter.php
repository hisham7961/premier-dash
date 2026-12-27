<?php

declare(strict_types=1);

namespace App\Domain\Quality;

use App\Domain\Quality\Checks\ConnectedSources;
use Throwable;

/**
 * V3 §30's Data Quality Center: every check run over one scope, grouped the way §30 asks.
 *
 * > *"Separate warnings, unknowns, confirmed discrepancies, and healthy checks. Do not convert a
 * > failed check into a healthy result. Do not use misleading quality percentages."*
 *
 * The answer is four lists and a count of each, worst first inside every list. Not a score.
 *
 * ## The global, per-connection and per-company views are the same code
 *
 * §30 asks for all three. They differ only in which companies the scope holds, so there is one
 * execution path and {@see QualityScope} decides what it can see. A per-company view is a scope of
 * one company; a per-connection view is a scope of that connection's companies; the global view is
 * every company the reader is entitled to. This matters beyond tidiness: three code paths would be
 * three chances for the per-company view to leak a figure from a company the reader cannot open,
 * and §27 is explicit that hiding a menu is not authorization.
 *
 * ## A check that throws does not take the page with it
 *
 * Each check runs inside its own try/catch and a failure becomes an `unknown` finding naming the
 * check. A quality page that goes blank because one query broke tells the owner nothing about the
 * other twenty-three conditions, and the one thing this page must never do is look clean when it
 * could not look at all.
 *
 * ## No score, and the reason given on the page
 *
 * §30 permits a quality score only with its weighted methodology, denominator, unknown coverage and
 * limitations published alongside. No defensible weighting exists here: one unclassified tax and a
 * month of missing invoices are not commensurable in any unit, and an owner acting on a single
 * number would be acting on an arbitrary one. {@see self::howThisWasMeasured()} is what the page shows in
 * a score's place — what was checked, how many conditions could not be evaluated, and why there is
 * no percentage.
 */
final class QualityCenter
{
    /** @var list<QualityCheck>|null */
    private ?array $checks;

    private ?QualityCache $cache;

    private ?KeptFindings $kept;

    /**
     * @param  list<QualityCheck>|null  $checks  null = the registry's own
     * @param  QualityCache|null  $cache  Omit it and nothing is remembered: every `report()` runs
     *                                    every check. `make()` passes one, so both callers in the
     *                                    application are cached; a centre built by hand in a test
     *                                    is not, which is what a test that changes rows between
     *                                    two reports wants.
     * @param  KeptFindings|null  $kept  What the checks that read whole tables found after the last
     *                                   reading. Omit it and they run.
     */
    public function __construct(?array $checks = null, ?QualityCache $cache = null, ?KeptFindings $kept = null)
    {
        $this->kept = $kept;
        $this->checks = $checks;
        $this->cache = $cache;
    }

    public static function make(): self
    {
        return new self(null, app(QualityCache::class), app(KeptFindings::class));
    }

    /**
     * @return array{
     *     scope: array<string, mixed>,
     *     counts: array<string, int>,
     *     severities: array<string, int>,
     *     confirmed: list<Finding>,
     *     warnings: list<Finding>,
     *     unknowns: list<Finding>,
     *     healthy: list<Finding>,
     *     methodology: array<string, mixed>,
     *     worked_out: array{at: string, changed_since: bool, being_worked_out: bool},
     * }
     */
    public function report(QualityScope $scope, ?array $only = null): array
    {
        if ($this->cache === null) {
            return $this->sweep($scope, $only);
        }

        return $this->cache->remember($scope, $only, fn (): array => $this->sweep($scope, $only));
    }

    /**
     * The checks themselves, with nothing remembered.
     *
     * Separate from `report()` so a test or a benchmark can measure what a cold report costs
     * without emptying a cache other readers are using.
     *
     * @param  list<string>|null  $only
     * @return array{
     *     scope: array<string, mixed>,
     *     counts: array<string, int>,
     *     severities: array<string, int>,
     *     confirmed: list<Finding>,
     *     warnings: list<Finding>,
     *     unknowns: list<Finding>,
     *     healthy: list<Finding>,
     *     methodology: array<string, mixed>,
     *     worked_out: array{at: string, changed_since: bool, being_worked_out: bool},
     * }
     */
    public function sweep(QualityScope $scope, ?array $only = null): array
    {
        $grouped = [
            Finding::CONFIRMED => [],
            Finding::WARNING => [],
            Finding::UNKNOWN => [],
            Finding::HEALTHY => [],
        ];

        $ran = 0;
        $notPermitted = 0;
        $rows = $this->kept?->open($scope);

        foreach ($this->checks() as $check) {
            if ($only !== null && ! in_array($check->key(), $only, true)) {
                continue;
            }

            $permission = $check->permission();

            // Who may be told at all comes first: asking for a permission while a file is written marks the
            // file as one its figures were left out of.
            if (($check instanceof AsksWhoIsReading && ! $check->isFor($scope->user))
                || ($permission !== null && ! $scope->user->mayReadFiguresOf($permission))) {
                $notPermitted++;

                continue;
            }

            $ran++;

            $found = $rows !== null && $check instanceof KeptForItsAccount
                ? $this->kept->findings($check, $scope, $rows, fn (QualityScope $one): array => $this->runOne($check, $one))
                : $this->runOne($check, $scope);

            foreach ($found as $finding) {
                $grouped[$finding->state][] = $finding;
            }
        }

        if ($rows !== null) {
            $this->kept->close($scope, $rows);
        }

        foreach ($grouped as $state => $findings) {
            usort($findings, static fn (Finding $a, Finding $b) => [$a->rank(), $a->check]
                <=> [$b->rank(), $b->check]);
            $grouped[$state] = array_values($findings);
        }

        $severities = array_fill_keys(Finding::SEVERITIES, 0);

        foreach ([...$grouped[Finding::CONFIRMED], ...$grouped[Finding::WARNING]] as $finding) {
            $severities[$finding->severity]++;
        }

        return [
            'scope' => $scope->describe(),
            'counts' => [
                'confirmed' => count($grouped[Finding::CONFIRMED]),
                'warnings' => count($grouped[Finding::WARNING]),
                'unknowns' => count($grouped[Finding::UNKNOWN]),
                'healthy' => count($grouped[Finding::HEALTHY]),
            ],
            'severities' => $severities,
            'confirmed' => $grouped[Finding::CONFIRMED],
            'warnings' => $grouped[Finding::WARNING],
            'unknowns' => $grouped[Finding::UNKNOWN],
            'healthy' => $grouped[Finding::HEALTHY],
            'methodology' => $this->howThisWasMeasured(
                $ran,
                $notPermitted,
                count(array_unique(array_map(
                    static fn (Finding $finding): string => $finding->check,
                    $grouped[Finding::UNKNOWN],
                ))),
                count($grouped[Finding::UNKNOWN]),
            ),
            'worked_out' => ($this->kept ?? new KeptFindings)->standing($scope, $rows ?? []),
        ];
    }

    /**
     * The findings a single check produced, with a thrown error turned into an honest unknown.
     *
     * @return list<Finding>
     */
    private function runOne(QualityCheck $check, QualityScope $scope): array
    {
        try {
            return $check->run($scope);
        } catch (Throwable $e) {
            report($e);

            return [new Finding(
                check: $check->key(),
                state: Finding::UNKNOWN,
                severity: Finding::NONE,
                title: [
                    'en' => 'This check could not be evaluated',
                    'ar' => 'تعذّر تقييم هذا الفحص',
                ],
                detail: [
                    'en' => 'The check itself failed, so this condition is unknown rather than '
                        .'clean. The error has been logged for the administrator; the other checks '
                        .'on this page ran normally.',
                    'ar' => 'أخفق الفحص نفسه، فهذه الحالة مجهولة لا سليمة. وسُجّل الخطأ للمسؤول؛ '
                        .'أما بقية الفحوص على هذه الصفحة فجرت على نحو طبيعي.',
                ],
                dataset: $check->dataset(),
                evidence: ['error' => $e::class],
                affectedMetrics: $check->affectedMetrics(),
                remediation: [
                    'en' => 'Report the error to the administrator with the time shown; the check '
                        .'will be evaluated again on the next visit to this page.',
                    'ar' => 'أبلغ المسؤول بالخطأ مع الوقت المعروض؛ وسيُقيَّم الفحص ثانيةً عند الزيارة '
                        .'التالية لهذه الصفحة.',
                ],
            )];
        }
    }

    /**
     * What §30 requires in place of a score, said plainly.
     *
     * @return array<string, mixed>
     */
    /**
     * The name avoids `methodology()` on purpose. A report's methodology is a property of
     * `ReportDefinition` that must only ever be read through `methodologyFor()`, so the tax caveat
     * cannot be dropped, and `TaxReportsTest` enforces that by refusing any direct read of that
     * property anywhere under `app/`. This method has nothing to do with it and must not look as
     * though it does — a name that only reads the same would make the guard cry wolf, and a guard
     * that cries wolf is the one somebody eventually relaxes.
     */
    /**
     * `$unknownConditions` counts conditions, `$unknownFindings` counts findings, and they are
     * different numbers on purpose: one condition can report several rows it could not settle.
     * The sentence this builds says "of the conditions that ran", so it must be given the first,
     * or an owner reads "3 of 24 conditions" off a screen where 24 ran and one failed.
     */
    private function howThisWasMeasured(int $ran, int $notPermitted, int $unknownConditions, int $unknownFindings): array
    {
        return [
            'conditions_total' => count($this->checks !== null ? QualityRegistry::conditions() : $this->checks()),
            'checks_run' => $ran,
            'checks_not_permitted' => $notPermitted,
            'conditions_unknown' => $unknownConditions,
            'findings_unknown' => $unknownFindings,
            'score' => null,
            'why_no_score' => [
                'en' => 'No quality percentage is published. A single number would have to weigh '
                    .'one unclassified tax against a month of missing invoices, and no defensible '
                    .'weighting exists between them — so any score would be arbitrary, and an owner '
                    .'would act on it. What is published instead is every condition, its state, and '
                    .'how many could not be evaluated at all.',
                'ar' => 'لا تُنشَر نسبة جودة. فالرقم الواحد كان عليه أن يوازن ضريبةً غير مصنَّفة بشهرٍ '
                    .'من الفواتير المفقودة، ولا يوجد ترجيح يُدافَع عنه بينهما — فأي درجة ستكون '
                    .'اعتباطية، وسيتصرّف المالك بناءً عليها. والمنشور بدلاً منها هو كل حالة وموضعها '
                    .'وكم منها تعذّر تقييمه أصلاً.',
            ],
            'unknown_coverage' => [
                'en' => $unknownConditions === 0
                    ? 'Every condition that ran reached a verdict.'
                    : $unknownConditions.' of the '.$ran.' conditions that ran could not reach a '
                        .'verdict, and are reported as unknown, never as healthy.',
                'ar' => $unknownConditions === 0
                    ? 'بلغت كل حالة جرى فحصها حكماً.'
                    : 'تعذّر على '.$unknownConditions.' من '.$ran
                        .' حالة جرى فحصها بلوغُ حكم، وتُعرَض مجهولةً لا سليمة.',
            ],
        ];
    }

    /** @return list<QualityCheck> */
    private function checks(): array
    {
        // Where nobody uses the connectivity center its conditions are none that somebody was not allowed to see.
        return $this->checks ?? array_values(array_filter(QualityRegistry::checks(), static fn (QualityCheck $check): bool => ! $check instanceof ConnectedSources || app(SourceReadiness::class)->isAsked()));
    }
}
