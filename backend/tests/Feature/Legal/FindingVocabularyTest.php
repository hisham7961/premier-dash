<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Legal\Audit\FindingConfidence;
use App\Domain\Legal\Audit\FindingType;
use App\Domain\Quality\Finding;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What the audit may say about somebody's books.
 *
 * A check compares recorded figures. It does not know why two of them differ, so no sentence it can
 * produce may read as an accusation, and none may read as an auditor's opinion that the books are
 * right. Both are held over every sentence in the two engines, not over a sample of what one run
 * happened to say.
 */
final class FindingVocabularyTest extends TestCase
{
    /** Words that accuse somebody. */
    private const ACCUSATIONS = [
        'fraud', 'embezzl', 'misconduct', 'evasion', 'evaded', 'theft', 'stolen', 'criminal', 'guilty',
        'illegal', 'suspicious', 'launder', 'forged', 'forgery', 'fictitious',
        'تزوير', 'احتيال', 'اختلاس', 'تهرّب', 'تهرب', 'سرقة', 'جريمة', 'جنائي', 'مشبوه', 'غسل الأموال', 'مخالفة قانونية',
    ];

    /** Words that promise the books are right. */
    private const ASSURANCES = [
        'audit opinion', 'certified', 'certify', 'certification', 'assurance', 'assured', 'signed off', 'sign-off', 'true and fair',
        'compliant', 'in compliance', 'has been audited', 'is audited', 'were audited',
        'رأي تدقيق', 'شهادة تدقيق', 'مصادقة', 'تأكيد معقول', 'ممتثل', 'مطابق للقانون', 'متوافق مع القانون', 'سليم قانونياً',
    ];

    /** The one line that uses those words, because it is the line that denies them. */
    private const DISCLAIMER = 'audit_is_not_an_audit_opinion';

    /** @return iterable<string, array{0: string}> */
    public static function forbidden(): iterable
    {
        foreach ([...self::ACCUSATIONS, ...self::ASSURANCES] as $word) {
            yield $word => [$word];
        }
    }

    #[Test]
    public function every_finding_type_and_every_confidence_is_described_in_both_languages(): void
    {
        self::assertFalse(FindingType::isKnown('possible_fraud'));
        self::assertFalse(FindingConfidence::isKnown('87%'));

        foreach (FindingType::ALL as $type) {
            self::assertTrue(FindingType::isKnown($type));
            self::assertBilingual(FindingType::describe($type), $type);
            self::assertNotSame(FindingType::describe('no_such_type'), FindingType::describe($type), "{$type} has no description.");
        }

        foreach (FindingConfidence::ALL as $confidence) {
            self::assertBilingual(FindingConfidence::describe($confidence), $confidence);
            self::assertNotSame(FindingConfidence::describe('no_such'), FindingConfidence::describe($confidence));
        }
    }

    #[Test]
    public function every_ledger_check_states_its_rule_and_its_remedy_in_both_languages(): void
    {
        foreach (app(BooksAudit::class)->checks() as $check) {
            foreach (['title', 'method', 'remediation'] as $part) {
                self::assertBilingual($check->{$part}(), $check->key().' '.$part);
            }

            // What a finding rests on is one of two words, and never a number.
            self::assertContains($check->confidence(), [Finding::CONFIRMED, Finding::WARNING], $check->key());
        }
    }

    #[Test]
    #[DataProvider('forbidden')]
    public function no_sentence_of_either_engine_says_it(string $word): void
    {
        foreach (self::sentences() as $where => $sentences) {
            foreach ($sentences as $sentence) {
                self::assertStringNotContainsString($word, mb_strtolower($sentence), "{$where} says “{$word}”: {$sentence}");
            }
        }
    }

    #[Test]
    public function the_one_line_that_names_an_opinion_denies_it_in_both_languages(): void
    {
        self::assertMatchesRegularExpression('/\bnot an audit opinion\b/i', (string) __('legal.'.self::DISCLAIMER, [], 'en'));
        self::assertMatchesRegularExpression('/(ليست|وليست|ليس|وليس)\s+رأي/u', (string) __('legal.'.self::DISCLAIMER, [], 'ar'));
    }

    /**
     * Every string literal the two engines contain, and every line the audit's controllers answer with.
     *
     * Read from the source rather than from a run: a sentence written for a condition no fixture
     * reaches is exactly the one nobody has read.
     *
     * @return array<string, list<string>>
     */
    private static function sentences(): array
    {
        static $found = null;

        if (is_array($found)) {
            return $found;
        }

        $found = [];

        foreach (['Domain/Legal/Audit', 'Domain/Intelligence/Audit'] as $directory) {
            foreach (File::allFiles(app_path($directory)) as $file) {
                foreach (token_get_all($file->getContents()) as $token) {
                    if (is_array($token) && in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
                        $found[$file->getRelativePathname()][] = $token[1];
                    }
                }
            }
        }

        foreach (['en', 'ar'] as $locale) {
            foreach ((array) trans('legal', [], $locale) as $key => $line) {
                if (is_string($line) && str_starts_with((string) $key, 'audit_') && $key !== self::DISCLAIMER) {
                    $found["{$locale} {$key}"][] = $line;
                }
            }

            // What the audit of the past says of the duties of a year.
            foreach (Arr::dot((array) trans('legal_audit', [], $locale)) as $key => $line) {
                $found["{$locale} legal_audit.{$key}"][] = (string) $line;
            }
        }

        return $found;
    }

    /** @param  array{en: string, ar: string}  $text */
    private static function assertBilingual(array $text, string $what): void
    {
        self::assertNotSame('', trim($text['en']), "{$what} has no English.");
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $text['ar'], "{$what} has no Arabic.");
        self::assertDoesNotMatchRegularExpression('/[٠-٩۰-۹]/u', $text['ar'], "{$what} mixes two sets of digits.");
        self::assertDoesNotMatchRegularExpression('/[→←·•]/u', $text['en'].$text['ar'], "{$what} uses a typographic separator.");
    }
}
