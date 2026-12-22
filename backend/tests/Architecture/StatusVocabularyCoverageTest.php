<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\StatusLabels;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Every coded cell in a report, in a reader's own language, on all three surfaces.
 *
 * A record report carries Odoo's codes — `sale`, `partial`, `unobserved` — and each surface
 * turns them into words out of its own dictionary: `StatusLabels::sets()` for the export files,
 * `status.<set>.<code>` in the two web dictionaries, the same key in the handset's. Each of the
 * three falls back to printing the raw code, so a set added to one and not the others renders
 * `unobserved` in a cell on the surfaces that were missed, with nothing failing and nothing
 * logged — exactly the failure {@see MetricVocabularyCoverageTest} was written for one register
 * up, and the reason this one exists a register down.
 *
 * Three things are asserted, in this order: a column declaring a set has one in PHP, every code
 * in that set is in both web dictionaries, and every code is in the handset's two maps. Reading
 * the client files as text keeps this free of Node and the Dart SDK.
 *
 * Not asserted: that the word is the right word. That is a reader's judgement, and the Arabic
 * is checked by an Arabic reader, not by a test.
 */
final class StatusVocabularyCoverageTest extends TestCase
{
    private const WEB = ['resources/js/i18n/en.js', 'resources/js/i18n/ar.js'];

    private const HANDSET = '../mobile/lib/l10n/strings.dart';

    #[Test]
    public function every_declared_status_column_names_a_set_that_exists(): void
    {
        $sets = StatusLabels::sets();

        foreach (ReportCatalogue::all() as $id => $report) {
            foreach ($report->columns as $column) {
                if ($column->type !== 'status') {
                    continue;
                }

                self::assertNotNull(
                    $column->statusSet,
                    "{$id}.{$column->id} is a status column with no vocabulary, so every cell in "
                        .'it prints Odoo\'s raw code.',
                );

                self::assertArrayHasKey(
                    $column->statusSet,
                    $sets,
                    "{$id}.{$column->id} names the vocabulary '{$column->statusSet}', which "
                        .'StatusLabels does not hold.',
                );
            }
        }
    }

    #[Test]
    public function every_code_in_every_used_set_is_worded_in_both_web_languages(): void
    {
        foreach (self::WEB as $relative) {
            $section = $this->section($relative, 'status');

            foreach ($this->usedSets() as $set => $codes) {
                self::assertStringContainsString(
                    sprintf('        %s: {', $set),
                    $section,
                    $relative.' has no '.$set.' vocabulary, so those cells print their codes.',
                );

                foreach ($codes as $code) {
                    // A code with a space or a dot in it is quoted in the dictionary; the rest
                    // are bare keys. Both spellings are accepted, because which one a code takes
                    // is JavaScript's rule, not this platform's.
                    $bare = sprintf("            %s: '", $code);
                    $quoted = sprintf("            '%s': '", $code);

                    self::assertTrue(
                        str_contains($section, $bare) || str_contains($section, $quoted),
                        $relative.' has no word for '.$set.'.'.$code.', so that cell prints the code.',
                    );
                }
            }
        }
    }

    #[Test]
    public function every_code_in_every_used_set_is_worded_in_both_handset_languages(): void
    {
        $contents = $this->read(self::HANDSET);

        foreach ($this->usedSets() as $set => $codes) {
            foreach ($codes as $code) {
                $key = sprintf("'status.%s.%s':", $set, $code);

                self::assertSame(
                    2,
                    substr_count($contents, $key),
                    'The handset needs '.$key.' in both its English and its Arabic map; it has '
                        .substr_count($contents, $key).'.',
                );
            }
        }
    }

    /**
     * The vocabularies a declared report actually puts on screen, and their codes.
     *
     * Only the used ones: a set defined but not yet declared on a column is a vocabulary with
     * no cells, and holding the dictionaries to it would be asking three clients to translate
     * words nobody can read yet.
     *
     * @return array<string, list<string>>
     */
    private function usedSets(): array
    {
        $used = [];

        foreach (ReportCatalogue::all() as $report) {
            foreach ($report->columns as $column) {
                if ($column->type === 'status' && $column->statusSet !== null) {
                    $used[$column->statusSet] = true;
                }
            }
        }

        $out = [];

        foreach (StatusLabels::sets() as $set => $codes) {
            if (isset($used[$set])) {
                $out[$set] = array_keys($codes);
            }
        }

        self::assertNotSame([], $out, 'No report declares a status column at all, which cannot be right.');

        return $out;
    }

    private function section(string $relative, string $name): string
    {
        $contents = $this->read($relative);
        // From the start of its line: a screen's own `status` words sit deeper and can come first.
        $open = sprintf("\n    %s: {\n", $name);

        self::assertStringContainsString($open, $contents, $relative.' has no '.$name.' section at all.');

        $from = strpos($contents, $open) + strlen($open);
        $to = strpos($contents, "\n    },\n", $from);

        self::assertNotFalse($to, $relative.'\'s '.$name.' section is not closed at its own indentation.');

        return substr($contents, $from, $to - $from);
    }

    private function read(string $relative): string
    {
        $path = __DIR__.'/../../'.$relative;

        self::assertFileExists($path);

        return (string) file_get_contents($path);
    }
}
