<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Legal\Cases\CaseFile;
use App\Domain\Legal\Cases\CaseVocabulary;
use App\Domain\Legal\Risk\RiskRegister;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Models\LegalRiskEvidence;
use App\Models\Task;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Every value §21's register can send has a sentence in both languages, on both clients.
 *
 * `i18n.test.mjs` reads the literal keys a template asks for, so it catches `t('risk.title')` with
 * no such key. It cannot catch `` t(`legal.risk.severity.${risk.severity}`) ``, because the key does
 * not exist until a row does — and every vocabulary on this screen uses that form. The governance
 * register shipped its first render printing `share_transfer` and `delegation_of_authority` on
 * screen in Arabic for exactly this reason, which is what {@see GovernanceVocabularyCoverageTest}
 * was written to stop happening twice.
 *
 * So this walks the other way: from the server's own vocabularies to the dictionaries, asserting a
 * string for every value either of them can produce. A severity added to `RiskVocabulary` and not
 * to the four dictionaries fails here rather than appearing as a machine key on an owner's screen.
 *
 * Read as text rather than evaluated, so it needs neither Node nor the Dart SDK — the shape
 * {@see MetricVocabularyCoverageTest} settled on. It checks that a word exists, not that it is the
 * right word: that is a reader's judgement and no test holds it.
 *
 * ## The two entries checked for what they say
 *
 * `penaltyBasis.actual` must say *imposed* and `penaltyBasis.expected` must not. §35's whole
 * distinction is between a penalty an authority imposed and one a rule estimates, and a dictionary
 * that blurred those two words would collapse the distinction in the one place an owner reads it
 * while every other test stayed green.
 */
final class RiskVocabularyCoverageTest extends TestCase
{
    /** The web dictionaries, where an entry is indented inside its own section. */
    private const WEB = ['resources/js/i18n/en.js', 'resources/js/i18n/ar.js'];

    /** The handset's file, which holds both languages, so every key must appear twice. */
    private const HANDSET = '../mobile/lib/l10n/strings.dart';

    /**
     * The vocabularies the register renders through a dynamic key, and the group each lives in.
     *
     * @return iterable<string, array{string, list<string>}>
     */
    public static function vocabularies(): iterable
    {
        yield 'severities' => ['severity', RiskVocabulary::SEVERITIES];
        yield 'likelihoods' => ['likelihood', RiskVocabulary::LIKELIHOODS];
        yield 'determinations' => ['determination', RiskVocabulary::DETERMINATIONS];
        yield 'penalty bases' => ['penaltyBasis', RiskVocabulary::PENALTY_BASES];
        yield 'remediation states' => ['remediation', RiskVocabulary::REMEDIATION_STATES];
        yield 'evidence kinds' => ['evidenceKind', LegalRiskEvidence::KINDS];
        yield 'corrective action states' => ['actionState', Task::STATES];

        // §21's case file, R21.18. Same dictionary block, because a case and a risk are read on one
        // screen and two dictionaries for one screen is how half of it ends up untranslated.
        yield 'case types' => ['caseType', CaseVocabulary::TYPES];
        yield 'case forums' => ['caseForumKind', CaseVocabulary::FORUMS];
        yield 'case postures' => ['casePosture', CaseVocabulary::POSTURES];
        yield 'case stages' => ['caseStage', CaseVocabulary::STAGES];
        yield 'case risk links' => ['caseRiskLink', CaseVocabulary::RISK_LINKS];
    }

    /**
     * @param  list<string>  $values
     */
    #[Test]
    #[DataProvider('vocabularies')]
    public function every_value_the_register_can_send_is_named_in_both_web_languages(
        string $group,
        array $values,
    ): void {
        self::assertNotSame([], $values, $group.' is empty, so this check passed over nothing');

        foreach (self::WEB as $relative) {
            $section = $this->section($relative, $group);

            foreach ($values as $value) {
                self::assertStringContainsString(
                    sprintf('                %s: ', $value),
                    $section,
                    $relative.' has no name for '.$group.'.'.$value.', so the register prints the '
                        .'machine key where a word belongs.',
                );
            }
        }
    }

    /**
     * @param  list<string>  $values
     */
    #[Test]
    #[DataProvider('vocabularies')]
    public function every_value_the_register_can_send_is_named_in_both_handset_languages(
        string $group,
        array $values,
    ): void {
        $contents = $this->read(self::HANDSET);

        foreach ($values as $value) {
            self::assertSame(
                2,
                substr_count($contents, sprintf("'legal.risk.%s.%s':", $group, $value)),
                'strings.dart does not name legal.risk.'.$group.'.'.$value.' in both of its tables.',
            );
        }
    }

