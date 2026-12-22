<?php

declare(strict_types=1);

namespace Tests\Unit\Legal;

use App\Domain\Approvals\ApprovalWords;
use App\Domain\Legal\Closing\ClosingProblems;
use App\Domain\Legal\Filings\FilingWords;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Every refusal a close or a filing can answer with has a sentence, in both languages.
 *
 * A code nobody wrote a sentence for reaches a reader as "this could not be done", which is true and
 * no use to them. So the codes are read out of the source, not listed here a second time.
 */
final class RefusalWordsTest extends TestCase
{
    private const APP = __DIR__.'/../../../app/Domain/';

    /** A list of refusals is written in one of these ways. */
    private const STATEMENT = '/problems|objections|\[null, \[|return \[\'|unmet|return \$[a-z]+ === |\? null : /';

    private const CODE = <<<'RE'
        /(?:\?|:|=>|return|,|\[|=)\s*\[?(?:null,\s*\[)?'((?:unknown|missing|invalid|unresolvable):[a-z_]+|[a-z]+(?:_[a-z]+)+):?'(?=\s*(?:\.\s*\$|:\s*null|\]|,|;|\s*:))/
        RE;

    /** Names of columns and keys that stand in the same statements. */
    private const NOT_REFUSALS = [
        'document_id', 'authority_id', 'company_id', 'submission_reference', 'effective_to', 'effective_from',
        'concept_name', 'entity_identifier', 'entity_scheme', 'source_fingerprint', 'holding_the_close',
        'finding_digest', 'country_code', 'companies_counted', 'companies_excluded_unverified',
    ];

    /** @return iterable<string, array{0: list<string>, 1: class-string<FilingWords|ClosingProblems>, 2: int}> */
    public static function sources(): iterable
    {
        yield 'filings' => [glob(self::APP.'Legal/Filings/*.php') ?: [], FilingWords::class, 60];
        yield 'closing' => [glob(self::APP.'Legal/Closing/*.php') ?: [], ClosingProblems::class, 20];
        // Both are decided at the one gate, and it has refusals of its own.
        yield 'the gate, about a filing' => [[self::APP.'Approvals/ApprovalGate.php'], FilingWords::class, 4];
        yield 'the gate, about a close' => [[self::APP.'Approvals/ApprovalGate.php'], ClosingProblems::class, 4];
    }

    /**
     * @param  list<string>  $files
     * @param  class-string<FilingWords|ClosingProblems>  $words
     */
    #[Test]
    #[DataProvider('sources')]
    public function every_refusal_has_its_sentence(array $files, string $words, int $atLeast): void
    {
        $codes = array_values(array_diff(self::codesIn($files), self::NOT_REFUSALS));

        self::assertGreaterThanOrEqual($atLeast, count($codes), 'The refusals are written another way now, and this reads none of them.');
        self::assertSame([], array_values(array_filter($codes, static fn (string $code): bool => ! $words::has($code))));
    }

    #[Test]
    public function each_sentence_is_written_in_both_languages_and_names_no_code(): void
    {
        foreach ([ApprovalWords::class, FilingWords::class, ClosingProblems::class] as $words) {
            foreach ((new \ReflectionClassConstant($words, 'SENTENCES'))->getValue() as $code => [$english, $arabic]) {
                self::assertMatchesRegularExpression('/^[A-Z{"].*[.!]$/s', $english, $code);
                self::assertMatchesRegularExpression('/\p{Arabic}/u', $arabic, $code);
                // Western digits in both, and nothing of the program in either.
                self::assertDoesNotMatchRegularExpression('/[٠-٩]|_|§/u', $english.$arabic, $code);
            }
        }
    }

    /**
     * @param  list<string>  $files
     * @return list<string>
     */
    private static function codesIn(array $files): array
    {
        $codes = [];

        foreach ($files as $file) {
            if (in_array(basename($file), ['FilingWords.php', 'ClosingProblems.php'], true)) {
                continue;
            }

            foreach (preg_split('/(?<=;)\s*\n/', (string) file_get_contents($file)) ?: [] as $statement) {
                if (preg_match(self::STATEMENT, $statement) === 1) {
                    preg_match_all(trim(self::CODE), $statement, $found);
                    $codes = [...$codes, ...$found[1]];
                }
            }
        }

        return array_values(array_unique($codes));
    }
}
