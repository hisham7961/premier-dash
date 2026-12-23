<?php

declare(strict_types=1);

namespace Tests\Unit\Legal;

use App\Domain\Analytics\Support\ProvenanceLine;
use App\Domain\Approvals\ApprovalWords;
use App\Domain\Legal\Guardrails\FindingKind;
use App\Domain\Legal\Guardrails\GuardedOperation;
use App\Domain\Legal\Guardrails\GuardrailMode;
use App\Domain\Legal\Guardrails\GuardrailVocabulary;
use App\Domain\Legal\Guardrails\IntegrationSignal;
use App\Models\LegalGuardrailRelease;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Every value a guardrail can answer with has words, in both languages.
 *
 * The lists are the engine's own constants, so a value added there fails here until somebody has
 * said what a person should read.
 */
final class GuardrailVocabularyTest extends TestCase
{
    #[Test]
    public function every_code_has_a_word_in_both_languages_and_every_word_has_a_code(): void
    {
        $words = GuardrailVocabulary::words();
        $written = trans('guardrails.word', [], 'en');
        self::assertIsArray($written);

        foreach (GuardrailVocabulary::codes() as $kind => $codes) {
            self::assertNotSame([], $codes, $kind);
            self::assertEqualsCanonicalizing(array_values(array_unique($codes)), array_keys($written[$kind] ?? []), 'the English words for '.$kind);
            self::assertEqualsCanonicalizing(array_keys($written[$kind]), array_keys((array) trans('guardrails.word.'.$kind, [], 'ar')), 'the Arabic words for '.$kind);

            foreach ($codes as $code) {
                $this->isSaid($words[$kind][$code], $kind.'.'.$code);
            }
        }

        self::assertEqualsCanonicalizing(array_keys(GuardrailVocabulary::codes()), array_keys($written), 'no list of words is left without a list of codes');
    }

    #[Test]
    public function every_operation_and_every_standing_sentence_is_said_in_both_languages(): void
    {
        foreach (GuardrailVocabulary::operations() as $operation) {
            $this->isSaid($operation, $operation['key']);
        }

        self::assertSame(GuardedOperation::keys(), array_column(GuardrailVocabulary::operations(), 'key'));

        foreach (GuardrailVocabulary::sentences() as $key => $sentence) {
            $this->isSaid($sentence, $key);
        }
    }

    #[Test]
    public function every_reason_something_is_turned_away_is_a_sentence_and_not_a_key(): void
    {
        $found = [];

        foreach ([
            'app/Domain/Legal/Guardrails/PolicyRegistry.php',
            'app/Domain/Legal/Guardrails/PolicyDefinition.php',
            'app/Domain/Legal/Guardrails/RuleStanding.php',
            'app/Domain/Legal/Guardrails/DecisionDesk.php',
            'app/Domain/Legal/Guardrails/GuardedOperation.php',
            'app/Domain/Legal/Guardrails/LivePolicy.php',
            'app/Domain/Approvals/ApprovalGate.php',
            'app/Http/Controllers/Api/V1/Legal/GuardrailPolicyController.php',
        ] as $path) {
            $keys = self::problemKeysIn((string) file_get_contents(base_path($path)));
            $found = [...$found, ...$keys];
        }

        $found = array_values(array_unique($found));
        self::assertGreaterThan(45, count($found), 'the reader of the sources still finds the keys');

        $sentences = (array) trans('guardrails.problem', [], 'en');
        $fields = (array) trans('guardrails.field', [], 'en');

        foreach ($found as $problem) {
            [$key, $field] = array_pad(explode(':', $problem, 2), 2, null);
            $said = GuardrailVocabulary::problem($problem);

            // In this page's words or in the gate's, never in the sentence that fits anything.
            self::assertTrue(isset($sentences[$key]) || isset(ApprovalWords::SENTENCES[$problem]), $problem.' has no sentence');
            self::assertNotSame($sentences['other'], $said['en'], $problem.' has no sentence');
            $this->isSaid($said, $problem);

            $namesAField = str_contains((string) ($sentences[$key] ?? ''), ':field');

            if ($field !== null && $namesAField && ! isset(ApprovalWords::SENTENCES[$problem])) {
                self::assertArrayHasKey($field, $fields, $problem.' names a field nobody has put into words');
            }

            // A key that is given its field only when it is answered is looked at below, by those fields.
            if ($field !== null || ! $namesAField || isset(ApprovalWords::SENTENCES[$problem])) {
                foreach ($said as $locale => $text) {
                    self::assertDoesNotMatchRegularExpression('/ {2}| [.,،]/u', $text, $problem.' leaves a gap where the field belongs, in '.$locale);
                }
            }
        }

        self::assertSame(ApprovalWords::SENTENCES['taken_back'], array_values(GuardrailVocabulary::problem('taken_back')));
        self::assertSame(ApprovalWords::SENTENCES['scope_mismatch'], array_values(GuardrailVocabulary::problem('scope_mismatch')));

        // The fields a key is completed with at run time.
        foreach ([
            'title', 'title_ar', 'rationale', 'on_outage', 'on_stale_rule', 'on_integration_unavailable', 'on_missing_evidence',
            'violation_type', 'severity', 'legal_rule_version_id',
        ] as $field) {
            self::assertArrayHasKey($field, $fields);
        }

        self::assertEqualsCanonicalizing(array_keys($sentences), array_keys((array) trans('guardrails.problem', [], 'ar')));
        self::assertEqualsCanonicalizing(array_keys($fields), array_keys((array) trans('guardrails.field', [], 'ar')));
    }