    /**
     * The two words §35 turns on.
     *
     * An imposed penalty and an estimated one are the distinction this whole module is built to
     * keep, and the dictionary is the last place it can be lost. If `actual` and `expected` read
     * alike to an owner, the separation holds everywhere in the code and nowhere on the screen.
     */
    #[Test]
    public function an_imposed_penalty_and_an_estimated_one_do_not_read_alike(): void
    {
        foreach ([
            'resources/js/i18n/en.js' => ['imposed', 'Estimated'],
            'resources/js/i18n/ar.js' => ['مفروضة', 'مُقدَّرة'],
        ] as $relative => [$imposedWord, $estimatedWord]) {
            $section = $this->section($relative, 'penaltyBasis');

            $imposed = $this->entry($section, RiskVocabulary::IMPOSED);
            $estimated = $this->entry($section, RiskVocabulary::ESTIMATED_FROM_A_RULE);

            self::assertStringContainsStringIgnoringCase(
                $imposedWord,
                $imposed,
                $relative.' does not say an imposed penalty was imposed.',
            );

            self::assertStringContainsStringIgnoringCase(
                $estimatedWord,
                $estimated,
                $relative.' does not say an estimated penalty is an estimate.',
            );

            self::assertNotSame(trim($imposed), trim($estimated));
        }
    }

    /** Every problem key the register's writes can refuse with has a sentence a reader can act on. */
    #[Test]
    public function every_refusal_the_register_can_answer_with_is_written_out(): void
    {
        $keys = [
            'a_penalty_says_what_it_rests_on',
            'a_penalty_basis_has_an_amount',
            'a_reason_replaces_a_figure',
            'a_band_has_two_ends',
            'a_band_runs_low_to_high',
            'a_penalty_is_a_point_or_a_band',
            'an_imposed_penalty_is_never_a_band',
            'nothing_evidences_this_risk',
            'a_proposal_is_never_promoted',
            'a_proposal_is_never_an_imposed_penalty',
            'a_proposal_cites_no_determining_document',
            'a_proposal_says_what_it_read',
            'missing_determining_document',
        ];

        foreach (self::WEB as $relative) {
            $section = $this->section($relative, 'problem');

            foreach ($keys as $key) {
                self::assertStringContainsString(
                    sprintf('                %s: ', $key),
                    $section,
                    $relative.' has no sentence for the refusal "'.$key.'", so a writer is shown a '
                        .'machine key and cannot tell what to change.',
                );
            }
        }
    }

    /**
     * Every act the register writes to the trail has a name a reader of the history sees.
     *
     * The history renders each entry through `` t(`admin.audit.actions.${family}.${rest}`) ``, built
     * from the action the server sent, so an act added to {@see RiskRegister::ACTIONS} and not to
     * the dictionaries prints `legal.risk_promoted` on screen in both languages — which is how the
     * governance register shipped its first render.
     */
    #[Test]
    public function every_act_the_register_records_is_named_in_both_languages(): void
    {
        foreach (self::WEB as $relative) {
            $contents = $this->read($relative);

            foreach ([...RiskRegister::ACTIONS, ...CaseFile::ACTIONS] as $action) {
                [$family, $rest] = explode('.', $action, 2);

                self::assertSame(
                    'legal',
                    $family,
                    'the dictionaries file these under a `legal` family; "'.$action.'" would land elsewhere',
                );

                self::assertStringContainsString(
                    sprintf('                    %s: ', $rest),
                    $contents,
                    $relative.' has no name for the audit action "'.$action.'", so the history '
                        .'prints the machine key.',
                );
            }
        }
    }

    /**
     * The `legal.risk.<group>` block of one dictionary, as text.
     *
     * Bounded at the next key at the same indentation, so a group's entries are not confused with
     * the identically-named group of another section — `severity` also exists under the Data
     * Quality Center's findings.
     */
    private function section(string $relative, string $group): string
    {
        $contents = $this->read($relative);

        $risk = strpos($contents, "\n        risk: {\n");

        self::assertNotFalse($risk, $relative.' has no legal.risk dictionary at all');

        $start = strpos($contents, "\n            ".$group.": {\n", $risk);

        self::assertNotFalse($start, $relative.' has no legal.risk.'.$group.' dictionary');

        $end = strpos($contents, "\n            },", $start);

        self::assertNotFalse($end);

        return substr($contents, $start, $end - $start);
    }

    /** One entry's text out of a section. */
    private function entry(string $section, string $key): string
    {
        $needle = "\n                ".$key.': ';
        $at = strpos($section, $needle);

        self::assertNotFalse($at, 'no entry for '.$key);

        $from = $at + strlen($needle);
        $to = strpos($section, "\n", $from);

        return substr($section, $from, ($to === false ? strlen($section) : $to) - $from);
    }

    private function read(string $relative): string
    {
        $path = base_path($relative);

        self::assertFileExists($path);

        return (string) file_get_contents($path);
    }
}
