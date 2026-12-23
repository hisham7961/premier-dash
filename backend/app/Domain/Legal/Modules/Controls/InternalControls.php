<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Controls;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Support\Figures;
use App\Domain\Support\PeriodName;
use App\Models\ComplianceControl;
use App\Models\ComplianceControlException;
use App\Models\ComplianceControlTest;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The internal-control framework's figures and its two guarded acts — V4 §24 (R24.26, R24.27).
 *
 * ## An incomplete control is excluded from the count, in both directions
 *
 * R24.26: *"a control missing any of these five is incomplete and must report itself as incomplete"*
 * and *"is excluded from every coverage count"*. {@see self::coverage()} leaves it out of the
 * numerator **and** the denominator, and publishes the excluded count beside the figure.
 *
 * Leaving it out of the denominator is the part worth arguing. Counting an incomplete control as a
 * failure overstates the problem and invites somebody to improve the number by deleting the
 * definition, which destroys the record of an intention. Counting it as a pass is the reassuring lie
 * §4 exists to forbid. Excluding it and saying so is what the compliance score already does with an
 * obligation whose applicability nobody could decide, and this is the same judgement about the same
 * kind of ignorance.
 *
 * ## A test that could not be performed is not a test that passed
 *
 * `not_evaluated` is counted as neither effective nor ineffective. §35: unknown is not compliant.
 *
 * ## The two acts this class guards
 *
 * {@see self::recordTest()} and {@see self::closeException()}. The second is where R24.27's
 * separation of duties lives — and the service check is the second line of defence, not the first:
 * the exception table carries the tester's id through a composite foreign key and a CHECK refuses
 * `closed_by = tested_by` at the database. The method still refuses, with a sentence, because a
 * constraint violation surfacing as a 500 tells the person at the keyboard nothing about why.
 */