    #[Test]
    public function a_key_nobody_has_put_into_words_is_answered_plainly_and_never_shown(): void
    {
        foreach (GuardrailVocabulary::problem('something_invented_tomorrow:field') as $sentence) {
            self::assertStringNotContainsString('something_invented_tomorrow', $sentence);
            self::assertStringNotContainsString(':field', $sentence);
        }

        self::assertSame(
            GuardrailVocabulary::problem('needs_the_owner')['en'],
            GuardrailVocabulary::problemsInWords(['needs_the_owner', 'needs_the_owner'], 'en'),
            'the same reason is said once',
        );
    }

    /**
     * What each finding can end as, by the mode ladder. A pair the evaluator can reach with no
     * sentence would show a person the name of a translation key.
     */
    #[Test]
    public function every_ending_a_decision_can_have_is_explained(): void
    {
        $findings = [...array_diff(FindingKind::DECIDED, [FindingKind::NONE]), 'every_time', FindingKind::NONE];

        foreach (['proceeded', 'warned', 'held', 'blocked'] as $effect) {
            foreach ($findings as $finding) {
                if (self::cannotHappen($effect, $finding)) {
                    self::assertArrayNotHasKey($finding, (array) trans('guardrails.reason.'.$effect, [], 'en'), 'a sentence for something that cannot happen: '.$effect.' over '.$finding);

                    continue;
                }

                $key = 'guardrails.reason.'.$effect.'.'.$finding;
                $this->isSaid(['en' => (string) __($key, [], 'en'), 'ar' => (string) __($key, [], 'ar')], $key);
            }
        }

        foreach ([
            'guardrails.reason.held.violation_of_no_named_rule',
            'guardrails.reason.warned.violation_with_no_policy',
            'guardrails.who_can_say_more',
        ] as $key) {
            $this->isSaid(['en' => (string) __($key, [], 'en'), 'ar' => (string) __($key, [], 'ar')], $key);
        }

        foreach (['approval', ...LegalGuardrailRelease::KINDS] as $how) {
            $key = 'guardrails.reason.released.'.$how;
            $this->isSaid(['en' => (string) __($key, [], 'en'), 'ar' => (string) __($key, [], 'ar')], $key);
        }
    }

