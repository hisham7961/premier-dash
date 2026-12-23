<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Legal\Rules\RecordAttribute;
use App\Domain\Legal\Rules\RecordEvidence;
use App\Domain\Legal\Rules\RuleInputs;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What a rule may ask of one recorded row, held against the code that answers it.
 *
 * An attribute that is declared and not rendered is a rule input that validates, stores and then
 * reads `unknown` for ever, with nothing to tell the curator why.
 */
final class RecordAttributeCoverageTest extends TestCase
{
    #[Test]
    public function every_attribute_belongs_to_a_kind_of_record_that_is_declared(): void
    {
        $asked = array_values(array_unique(array_column(RecordAttribute::catalogue(), 'subject')));

        // Both ways: a subject no attribute describes is a record no rule can ask about.
        self::assertSame(RecordAttribute::SUBJECTS, $asked);
    }

    #[Test]
    public function every_attribute_is_rendered_as_the_type_it_declares(): void
    {
        $samples = [
            RuleInputs::STRING => ['a value', 'a value'],
            RuleInputs::COUNTRY_CODE => ['kw', 'KW'],
            RuleInputs::BOOLEAN => [false, false],
            RuleInputs::INTEGER => [0, 0],
            RuleInputs::DECIMAL => ['25.5', ['value' => '25.5', 'unit' => 'percent']],
        ];

        foreach (RecordAttribute::catalogue() as $key => $declared) {
            self::assertArrayHasKey($declared['type'], $samples, $key.' answers a type RecordEvidence has no branch for');

            [$held, $read] = $samples[$declared['type']];

            [$evidence, $gaps] = RecordEvidence::gather(['asked' => $this->input($key, $declared)], [$key => $held]);

            self::assertSame([], $gaps, $key);
            // `false` and `0` are recorded answers. Reading either as an empty column would turn
            // "no premises" into "nobody said".
            self::assertSame($read, $evidence['asked'], $key);
        }
    }

    #[Test]
    public function an_attribute_nobody_recorded_is_a_gap_and_never_a_default(): void
    {
        foreach (RecordAttribute::catalogue() as $key => $declared) {
            [$evidence, $gaps] = RecordEvidence::gather(['asked' => $this->input($key, $declared)], [$key => null]);

            self::assertSame([], $evidence, $key);
            self::assertSame(['asked' => 'nobody_recorded_it'], $gaps, $key);
        }
    }

    #[Test]
    public function every_attribute_can_be_declared_by_a_rule_as_the_catalogue_describes_it(): void
    {
        foreach (RecordAttribute::catalogue() as $key => $declared) {
            self::assertSame([], RuleInputs::problemsWith(['asked' => $this->input($key, $declared)]), $key);
            self::assertNotSame('', trim($declared['read_from']), $key);
            self::assertMatchesRegularExpression('/^[a-z][a-z0-9_]{2,62}$/', $key);
        }
    }

    #[Test]
    public function every_reason_a_field_could_not_be_read_has_words_in_both_languages(): void
    {
        $source = '';

        foreach (['Rules/RecordEvidence', 'Obligations/FactEvidence', 'Obligations/CompanyEvidence', 'Derived/DerivedFigures'] as $file) {
            $source .= (string) file_get_contents(app_path("Domain/Legal/{$file}.php"));
        }

        // A reason is a sentence written with underscores: at least three words, returned beside a
        // null, put in the gaps, chosen between, or handed to the one helper that names a missing figure.
        preg_match_all(
            "/(?:null, |\\?\\? |\\] = |: |=> |->gap\\(\\s*\\\$answer,\\s*)'([a-z]+(?:_[a-z]+){2,})'/",
            $source,
            $found,
        );

        $reasons = array_values(array_unique($found[1]));

        // One of each shape, so a scan that stops matching cannot pass by finding nothing.
        foreach ([
            'nobody_recorded_it', 'nobody_supplied_it', 'the_figure_could_not_be_computed',
            'no_company_is_linked_to_this_entity_with_a_verified_link',
            'the_figures_could_not_be_stated_in_one_currency', 'part_of_the_window_has_not_been_read',
            'the_rule_asks_for_a_field_this_record_does_not_have', 'its_registration_is_suspended',
        ] as $known) {
            self::assertContains($known, $reasons);
        }

        foreach ($reasons as $reason) {
            foreach (['en', 'ar'] as $locale) {
                self::assertTrue(
                    app('translator')->has('legal.rule_gap_'.$reason, $locale, false),
                    "legal.rule_gap_{$reason} has no {$locale} sentence, so a reader is shown the key.",
                );
            }
        }
    }

    /**
     * @param  array<string, mixed>  $declared
     * @return array<string, mixed>
     */
    private function input(string $key, array $declared): array
    {
        return array_filter([
            'type' => $declared['type'],
            'source' => RuleInputs::FROM_RECORD,
            'record_key' => $key,
            'unit' => $declared['unit'],
        ], static fn ($value): bool => $value !== null);
    }
}
