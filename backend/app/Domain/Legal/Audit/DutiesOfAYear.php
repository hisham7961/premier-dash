<?php

declare(strict_types=1);

namespace App\Domain\Legal\Audit;

use App\Domain\Access\Book;
use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Obligations\AskedDuty;
use App\Domain\Legal\Obligations\DutiesOfThen;
use App\Domain\Legal\Obligations\NotWorkedOut;
use App\Domain\Legal\Rules\LawOfAPlace;
use App\Domain\Legal\Status\ObligationJudge;
use App\Domain\Legal\Tax\TaxesOnRecord;
use App\Models\LegalAuditRun;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;

/**
 * What the law of a year asked for, beside what is on record: its returns, renewals and registrations, what
 * followed from something that happened, and the limits to register at.
 *
 * Asked by the rules in force on the day each period ended or each thing happened, with what was on record
 * of the company for that day. It writes no duty down and changes none. Nothing on record is said as that:
 * the thing may have been done all the same. The days for which no approved rule of a place is on file are
 * named, and a year in which none spoke at all is not a year in which nothing was asked for.
 */
final readonly class DutiesOfAYear implements PeriodCheck
{
    /** Whether the rule applied turns on something nobody has recorded for that day. */
    public const NOT_ALL_KNOWN = 'what_decides_it_is_not_on_record';

    /** No approved rule of a place about returns, renewals or events is on file for some days. */
    public const NO_RULE_ON_FILE = 'no_rule_of_the_place_was_on_file';

    /** Of one rule in one year, as many duties are named in a finding as somebody would read. The number of all of them is said. */
    private const NAMED = 60;

    public function __construct(
        private DutiesOfThen $law,
        private LimitsOfAYear $limits,
        private ObligationJudge $judge,
        private TaxesOnRecord $known,
        private EntityClock $clock,
    ) {}

    public function of(LegalAuditRun $run, LegalEntity $entity, AuditPeriod $period, array $scope): PeriodOutcome
    {
        $today = $this->clock->today($entity)->toDateString();
        $found = $this->law->between($entity, $period->start, $period->end, renewedToo: true);
        // What was paid before a company on Odoo was linked stays with the entity's own books, and is on record still.
        $record = DutiesOnRecord::read($this->judge, $this->known, $entity, [...$run->companyIds(), Book::ofEntity($entity)], $period, $today);
        $limits = $this->limits->of($entity, $period, $run->scope_from?->toDateString() === $period->start->toDateString(), $record);
        [$asked, $versions] = self::onceEach($found['asked']);
        $lines = array_map(static fn (array $line): array => self::inTime($line, $today), [
            ...array_map(static fn (AskedDuty $one): array => self::line($one, $record->about($one)), $asked), ...$limits['lines'],
        ]);
        $compared = ['items' => $lines, 'gaps' => self::gaps($found, $limits['gaps'])];

        if (array_sum($found['places']) + $limits['spoke'] === 0) {
            $isContested = array_any($compared['gaps'], static fn (array $gap): bool => $gap['why'] === DutiesOfThen::CONTESTED);

            return PeriodOutcome::notChecked($isContested ? Unavailable::RULES_DO_NOT_SETTLE_IT : Unavailable::NO_LEGAL_COVERAGE, $isContested ? [
                'en' => 'Two approved versions of the same rule cover this year in every place this company was in, so what the law asked for was not worked out.',
                'ar' => 'تغطي نسختان معتمَدتان من القاعدة نفسها هذه السنة في كل مكان كانت فيه هذه الشركة، فلم يُستخلص ما طلبه القانون.',
            ] : [
                'en' => 'No approved rule about returns, renewals or registrations is on file for this year in any place this company was in. What the law asked for is not known, which is not the same as nothing being asked for.',
                'ar' => 'لا توجد قاعدة معتمَدة عن الإقرارات أو التجديدات أو التسجيلات لهذه السنة في أي مكان كانت فيه هذه الشركة. وما طلبه القانون غير معروف، وهذا لا يعني أنه لم يطلب شيئاً.',
            ], $compared);
        }

        return PeriodOutcome::examined([...$versions, ...$limits['versions']], self::findings($lines, $period, $scope), $compared);
    }

    /**
     * Each duty once, whichever of several rules asked for it. One that certainly applied speaks before one
     * nobody could settle, and what no rule asked of this company is left out.
     *
     * @param  list<AskedDuty>  $all
     * @return array{0: list<AskedDuty>, 1: list<int>} with every version that answered yes or could not say
     */
    private static function onceEach(array $all): array
    {
        $once = [];
        $versions = [];

        foreach ($all as $one) {
            if ($one->verdict->isNo()) {
                continue;
            }

            $versions[] = (int) $one->version->id;
            $held = $once[$one->name()] ?? null;

            if ($held === null || ($held->verdict->isUnknown() && $one->verdict->isYes())) {
                $once[$one->name()] = $one;
            }
        }

        return [array_values($once), $versions];
    }

    /**
     * @param  array{stands: string, shown_on: string|null, shown_by: string|null, duty_id: int|null, reason: string|null}  $shown
     * @return array<string, mixed>
     */
    private static function line(AskedDuty $asked, array $shown): array
    {
        $event = $asked->behind['event'] ?? null;
        $isOpen = in_array($shown['stands'], [ComparedLine::NOTHING_ON_RECORD, ComparedLine::NOT_SETTLED], true);

        return [
            'kind' => (string) $asked->rule->kind,
            'rule_id' => (int) $asked->rule->id,
            'rule_version_id' => (int) $asked->version->id,
            'jurisdiction_id' => (int) $asked->place->id,
            'key' => $asked->key,
            'from' => $asked->when['period_start'] ?? null,
            'to' => $asked->when['period_end'] ?? null,
            'happened_on' => $event === null ? null : $asked->about->toDateString(),
            // What it followed from, for the sentence that says it. Never a name or an amount.
            'event' => $event,
            'due_on' => $asked->deadline->on?->toDateString(),
            'no_date' => $asked->deadline->absent,
            ...$shown,
            'missing' => [],
            ...match (true) {
                $isOpen && $asked->isExcused() => ['stands' => ComparedLine::EXCUSED, 'reason' => null],
                // Nothing is said to be missing where nobody knows whether it was asked for.
                $shown['stands'] === ComparedLine::NOTHING_ON_RECORD && $asked->verdict->isUnknown() => [
                    'stands' => ComparedLine::NOT_SETTLED, 'reason' => self::NOT_ALL_KNOWN, 'missing' => $asked->gaps,
                ],
                default => [],
            },
        ];
    }

    /**
     * Whether what is on record was in time, and whether the time is over where nothing is.
     *
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    private static function inTime(array $line, string $today): array
    {
        $due = $line['due_on'];

        return [...$line, 'stands' => match (true) {
            $due === null => $line['stands'],
            $line['stands'] === ComparedLine::ON_RECORD && $line['shown_on'] !== null && $line['shown_on'] > $due => ComparedLine::AFTER_ITS_DAY,
            $line['stands'] === ComparedLine::NOTHING_ON_RECORD && $due >= $today => ComparedLine::NOT_DUE_YET,
            default => $line['stands'],
        }];
    }

    /**
     * What this year could not be asked about, by rule and by place.
     *
     * @param  array<string, mixed>  $found  as {@see DutiesOfThen::between()} answers
     * @param  list<array{why: string, rule_id: int|null}>  $ofLimits
     * @return list<array{why: string, rule_id: int|null, jurisdiction_id: int|null, from: string|null, to: string|null}>
     */
    private static function gaps(array $found, array $ofLimits): array
    {
        $gaps = [];
        $say = static function (string $why, ?int $rule = null, ?int $place = null, ?string $from = null, ?string $to = null) use (&$gaps): void {
            $gaps[implode('|', [$why, $rule, $place, $from])] = ['why' => $why, 'rule_id' => $rule, 'jurisdiction_id' => $place, 'from' => $from, 'to' => $to];
        };

        foreach (self::withoutARule($found['silent']) as $place => $days) {
            foreach ($days as $some) {
                $say(self::NO_RULE_ON_FILE, null, $place, $some['from'], $some['to']);
            }
        }

        foreach ($found['switched_off'] as $place) {
            $say(NotWorkedOut::SWITCHED_OFF, null, $place);
        }

        foreach ([...$found['gaps'], ...$ofLimits] as $gap) {
            $say($gap['why'], $gap['rule_id']);
        }

        return array_values($gaps);
    }

    /**
     * The days for which neither a place nor anything it is part of has a rule on file, for each place the
     * company was in that no other of them lies inside.
     *
     * A state without rules of its own answers to those of its country, and is not said to have none.
     *
     * @param  array<int, list<array{from: string, to: string}>>  $silent
     * @return array<int, list<array{from: string, to: string}>>
     */
    private static function withoutARule(array $silent): array
    {
        $lines = [];

        foreach (array_keys($silent) as $place) {
            $lines[$place] = LawOfAPlace::reaching($place);
        }

        $found = [];

        foreach ($lines as $place => $line) {
            $holdsAnother = array_any($lines, static fn (array $other, int $of): bool => $of !== $place && in_array($place, $other, true));

            if ($holdsAnother) {
                continue;
            }

            $days = $silent[$place];

            foreach (array_slice($line, 1) as $above) {
                $days = isset($silent[$above]) ? self::both($days, $silent[$above]) : $days;
            }

            $found[$place] = $days;
        }

        return array_filter($found);
    }

    /**
     * @param  list<array{from: string, to: string}>  $some
     * @param  list<array{from: string, to: string}>  $others
     * @return list<array{from: string, to: string}>
     */
    private static function both(array $some, array $others): array
    {
        $shared = [];

        foreach ($some as $one) {
            foreach ($others as $other) {
                [$from, $to] = [max($one['from'], $other['from']), min($one['to'], $other['to'])];

                if ($from <= $to) {
                    $shared[] = ['from' => $from, 'to' => $to];
                }
            }
        }

        return $shared;
    }

    /**
     * One finding for each rule nothing shows was followed, and one for each that was followed late.
     *
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $scope
     * @return list<AuditFinding>
     */
    private static function findings(array $lines, AuditPeriod $period, array $scope): array
    {
        $byRule = [];

        foreach ($lines as $line) {
            $byRule[$line['rule_id'].'|'.$line['jurisdiction_id']][] = $line;
        }

        $findings = [];

        foreach ($byRule as $asked) {
            $findings = [
                ...$findings,
                self::finding(FindingType::NOTHING_SHOWS_A_DUTY_WAS_MET, FindingConfidence::INCOMPLETE_EVIDENCE, 'duties_without_a_record', [ComparedLine::NOTHING_ON_RECORD, ComparedLine::NOT_MET], $asked, $period, $scope, [
                    'en' => 'Look for the return, the licence or the certificate, or whatever else shows that it was done, and put it to the duty as evidence. Where it was not done, take it to whoever advises the company before anything is filed late.',
                    'ar' => 'ابحث عن الإقرار أو الترخيص أو الشهادة أو أي شيء آخر يبيّن أنه أُنجز، وأرفقه بالالتزام دليلاً. وإن لم يُنجز فاعرضه على من يقدّم المشورة للشركة قبل تقديم أي شيء متأخر.',
                ]),
                self::finding(FindingType::DUTY_MET_AFTER_ITS_LAST_DAY, FindingConfidence::RULE_APPLIED, 'duties_met_late', [ComparedLine::AFTER_ITS_DAY], $asked, $period, $scope, [
                    'en' => 'Check the day on record against the receipt, and whether the authority gave more time. If it was late, see whether a penalty followed and whether it was paid.',
                    'ar' => 'راجع اليوم المسجَّل مقابل الإيصال، وتحقق مما إذا كانت الجهة قد منحت مهلة إضافية. وإن كان متأخراً فانظر هل ترتبت عليه غرامة وهل سُدّدت.',
                ]),
            ];
        }

        return array_values(array_filter($findings));
    }

    /**
     * @param  list<string>  $states
     * @param  list<array<string, mixed>>  $asked  everything one rule asked for in the year
     * @param  array<string, mixed>  $scope
     * @param  array{en: string, ar: string}  $remediation
     */
    private static function finding(string $type, string $confidence, string $kind, array $states, array $asked, AuditPeriod $period, array $scope, array $remediation): ?AuditFinding
    {
        $those = array_values(array_filter($asked, static fn (array $line): bool => in_array($line['stands'], $states, true)));

        if ($those === []) {
            return null;
        }

        $versions = array_values(array_unique(array_column($those, 'rule_version_id')));

        return new AuditFinding(
            type: $type,
            scope: $scope,
            evidence: [[
                'kind' => $kind, 'period_key' => $period->key,
                'rule_id' => $those[0]['rule_id'], 'rule_kind' => $those[0]['kind'],
                'jurisdiction_id' => $those[0]['jurisdiction_id'], 'rule_version_ids' => $versions,
                'rules' => self::whenEachSpoke($versions, $period),
                'asked_for' => count($asked), 'how_many' => count($those),
                'duties' => array_map(
                    static fn (array $line): array => array_intersect_key($line, array_flip(['from', 'to', 'happened_on', 'due_on', 'shown_on', 'stands'])),
                    array_slice($those, 0, self::NAMED),
                ),
            ]],
            methodologyByLocale: FindingType::describe($type),
            confidence: $confidence,
            affectedPeriods: [$period->key],
            remediation: $remediation,
            ruleVersionIds: $versions,
        );
    }

    /**
     * @param  list<int>  $versions
     * @return list<array{rule_key: string, rule_version_id: int, from: string, to: string}>
     */
    private static function whenEachSpoke(array $versions, AuditPeriod $period): array
    {
        [$opens, $closes] = [$period->start->toDateString(), $period->end->toDateString()];

        return HistoricalAudit::whenEachGoverned(LegalRuleVersion::query()->with('rule:id,key')->findMany($versions)
            ->map(static fn (LegalRuleVersion $version): array => [
                'rule_key' => (string) $version->rule?->key, 'rule_version_id' => (int) $version->id,
                'from' => max($opens, $version->effective_from?->toDateString() ?? $opens), 'to' => min($closes, $version->effective_to?->toDateString() ?? $closes),
            ])->values()->all());
    }
}
