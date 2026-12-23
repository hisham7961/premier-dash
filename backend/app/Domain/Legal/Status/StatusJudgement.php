<?php

declare(strict_types=1);

namespace App\Domain\Legal\Status;

use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use Carbon\CarbonImmutable;

/**
 * What an obligation's status is, given what it rests on. The only place that decides.
 *
 * Pure: the same basis gives the same answer whenever it is asked, which is what lets an old
 * evaluation be replayed. Four rules it exists to keep:
 *
 * - nothing is compliant without accepted evidence that still stands, under a rule that was
 *   approved and covers the period;
 * - evidence nobody has decided on holds the duty under review and proves nothing;
 * - a date that passed with nothing recorded is a risk and not a breach. Only accepted evidence
 *   that the duty was not met makes it one;
 * - a duty of a period that was over before anybody looked is not even that. It may have been met
 *   before this platform was asked, so what is known of it is that nothing is;
 * - where nobody could tell whether the duty applies, the answer is that nobody could tell.
 */
final readonly class StatusJudgement
{
    /** Raised when a rule below changes, so a replay can say which edition it is comparing with. */
    public const EDITION = 1;

    public const NOT_REACHED = 'the_rule_does_not_reach_it';

    public const EXEMPTED = 'an_exemption_lets_it_go';

    public const UNDECIDED = 'nobody_could_tell_whether_it_applies';

    public const RULE_NOT_APPROVED = 'its_rule_is_not_approved';

    public const RULE_WITHDRAWN = 'its_rule_was_withdrawn';

    public const RULE_OUT_OF_DATE = 'its_rule_does_not_cover_the_period';

    public const NO_RULE = 'it_names_no_rule';

    public const FAILURE_SHOWN = 'accepted_evidence_shows_it_was_not_met';

    public const FULFILMENT_SHOWN = 'accepted_evidence_shows_it_was_met';

    public const AWAITING_REVIEW = 'evidence_awaits_a_decision';

    public const EVIDENCE_EXPIRED = 'the_evidence_expired';

    public const EVIDENCE_RULE_CHANGED = 'the_rule_changed_since_the_evidence_was_accepted';

    public const EVIDENCE_FILE_CHANGED = 'the_file_behind_the_evidence_changed';

    public const DATE_PASSED = 'its_date_passed_and_nothing_shows_it_was_met';

    public const DATE_NEAR = 'its_date_is_near_and_nothing_shows_it_was_met';

    public const FORECAST = LegalObligation::THRESHOLD_FORECAST;

    public const NOTHING_YET = 'nothing_shows_it_was_met_yet';

    public const NO_DATE = 'nothing_shows_it_was_met_and_no_date_is_known';

    public const NOTHING_RECORDED = 'nothing_is_recorded_about_it';

    /** @var list<string> */
    public const REASONS = [
        self::NOT_REACHED, self::EXEMPTED, self::UNDECIDED,
        self::RULE_NOT_APPROVED, self::RULE_WITHDRAWN, self::RULE_OUT_OF_DATE, self::NO_RULE,
        self::FAILURE_SHOWN, self::FULFILMENT_SHOWN, self::AWAITING_REVIEW,
        self::EVIDENCE_EXPIRED, self::EVIDENCE_RULE_CHANGED, self::EVIDENCE_FILE_CHANGED,
        self::DATE_PASSED, self::DATE_NEAR, self::FORECAST, self::NOTHING_YET, self::NO_DATE, self::NOTHING_RECORDED,
    ];

    /**
     * The reasons that mean the duty has no rule behind it anybody stands behind. It is counted
     * among the duties that apply and never among those that are met.
     *
     * @var list<string>
     */
    public const UNCOVERED = [self::RULE_NOT_APPROVED, self::RULE_WITHDRAWN, self::RULE_OUT_OF_DATE, self::NO_RULE];

    private const RULE_REASONS = [
        RuleStanding::NOT_APPROVED => self::RULE_NOT_APPROVED,
        RuleStanding::WITHDRAWN => self::RULE_WITHDRAWN,
        RuleStanding::OUTSIDE_ITS_DATES => self::RULE_OUT_OF_DATE,
        RuleStanding::NAMES_NO_RULE => self::NO_RULE,
    ];

    private const LAPSE_REASONS = [
        EvidenceStanding::EXPIRED => self::EVIDENCE_EXPIRED,
        EvidenceStanding::RULE_CHANGED => self::EVIDENCE_RULE_CHANGED,
        EvidenceStanding::FILE_CHANGED => self::EVIDENCE_FILE_CHANGED,
        EvidenceStanding::FILE_GONE => self::EVIDENCE_FILE_CHANGED,
    ];

    private function __construct(public string $status, public string $because) {}

    public static function of(StatusBasis $basis): self
    {
        if ($basis->applicability !== 'yes' && $basis->applicability !== 'no' && $basis->applicability !== 'exempt') {
            return new self(LegalObligation::UNKNOWN, self::UNDECIDED);
        }

        if (! in_array($basis->rule, RuleStanding::SUPPORTS, true)) {
            // Whatever it answered, it answered on a rule nobody stands behind for this period.
            return new self(LegalObligation::UNDER_REVIEW, self::RULE_REASONS[$basis->rule] ?? self::NO_RULE);
        }

        if ($basis->applicability === 'exempt') {
            return new self(LegalObligation::NOT_APPLICABLE, self::EXEMPTED);
        }

        if ($basis->applicability === 'no') {
            return $basis->indication === LegalObligation::THRESHOLD_FORECAST
                ? new self(LegalObligation::AT_RISK, self::FORECAST)
                : new self(LegalObligation::NOT_APPLICABLE, self::NOT_REACHED);
        }

        return self::ofADutyThatApplies($basis);
    }

    private static function ofADutyThatApplies(StatusBasis $basis): self
    {
        $latest = self::latest($basis->standing(EvidenceStanding::STANDS));

        if ($latest !== null) {
            return $latest['shows'] === LegalObligationEvidence::FAILURE
                ? new self(LegalObligation::NON_COMPLIANT, self::FAILURE_SHOWN)
                : new self(LegalObligation::COMPLIANT, self::FULFILMENT_SHOWN);
        }

        if ($basis->standing(EvidenceStanding::AWAITING) !== []) {
            return new self(LegalObligation::UNDER_REVIEW, self::AWAITING_REVIEW);
        }

        $lapsed = self::latest($basis->standing(...EvidenceStanding::LAPSED));
        [$status, $because] = self::byDate($basis);

        // What the evidence stopped proving says more than the date does, so it is the reason given
        // whichever status the date leads to.
        return new self($status, $lapsed === null ? $because : self::LAPSE_REASONS[$lapsed['standing']]);
    }

    /** @return array{0: string, 1: string} */
    private static function byDate(StatusBasis $basis): array
    {
        if ($basis->isUntold) {
            return [LegalObligation::UNKNOWN, self::NOTHING_RECORDED];
        }

        if ($basis->dueOn === null) {
            return [LegalObligation::PENDING, self::NO_DATE];
        }

        if ($basis->dueOn < $basis->today) {
            return [LegalObligation::AT_RISK, self::DATE_PASSED];
        }

        $near = CarbonImmutable::parse($basis->today)->addDays($basis->nearDays)->toDateString();

        return $basis->dueOn <= $near
            ? [LegalObligation::AT_RISK, self::DATE_NEAR]
            : [LegalObligation::PENDING, self::NOTHING_YET];
    }

    /**
     * The record that speaks last. A return filed late settles the notice that came before it, and
     * on the same day the one showing a failure is believed.
     *
     * @param  list<array{id: int, version: int, shows: string, standing: string, on: string}>  $records
     * @return array{id: int, version: int, shows: string, standing: string, on: string}|null
     */
    private static function latest(array $records): ?array
    {
        usort($records, static fn (array $a, array $b): int => [$a['on'], $a['shows'] === LegalObligationEvidence::FAILURE, $a['id']]
            <=> [$b['on'], $b['shows'] === LegalObligationEvidence::FAILURE, $b['id']]);

        return $records === [] ? null : $records[array_key_last($records)];
    }

    /** @return array{code: string, en: string, ar: string} */
    public static function explain(string $because): array
    {
        // A duty nobody has judged yet has no reason to give, and says so.
        $said = $because === '' ? 'nobody_has_worked_it_out_yet' : $because;

        return [
            'code' => $because,
            'en' => (string) __('monitoring.because.'.$said, [], 'en'),
            'ar' => (string) __('monitoring.because.'.$said, [], 'ar'),
        ];
    }
}
