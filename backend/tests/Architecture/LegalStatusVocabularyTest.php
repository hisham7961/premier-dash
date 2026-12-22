<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\Derived\DerivedFigures;
use App\Domain\Legal\Obligations\DeadlineResolver;
use App\Domain\Legal\Obligations\FactEvidence;
use App\Domain\Legal\Obligations\ObligationDesk;
use App\Domain\Legal\Obligations\ObligationRegistry;
use App\Domain\Legal\Status\EvidenceRegister;
use App\Domain\Legal\Status\EvidenceStanding;
use App\Domain\Legal\Status\MissingFacts;
use App\Domain\Legal\Status\RuleStanding;
use App\Domain\Legal\Status\StatusJudgement;
use App\Domain\Legal\Status\StatusOverrides;
use App\Domain\Legal\Work\WorkHolder;
use App\Domain\Reporting\Definition\StatusLabels;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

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

            self::assertEqualsCanonicalizing([...StatusJudgement::REASONS, 'an_approved_override'], array_keys($said['because']), $locale);
            self::assertEqualsCanonicalizing(RuleStanding::ALL, array_keys($said['rule_standing']), $locale);
            self::assertEqualsCanonicalizing(EvidenceStanding::ALL, array_keys($said['evidence_standing']), $locale);
            self::assertEqualsCanonicalizing(array_keys(MissingFacts::GAPS), array_keys($said['gap']), $locale);
            self::assertEqualsCanonicalizing(array_keys(MissingFacts::NO_DATE), array_keys($said['no_date']), $locale);
            self::assertEqualsCanonicalizing(MissingFacts::REMEDIES, array_keys($said['remedy']), $locale);
        }
    }

    #[Test]
    public function every_gap_a_rule_can_meet_says_whose_move_it_is(): void
    {
        preg_match_all("/\[null, '([a-z_]+)'\]|= '([a-z_]+_[a-z_]+)';/", self::source(FactEvidence::class), $facts);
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

        foreach ([EvidenceRegister::class, StatusOverrides::class, ObligationDesk::class, ObligationRegistry::class, ApprovalGate::class] as $class) {
            $source = self::source($class);

            // `[null, ['code']]`, `? 'code' : null`, `$problems[] = 'code'` and `['code:'.$detail]`.
            preg_match_all("/\[(?:null|false|\\\$\w+), \[\\\$?\w*\??\s*\(?'([a-z_]+)[':]|\? '([a-z_]+_[a-z_]+)[':]|null : '([a-z_]+)[':]|problems\[\] = '([a-z_]+)[':]|problems = \['([a-z_]+)[':]|\? \['([a-z_]+)[':]/", $source, $found);

            foreach (array_filter(array_merge(...array_slice($found, 1))) as $code) {
                $codes[] = $code;
            }
        }

        // A state is appended to these two, so each state it could be is asked for by name.
        foreach (LegalObligationEvidence::REVIEW_STATES as $state) {
            $codes[] = 'evidence_is_'.$state;
            $codes[] = 'evidence_is_already_'.$state;
        }

        $codes = array_values(array_unique(array_diff($codes, [
            'evidence_is_', 'evidence_is_already_', 'evidence_is_already_awaiting',
            // Answers of the evaluation run itself, which no person is refused with.
            'already_filed', 'left_as_filed', 'no_obligation_answers_to',
        ])));

        self::assertGreaterThan(50, count($codes));

        foreach (['en', 'ar'] as $locale) {
            $missing = array_values(array_diff($codes, array_keys(self::said($locale)['refusal'])));
            self::assertSame([], $missing, "refused in {$locale} with a code and no sentence");
        }

        self::assertSame(array_keys(self::said('en')['refusal']), array_keys(self::said('ar')['refusal']));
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