    /** The figures module says what is wrong with the accounts, and this module puts it into words. */
    #[Test]
    public function every_trouble_with_the_accounts_the_figures_can_name_has_words_here(): void
    {
        $method = new ReflectionMethod(ProvenanceLine::class, 'troubleWith');
        $source = implode('', array_slice(
            (array) file((string) $method->getFileName()),
            $method->getStartLine() - 1,
            $method->getEndLine() - $method->getStartLine() + 1,
        ));

        preg_match_all("/=> '([a-z_]+)'/", $source, $matches);

        self::assertEqualsCanonicalizing(IntegrationSignal::TROUBLES, $matches[1]);
    }

    #[Test]
    public function what_a_mode_allows_is_published_for_every_situation(): void
    {
        foreach (GuardrailVocabulary::allowedBehaviours() as $mode => $situations) {
            self::assertContains($mode, GuardrailMode::ALL);

            foreach ($situations as $situation => $allowed) {
                self::assertNotSame([], $allowed, $mode.' in '.$situation);
                self::assertContains('proceed', $allowed, 'letting it go ahead is always open: '.$mode.' in '.$situation);
            }

            self::assertNotContains('block', $situations['missing_evidence'], 'an absence never refuses');
        }

        self::assertSame(['proceed'], GuardrailVocabulary::allowedBehaviours()[GuardrailMode::ADVISORY]['outage'], 'advice stops nothing, in an outage least of all');
    }

    /**
     * A person reads these. Not the name of a constant, not an eastern digit where every other
     * screen has a western one, and not one of the arrows and dots that stand in for a word.
     *
     * @param  array{en: string, ar: string}  $said
     */
    private function isSaid(array $said, string $what): void
    {
        foreach (['en', 'ar'] as $locale) {
            $text = $said[$locale];

            self::assertNotSame('', trim($text), $what.' in '.$locale);
            self::assertStringNotContainsString('guardrails.', $text, $what.' in '.$locale.' is a key');
            self::assertDoesNotMatchRegularExpression('/[a-z]+_[a-z]+/', $text, $what.' in '.$locale.' shows a code');
            self::assertDoesNotMatchRegularExpression('/[\x{0660}-\x{0669}\x{06F0}-\x{06F9}\x{2190}-\x{21FF}\x{00B7}\x{2022}§]/u', $text, $what.' in '.$locale);
        }

        self::assertMatchesRegularExpression('/\p{Arabic}/u', $said['ar'], $what.' is not written in Arabic');
        self::assertDoesNotMatchRegularExpression('/\p{Arabic}/u', $said['en'], $what);
    }

    /** Nothing found stops nothing, not knowing stops nothing, and an absence or a suspicion refuses nothing. */
    private static function cannotHappen(string $effect, string $finding): bool
    {
        return match ($effect) {
            'held' => in_array($finding, [FindingKind::NONE, FindingKind::UNKNOWN], true),
            'blocked' => ! in_array($finding, [
                FindingKind::VIOLATION, FindingKind::RULE_STALE, FindingKind::ENGINE_UNAVAILABLE, FindingKind::INTEGRATION_UNAVAILABLE,
            ], true),
            default => false,
        };
    }

    /**
     * The literals a file answers with where it says why something was turned away.
     *
     * @return list<string>
     */
    private static function problemKeysIn(string $source): array
    {
        $keys = [];

        foreach ([
            '/\$problems\[\] = (.+?);/s',
            '/\[null, \[(.+?)\]/s',
            '/(?:return|\?|:) \[(\'[a-z_:]+\')\]/',
            '/public const (?:OLDER|UNKNOWN|NOT|SOURCE)_[A-Z_]+ = (\'[a-z_]+\');/',
            '/\? (\'[a-z_]+\')\s+: \'[a-z_]+\';/',
            '/\? \'[a-z_]+\'\s+: (\'[a-z_]+\');/',
        ] as $context) {
            preg_match_all($context, $source, $matches);

            foreach ($matches[1] as $expression) {
                preg_match_all("/'([a-z]+(?:[_:][a-z_]*)+|expired)'/", $expression, $found);
                $keys = [...$keys, ...array_map(static fn (string $key): string => rtrim($key, ':'), $found[1])];
            }
        }

        return array_values(array_unique($keys));
    }
}