final readonly class InternalControls
{
    /**
     * How recently a control must have been tested to count as tested at all.
     *
     * A year, because the longest frequency a control may declare is annual: a bound shorter than
     * the slowest permitted test would mark a control that is being tested exactly as designed as
     * untested. Published as a constant so the route and the figure cannot disagree about it.
     */
    public const DEFAULT_WINDOW_DAYS = 365;

    /**
     * How much of this scope's control framework is tested and effective.
     *
     * The window matters and is published: a control tested two years ago is not a tested control,
     * and a coverage figure that counted it would say the framework is working when nobody has
     * looked since.
     */
    public function coverage(?CarbonImmutable $asOf = null, int $withinDays = self::DEFAULT_WINDOW_DAYS, ?int $entityId = null): Metric
    {
        $asOf ??= CarbonImmutable::now();
        $since = $asOf->subDays($withinDays)->toDateString();

        /** @var list<ComplianceControl> $controls */
        $controls = ComplianceControl::query()
            ->active()
            ->when($entityId !== null, static fn ($query) => $query->where('legal_entity_id', $entityId))
            ->get()
            ->all();

        if ($controls === []) {
            return Metric::unavailable(
                Unavailable::NO_ACTIVITY,
                'No internal control is defined yet, which is not the same as a framework that is working.',
                ['controls_defined' => 0],
                'لم يُعرَّف أي ضابط داخلي بعد. وهذا لا يعني أن الضوابط تعمل.',
            );
        }

        $complete = [];
        $incomplete = [];

        foreach ($controls as $control) {
            if ($control->isComplete()) {
                $complete[] = $control;

                continue;
            }

            $incomplete[] = $control;
        }

        if ($complete === []) {
            return Metric::unavailable(
                Unavailable::NO_ACTIVITY,
                sprintf('Controls whose definition is not complete: %d. None can be counted until it is.', count($incomplete)),
                $this->incompleteMeta($incomplete) + ['controls_complete' => 0],
                sprintf('الضوابط التي لم يكتمل تعريفها: %d. ولا يُحتسب أي منها قبل اكتماله.', count($incomplete)),
            );
        }

        $ids = array_map(static fn (ComplianceControl $c): int => (int) $c->id, $complete);

        // Effective within the window. Counted from the controls rather than from the tests, so a
        // control tested five times does not weigh five times as much as one tested once.
        $effective = (int) ComplianceControlTest::query()
            ->whereIn('compliance_control_id', $ids)
            ->where('result', ControlVocabulary::EFFECTIVE)
            ->whereDate('tested_on', '>=', $since)
            ->distinct()
            ->count('compliance_control_id');

        $untested = count($complete) - (int) ComplianceControlTest::query()
            ->whereIn('compliance_control_id', $ids)
            ->whereDate('tested_on', '>=', $since)
            ->distinct()
            ->count('compliance_control_id');

        $percent = BigDecimal::of($effective)
            ->multipliedBy(100)
            ->dividedBy(count($complete), 2, RoundingMode::HalfUp);

        $meta = [
            'numerator' => $effective,
            'denominator' => count($complete),
            'numerator_is' => 'completely defined controls with an effective test inside the window',
            'denominator_is' => 'completely defined active controls',
            'window_days' => $withinDays,
            'tested_from' => $since,
            'controls_not_tested_in_window' => $untested,
            'open_exceptions' => (int) ComplianceControlException::query()
                ->stillOpen()
                ->when($entityId !== null, static fn ($query) => $query->where('legal_entity_id', $entityId))
                ->count(),
        ] + $this->incompleteMeta($incomplete);

        if ($incomplete === [] && $untested === 0) {
            return Metric::ok($percent, $meta);
        }

        $gaps = [];
        $gapsAr = [];

        if ($incomplete !== []) {
            $gaps[] = sprintf(
                'controls missing part of their definition, counted as neither effective nor '
                .'ineffective: %d',
                count($incomplete),
            );
            $gapsAr[] = sprintf(
                'ضوابط ينقص تعريفها ولا تُحتسب فعّالة ولا غير فعّالة، وعددها %d',
                count($incomplete),
            );
        }

        if ($untested > 0) {
            $gaps[] = sprintf('controls not tested inside the window at all: %d', $untested);
            $gapsAr[] = sprintf('ضوابط لم تُختبر داخل النافذة إطلاقاً، وعددها %d', $untested);
        }

        return Metric::estimated(
            $percent,
            'Covers part of the framework: '.implode('; ', $gaps).'.',
            $meta,
            'يغطي جزءاً من الإطار: '.implode('؛ ', $gapsAr).'.',
        );
    }

    /**
     * Record a control test as performed, and raise an exception where it failed — R24.27.
     *
     * The exception is created in the same transaction as the failing test deliberately: the
     * requirement is *"open an exception … for every failure"*, and a two-step that could succeed
     * halfway is how a failed test ends up with nothing tracking it.
     *
     * @param  list<array<string, mixed>>|list<string>  $evidenceExamined
     * @return array{test: ComplianceControlTest, exception: ComplianceControlException|null}
     */
    public function recordTest(
        ComplianceControl $control,
        int $testedBy,
        string $result,
        string $periodStart,
        string $periodEnd,
        array $evidenceExamined,
        ?string $note = null,
        string $exceptionSeverity = 'high',
        ?CarbonImmutable $asOf = null,
    ): array {
        if (! in_array($result, ControlVocabulary::RESULTS, true)) {
            throw new \InvalidArgumentException('Unknown control test result: '.$result.'.');
        }

        if ($result !== ControlVocabulary::NOT_EVALUATED && $evidenceExamined === []) {
            throw new \InvalidArgumentException(
                'A control test that reached a result examined something. Record what was examined, '
                .'or record the result as "not_evaluated" — which is the honest record of a test '
                .'that could not be performed.',
            );
        }

        $asOf ??= CarbonImmutable::now();

        return DB::transaction(function () use (
            $control, $testedBy, $result, $periodStart, $periodEnd, $evidenceExamined, $note, $exceptionSeverity, $asOf
        ): array {
            /** @var ComplianceControlTest $test */
            $test = ComplianceControlTest::query()->create([
                'compliance_control_id' => $control->id,
                'legal_entity_id' => $control->legal_entity_id,
                'tested_by' => $testedBy,
                'tested_on' => $asOf->toDateString(),
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'evidence_examined' => array_values($evidenceExamined),
                'result' => $result,
                'note' => $note,
                'recorded_at' => $asOf->utc(),
            ]);

            if ($result !== ControlVocabulary::INEFFECTIVE) {
                return ['test' => $test, 'exception' => null];
            }

            /** @var ComplianceControlException $exception */
            $exception = ComplianceControlException::query()->create([
                'compliance_control_id' => $control->id,
                'legal_entity_id' => $control->legal_entity_id,
                'compliance_control_test_id' => $test->id,
                'tested_by' => $testedBy,
                'severity' => $exceptionSeverity,
                'description' => sprintf(
                    'Control %s tested ineffective for the period %s to %s.',
                    Figures::name((string) $control->control_key),
                    PeriodName::day($periodStart, 'en'),
                    PeriodName::day($periodEnd, 'en'),
                ),
                'description_ar' => sprintf(
                    'اختُبر الضابط %s فتبيّن أنه غير فعّال للفترة من %s إلى %s.',
                    Figures::name((string) $control->control_key),
                    PeriodName::day($periodStart, 'ar'),
                    PeriodName::day($periodEnd, 'ar'),
                ),
                // The control's owner carries the remediation unless somebody reassigns it. Null
                // where the control has no owner, which is one of the five parts it is missing.
                'owner_user_id' => $control->owner_user_id,
                'state' => ControlVocabulary::EXCEPTION_OPEN,
                'recorded_at' => $asOf->utc(),
            ]);

            return ['test' => $test, 'exception' => $exception];
        });
    }

    /**
     * Close an exception against recorded remediation evidence, by somebody who is not the tester.
     *
     * @throws \InvalidArgumentException When the evidence is missing or the closer tested it.
     */
    public function closeException(
        ComplianceControlException $exception,
        int $closedBy,
        string $remediationEvidenceReference,
        ?CarbonImmutable $asOf = null,
    ): ComplianceControlException {
        if (trim($remediationEvidenceReference) === '') {
            throw new \InvalidArgumentException(
                'An exception closes against recorded remediation evidence. A closure on somebody\'s '
                .'word reads as remediated for as long as the register exists.',
            );
        }

        if ($closedBy === (int) $exception->tested_by) {
            throw new \InvalidArgumentException(
                'An exception is closed by somebody distinct from the tester whose test raised it.',
            );
        }

        if (! $exception->isOpen()) {
            throw new \InvalidArgumentException('This exception is already closed.');
        }

        $exception->forceFill([
            'state' => ControlVocabulary::EXCEPTION_CLOSED,
            'closed_by' => $closedBy,
            'closed_at' => $asOf ?? CarbonImmutable::now(),
            'remediation_evidence_reference' => $remediationEvidenceReference,
        ])->save();

        return $exception;
    }

    /**
     * What an incomplete control is missing, named per control.
     *
     * @param  list<ComplianceControl>  $incomplete
     * @return array<string, mixed>
     */
    private function incompleteMeta(array $incomplete): array
    {
        return [
            'controls_incomplete' => count($incomplete),
            'controls_incomplete_is' => 'definitions missing at least one of: '
                .implode(', ', ControlVocabulary::REQUIRED_PARTS),
            'incomplete_controls' => array_map(
                static fn (ComplianceControl $c): array => [
                    'id' => (int) $c->id,
                    'control_key' => (string) $c->control_key,
                    'missing' => $c->missingParts(),
                ],
                array_slice($incomplete, 0, 50),
            ),
        ];
    }
}
