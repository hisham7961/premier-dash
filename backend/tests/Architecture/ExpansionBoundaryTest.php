<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Legal\Expansion\ComparisonMatrix;
use App\Domain\Legal\Expansion\ExpansionDimension;
use App\Domain\Legal\Expansion\PlaceTaxRules;
use App\Domain\Legal\Expansion\StudyProblems;
use App\Domain\Legal\Tax\TaxType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\TestCase;

/**
 * The expansion advisor may quote a tax rate and may never have one of its own.
 *
 * A second list of rates would be right on the day it was typed and wrong from the first change of
 * law, on the page somebody chooses a country from.
 */
final class ExpansionBoundaryTest extends TestCase
{
    /** What a place is silent on is read out of the database. */
    use RefreshDatabase;

    #[Test]
    public function no_number_that_could_be_a_rate_is_written_in_the_advisor(): void
    {
        $found = [];

        foreach ($this->files() as $name => $source) {
            foreach (token_get_all($source) as $token) {
                if (! is_array($token)) {
                    continue;
                }

                [$kind, $text, $line] = $token;

                // Indexes, limits and the two ends of a percentage are the only numbers there.
                $number = match ($kind) {
                    T_LNUMBER => in_array($text, ['0', '1', '2', '3', '100'], true) ? null : $text,
                    T_DNUMBER => $text,
                    T_CONSTANT_ENCAPSED_STRING => preg_match('/^[\'"]\d+(\.\d+)?\s*%?[\'"]$/', $text) === 1 && ! in_array(trim($text, '\'"'), ['0', '100'], true) ? $text : null,
                    default => null,
                };

                if ($number !== null) {
                    $found[] = $name.':'.$line.' '.$number;
                }
            }
        }

        self::assertSame([], $found, 'The advisor states a number of its own. A rate is read from an approved rule.');
    }

    #[Test]
    public function rates_and_reliefs_are_read_in_one_place_through_the_shared_reader(): void
    {
        $readers = array_keys(array_filter(
            $this->files(),
            static fn (string $source): bool => preg_match('/RuleOutcome::|RulesInForce|LegalRuleVersion::query|legal_rule_versions/', $source) === 1,
        ));

        self::assertSame(['PlaceTaxRules.php'], $readers);

        $reader = $this->files()['PlaceTaxRules.php'];

        self::assertStringContainsString('->governingOn(', $reader);
        self::assertDoesNotMatchRegularExpression('/->(forJurisdiction|packVersionsFor|ruleVersionsIn)\(/', $reader);

        // Nor does it hold a researched cell to fall back on.
        self::assertStringNotContainsString('ExpansionFact', $reader);
        self::assertSame(
            [ExpansionDimension::TAXES, ExpansionDimension::RELIEFS],
            array_values(array_filter(ExpansionDimension::ALL, ExpansionDimension::isReadFromRules(...))),
        );
    }

    #[Test]
    public function every_tax_the_platform_knows_has_a_name_a_place_can_be_silent_on(): void
    {
        $said = (new PlaceTaxRules)->for(0, '2026-07-15');

        self::assertEqualsCanonicalizing(TaxType::ALL, array_column($said['taxes'], 'tax'));
        self::assertFalse($said['has_rules']);
    }

    #[Test]
    public function the_advisor_never_ranks_a_place_or_scores_one(): void
    {
        foreach ($this->files() as $name => $source) {
            // Names and keys, with comments and sentences left out: those are where it says it does not.
            $code = implode(' ', array_map(
                static fn (array|string $token): string => is_array($token)
                    ? (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) || str_contains($token[1], ' ') ? '' : $token[1])
                    : $token,
                token_get_all($source),
            ));

            self::assertDoesNotMatchRegularExpression("/'(rank|score|best|winner|cheapest|recommended)'/i", $code, $name);
        }

        self::assertFalse((new ReflectionClass(ComparisonMatrix::class))->hasMethod('rank'));
    }

    #[Test]
    public function every_sentence_a_refused_study_gives_is_in_both_languages(): void
    {
        $sentences = (new ReflectionClass(StudyProblems::class))->getConstant('SENTENCES');

        foreach ($sentences as $code => [$en, $ar]) {
            self::assertMatchesRegularExpression('/^[A-Z].*[.]$/', $en, $code);
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $ar, $code);
            self::assertDoesNotMatchRegularExpression('/[٠-٩]/u', $ar, $code.' does not use Western digits');
        }

        // Every code the library can return has one.
        preg_match_all("/'((?:missing|malformed):[a-z_]+|[a-z]+(?:_[a-z]+){2,}):?'/", $this->files()['StudyLibrary.php'], $codes);

        foreach (array_unique($codes[1]) as $code) {
            if (in_array($code, ['legal_entity_id', 'definition_version', 'expansion_studies'], true)) {
                continue;
            }

            self::assertArrayHasKey($code, $sentences, $code.' reaches a form with no sentence.');
        }
    }

    /** @return array<string, string> */
    private function files(): array
    {
        $files = [];

        foreach (glob(app_path('Domain/Legal/Expansion/*.php')) ?: [] as $path) {
            $files[basename($path)] = (string) file_get_contents($path);
        }

        self::assertNotSame([], $files);

        return $files;
    }
}
