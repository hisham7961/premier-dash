<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\Recurrence;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Enterprise\Terms\TermDates;
use App\Domain\Legal\Calendar\DateStanding;
use App\Domain\Legal\Calendar\DayOff;
use App\Domain\Legal\Calendar\HolidayLists;
use App\Domain\Legal\Calendar\LegalCalendar;
use App\Domain\Legal\Calendar\WorkingDay;
use App\Domain\Legal\Derived\DerivedFigures;
use App\Domain\Legal\Fetch\FetchOutcome;
use App\Domain\Legal\LegalSettings;
use App\Domain\Legal\Monitoring\ChangeRecommendations;
use App\Domain\Legal\Monitoring\Restatements;
use App\Domain\Legal\Monitoring\RuleConflicts;
use App\Domain\Legal\Monitoring\RuleProvenance;
use App\Domain\Legal\Monitoring\SourceChanges;
use App\Domain\Legal\Monitoring\SourceCoverage;
use App\Domain\Legal\Monitoring\SourceHealth;
use App\Domain\Legal\Monitoring\SourceTexts;
use App\Domain\Legal\Monitoring\Watch\MonitoringSubjects;
use App\Domain\Legal\Monitoring\Watch\SettlementWatcher;
use App\Domain\Legal\Monitoring\Watch\WatchedCompanies;
use App\Domain\Legal\Obligations\CompanyEvidence;
use App\Domain\Legal\Obligations\DeadlineResolver;
use App\Domain\Legal\Obligations\FactEvidence;
use App\Domain\Legal\Obligations\ObligationDesk;
use App\Domain\Legal\Obligations\ObligationRegistry;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\SourceRegistry;
use App\Domain\Legal\Status\EvidenceRegister;
use App\Domain\Legal\Status\EvidenceStanding;
use App\Domain\Legal\Status\MissingFacts;
use App\Domain\Legal\Status\RuleStanding;
use App\Domain\Legal\Status\StatusJudgement;
use App\Domain\Legal\Status\StatusOverrides;
use App\Domain\Legal\Status\StatusView;
use App\Domain\Legal\Work\Inbox;
use App\Domain\Legal\Work\StandingTasks;
use App\Domain\Legal\Work\WorkHolder;
use App\Domain\Reporting\Definition\StatusLabels;
use App\Models\LegalChangeImpact;
use App\Models\LegalChangeRecommendation;
use App\Models\LegalEntityRegistration;
use App\Models\LegalMonitoringRun;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use App\Models\LegalRestatement;
use App\Models\LegalSource;
use App\Models\LegalSourceChange;
use App\Models\LegalSourceText;
use App\Models\LegalSourceVersion;
use App\Models\LegalStandingTask;
use App\Models\Task;
use App\Providers\Legal\BooksForMonitoring;
use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionClassConstant;

/**
 * The words a compliance status is said in, and that none of them is ever shown as a bare code.
 *
 * The codes are written where they are decided and the sentences live in two language files, and
 * nothing in PHP connects the two. A code nobody wrote a sentence for is found here.
 */
final class LegalStatusVocabularyTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function said(string $locale): array
    {
        /** @var array<string, mixed> */
        return require dirname(__DIR__, 2)."/lang/{$locale}/monitoring.php";
    }

    /** @param  class-string  $class */
    private static function source(string $class): string
    {
        return (string) file_get_contents((string) (new ReflectionClass($class))->getFileName());
    }

    #[Test]
    public function the_seven_compliance_statuses_stay_seven_and_each_is_bilingual(): void
    {
        self::assertSame(
            ['compliant', 'pending', 'at_risk', 'non_compliant', 'unknown', 'not_applicable', 'under_review'],
            LegalObligation::STATUSES,
        );
        self::assertEqualsCanonicalizing(LegalObligation::STATUSES, array_keys(LegalObligation::LABELS));

        foreach (LegalObligation::LABELS as $status => $label) {
            self::assertNotSame('', trim($label['en']), $status);
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $label['ar'], $status);
        }

        // The words a report file prints are the words the screens print.
        self::assertSame(LegalObligation::LABELS, StatusLabels::sets()[StatusLabels::COMPLIANCE_STATUS]);

        self::assertCount(7, array_unique(array_column(LegalObligation::LABELS, 'en')));
        self::assertCount(7, array_unique(array_column(LegalObligation::LABELS, 'ar')));
    }

    #[Test]
    public function every_reason_and_standing_has_a_sentence_in_both_languages(): void
    {
        foreach (['en', 'ar'] as $locale) {
            $said = self::said($locale);

            // Two that are not of the rules: a person decided, and nobody has yet.
            self::assertEqualsCanonicalizing([...StatusJudgement::REASONS, 'an_approved_override', 'nobody_has_worked_it_out_yet'], array_keys($said['because']), $locale);
            self::assertEqualsCanonicalizing(RuleStanding::ALL, array_keys($said['rule_standing']), $locale);
            self::assertEqualsCanonicalizing(EvidenceStanding::ALL, array_keys($said['evidence_standing']), $locale);
            self::assertEqualsCanonicalizing(array_keys(MissingFacts::GAPS), array_keys($said['gap']), $locale);
            self::assertEqualsCanonicalizing(array_keys(MissingFacts::NO_DATE), array_keys($said['no_date']), $locale);
            self::assertEqualsCanonicalizing(MissingFacts::REMEDIES, array_keys($said['remedy']), $locale);
            self::assertEqualsCanonicalizing(RuleOutcome::ANCHORS, array_keys($said['anchor']), $locale);
            self::assertEqualsCanonicalizing(StatusView::APPLIES_BECAUSE, array_keys($said['applies_because']), $locale);
        }
    }

    #[Test]
    public function every_gap_a_rule_can_meet_says_whose_move_it_is(): void
    {
        preg_match_all("/\[null, '([a-z_]+)'\]|= '([a-z_]+_[a-z_]+)';/", self::source(FactEvidence::class).self::source(CompanyEvidence::class), $facts);
        preg_match_all("/gap\(\s*\\\$answer,\s*'([a-z_]+)'|\[null, '([a-z_]+)'\]|: '(the_figures_[a-z_]+)'/", self::source(DerivedFigures::class), $derived);
        preg_match_all("/none\('([a-z_]+)|\? '([a-z_]+)'|: '([a-z_]+)'\.|, '((?:the|no)_[a-z_]+)'\]|'((?:the|no)_[a-z_]+)',/", self::source(DeadlineResolver::class), $dates);

        $flat = static fn (array $found): array => array_values(array_unique(array_filter(array_merge(...array_slice($found, 1)))));

        $gaps = [...$flat($facts), ...$flat($derived)];
        self::assertGreaterThan(18, count($gaps), 'the source is written another way now and this reads too little of it');
        self::assertSame([], array_values(array_diff($gaps, array_keys(MissingFacts::GAPS))));

        $absences = $flat($dates);
        self::assertGreaterThan(9, count($absences));
        self::assertSame([], array_values(array_diff($absences, array_keys(MissingFacts::NO_DATE))));
    }

    #[Test]
    public function every_refusal_has_a_sentence_in_both_languages(): void
    {
        $codes = (new ReflectionClass(WorkHolder::class))->getConstants();

        foreach ([
            EvidenceRegister::class, StatusOverrides::class, ObligationDesk::class, ObligationRegistry::class, ApprovalGate::class,
            SourceRegistry::class, SourceChanges::class, SourceTexts::class, SourceCoverage::class, ChangeRecommendations::class, Restatements::class,
            HolidayLists::class, StandingTasks::class,
        ] as $class) {
            $source = self::source($class);

            // `[null, ['code']]`, `? 'code' : null`, `$problems[] = 'code'` and `['code:'.$detail]`.
            preg_match_all("/\[(?:null|false|\\\$\w+), \[\\\$?\w*\??\s*\(?'([a-z_]+)[':]|\? '([a-z_]+_[a-z_]+)[':]|null : '([a-z_]+)[':]|problems\[\] = '([a-z_]+)[':]|problems = \['([a-z_]+)[':]|\? \['([a-z_]+)[':]/", $source, $found);

            foreach (array_filter(array_merge(...array_slice($found, 1))) as $code) {
                $codes[] = $code;
            }
        }

        // What the board refuses a person who moves their own task, and what a turn can be refused with.
        $codes = [
            ...$codes,
            'already_'.Task::DONE, 'already_'.Task::CANCELLED, 'blocked_states_no_reason', 'title_is_blank', 'it_did_not_finish',
            StandingTasks::NAMES_ANOTHER_COMPANY, StandingTasks::NO_SUCH_COMPANY, StandingTasks::OWNER_MAY_NOT, StandingTasks::ENTITY_IS_GONE,
            ...array_values((new ReflectionClass(LegalSettings::class))->getConstants()),
        ];

        // A state is appended to these two, so each state it could be is asked for by name.
        foreach (LegalObligationEvidence::REVIEW_STATES as $state) {
            $codes[] = 'evidence_is_'.$state;
            $codes[] = 'evidence_is_already_'.$state;
        }

        foreach (array_diff(LegalSourceText::STATES, LegalSourceText::COMPARABLE) as $state) {
            $codes[] = 'the_text_is_'.$state;
        }

        $codes = array_values(array_unique(array_diff($codes, [
            'evidence_is_', 'evidence_is_already_', 'evidence_is_already_awaiting', 'the_text_is_',
            // Answers of the evaluation run itself, which no person is refused with.
            'already_filed', 'left_as_filed', 'no_obligation_answers_to',
            // Columns that are named beside a refusal, and what the trail says of one. Nobody is told them.
            'legal_source_text_id', 'days', 'attempted',
        ])));

        self::assertGreaterThan(50, count($codes));

        foreach (['en', 'ar'] as $locale) {
            $missing = array_values(array_diff($codes, array_keys(self::said($locale)['refusal'])));
            self::assertSame([], $missing, "refused in {$locale} with a code and no sentence");
        }

        self::assertSame(array_keys(self::said('en')['refusal']), array_keys(self::said('ar')['refusal']));
    }

    #[Test]
    public function every_word_about_a_source_and_a_change_is_bilingual(): void
    {
        $unreadable = array_diff(LegalSourceText::STATES, LegalSourceText::COMPARABLE);

        foreach ([
            'source_health' => SourceHealth::ALL,
            'source_health_name' => SourceHealth::ALL,
            'source_kind' => LegalSource::KINDS,
            'source_access' => LegalSource::ACCESS,
            'trust_tier' => LegalSource::TRUST_TIERS,
            'review_state' => LegalSource::REVIEW_STATES,
            'text_from' => [LegalSourceText::FETCHED, LegalSourceText::UPLOADED, LegalSourceText::TYPED],
            'version_kind' => LegalSourceVersion::CHANGE_KINDS,
            'version_state' => LegalSourceVersion::STATUSES,
            'look' => ['same', 'changed', 'not_compared'],
            'verification' => RuleProvenance::STATES,
            'change_kind' => [LegalSourceChange::UNCLASSIFIED, ...LegalSourceChange::KINDS],
            'change_state' => LegalSourceChange::STATES,
            'found_by' => [LegalSourceChange::BY_MONITORING, LegalSourceChange::BY_UPLOAD, LegalSourceChange::BY_TYPING],
            'text_state' => LegalSourceText::STATES,
            'why_asked' => [...FetchOutcome::REASONS, ...$unreadable],
            'impact' => LegalChangeImpact::REASONS,
            'recommendation' => LegalChangeRecommendation::KINDS,
            'recommendation_state' => [LegalChangeRecommendation::PROPOSED, LegalChangeRecommendation::ACCEPTED, LegalChangeRecommendation::REJECTED],
            'recommendation_from' => [LegalChangeRecommendation::DERIVED, LegalChangeRecommendation::PERSON, LegalChangeRecommendation::AI_PROPOSED],
            'conflict' => [RuleConflicts::TWO_VERSIONS, RuleConflicts::TWO_RULES],
            'certification' => SourceCoverage::STATES,
            'certification_name' => SourceCoverage::STATES,
            'restatement' => [LegalRestatement::OPEN, ...LegalRestatement::ANSWERS],
            'settled_how' => [LegalRestatement::OBLIGATION, LegalRestatement::AUDIT_PERIOD],
            'run_state' => LegalMonitoringRun::STATES,
            'run_cause' => LegalMonitoringRun::CAUSES,
            'research' => LegalMonitoringRun::RESEARCH,
            'date_standing' => DateStanding::ALL,
            'working_day' => WorkingDay::ALL,
            'day_off' => DayOff::ALL,
            'calendar_kind' => [...(new LegalCalendar(new LegalEntityContext(new CompanyContext)))->kinds(), TermDates::KIND],
            'registration' => [...LegalEntityRegistration::COMMON_KINDS, 'other'],
            // The day a rule stops is named by the walk that finds it, and every other moment here.
            // What the connectivity center keeps with a date of its own stands in the same calendar, in the same words.
            'calendar_moment' => ['ceases', ...TermDates::MOMENTS, ...self::writtenInTheCalendar(
                "/moment: '([a-z_]+)'|(?:_deadline|_on|_from|_to|_date|clock|test|step)' => '([a-z_]+)'/",
            )],
            'inbox_kind' => Inbox::KINDS,
            'due_state' => Inbox::DUE,
            'work_state' => [...Task::STATES, Inbox::WAITING],
            'task_kind' => Task::KINDS,
            'cadence' => Recurrence::ALL,
            'standing_outcome' => LegalStandingTask::OUTCOMES,
            'date_because' => array_diff([TermDates::BECAUSE, ...self::writtenInTheCalendar(
                "/because: '([a-z_]+)'|(?:CONFIRMED|RECORDED|UNCERTAIN|NOT_WORKED_OUT), '([a-z_]+)'|(?:\?| :) '([a-z]+_[a-z_]+)'/",
            )], array_keys(MissingFacts::NO_DATE)),
        ] as $group => $codes) {
            $en = self::said('en')[$group];
            $ar = self::said('ar')[$group];
            self::assertEqualsCanonicalizing($codes, array_keys($en), $group);
            self::assertSame(array_keys($en), array_keys($ar), $group);

            foreach ($ar as $code => $sentence) {
                self::assertMatchesRegularExpression('/\p{Arabic}/u', $sentence, "{$group}.{$code}");
                self::assertDoesNotMatchRegularExpression('/[٠-٩]/u', $sentence, "{$group}.{$code}");
            }
        }
    }

    /**
     * What a look can find and what can stop it looking, gathered from the watchers themselves: a code
     * with no words would reach a phone as a code.
     */
    #[Test]
    public function everything_a_look_can_say_has_words_in_both_languages(): void
    {
        $written = [];

        foreach (glob(dirname(__DIR__, 2).'/app/Domain/Legal/Monitoring/Watch/*Watcher.php') ?: [] as $file) {
            $class = new ReflectionClass('App\\Domain\\Legal\\Monitoring\\Watch\\'.basename($file, '.php'));

            foreach ($class->getReflectionConstants(ReflectionClassConstant::IS_PUBLIC) as $constant) {
                $written[] = $constant->getValue();
            }
        }

        // Named beside its subject, and never told to anybody.
        $written = array_diff($written, [SettlementWatcher::CHECK]);
        $gaps = [
            ...array_values(array_filter((new ReflectionClass(BooksForMonitoring::class))->getConstants(), is_string(...))),
            'some_ledger_checks_could_not_run',
        ];
        self::assertGreaterThan(35, count($written));

        $en = self::said('en');
        $ar = self::said('ar');
        self::assertEqualsCanonicalizing(
            array_values(array_unique([...$written, ...$gaps])),
            [...array_keys($en['finding']), ...array_keys($en['not_looked'])],
        );
        self::assertEqualsCanonicalizing(WatchedCompanies::REASONS, array_keys($en['left_out']));
        self::assertEqualsCanonicalizing([
            LegalMonitoringRun::RE_EVALUATION, LegalMonitoringRun::LOOK_BACK, LegalMonitoringRun::STANDING_TASK, ...MonitoringSubjects::all(),
        ], array_keys($en['subject']));

        foreach (['finding', 'not_looked', 'left_out', 'subject'] as $group) {
            self::assertSame(array_keys($en[$group]), array_keys($ar[$group]), $group);

            foreach ($ar[$group] as $code => $words) {
                self::assertMatchesRegularExpression('/\p{Arabic}/u', $words, "{$group}.{$code}");
                self::assertDoesNotMatchRegularExpression('/[٠-٩]/u', $words, "{$group}.{$code}");
            }
        }
    }

    /** Both files say the same things, about the same names, and neither says one of them in the other's words. */
    #[Test]
    public function every_sentence_is_written_once_in_each_language(): void
    {
        $en = Arr::dot(self::said('en'));
        $ar = Arr::dot(self::said('ar'));
        self::assertGreaterThan(300, count($en));
        self::assertSame([], array_values(array_diff(array_keys($en), array_keys($ar))), 'said in English only');
        self::assertSame([], array_values(array_diff(array_keys($ar), array_keys($en))), 'said in Arabic only');

        $names = static function (string $sentence): array {
            preg_match_all('/:([a-z_]+)/', $sentence, $found);
            sort($found[1]);

            return array_values(array_unique($found[1]));
        };

        foreach ($en as $key => $sentence) {
            self::assertSame($names($sentence), $names($ar[$key]), $key);
            self::assertDoesNotMatchRegularExpression('/\p{Arabic}/u', $sentence, $key);
            // A sentence made of nothing but names has no words of its own to be in either language.
            if (preg_match('/[A-Za-z]/', (string) preg_replace('/:[a-z_]+/', '', $sentence)) === 1) {
                self::assertMatchesRegularExpression('/\p{Arabic}/u', $ar[$key], $key);
            }
            self::assertDoesNotMatchRegularExpression('/[٠-٩]/u', $ar[$key], $key);
        }
    }

    /** @return list<string> the codes the calendar's own files write */
    private static function writtenInTheCalendar(string $pattern): array
    {
        $found = [];

        foreach ([...glob(dirname(__DIR__, 2).'/app/Domain/Legal/Calendar/Dates/*.php') ?: [], dirname(__DIR__, 2).'/app/Domain/Legal/Calendar/DateStanding.php'] as $file) {
            preg_match_all($pattern, (string) file_get_contents($file), $codes);
            $found = [...$found, ...array_filter(array_merge(...array_slice($codes, 1)))];
        }

        return array_values(array_unique($found));
    }

    /** A company is called "… W.L.L." often enough that a full stop straight after its name makes two. */
    #[Test]
    public function no_sentence_ends_straight_after_a_name(): void
    {
        foreach (['en', 'ar'] as $locale) {
            self::assertSame([], preg_grep('/:(entity|whose|source|company|name)\./', Arr::dot(self::said($locale))), $locale);
        }
    }

    #[Test]
    public function the_legal_module_keeps_no_audit_trail_of_its_own(): void
    {
        foreach (glob(dirname(__DIR__, 2).'/database/migrations/*.php') ?: [] as $file) {
            preg_match_all("/Schema::create\('(legal_[a-z_]*|obligation_[a-z_]*)'/", (string) file_get_contents($file), $made);

            foreach ($made[1] as $table) {
                self::assertDoesNotMatchRegularExpression('/audit_logs?$|_trail$|_activity_log$/', $table, basename($file));
            }
        }
    }
}
