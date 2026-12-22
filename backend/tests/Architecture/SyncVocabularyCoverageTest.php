<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Sync\MapperRegistry;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Every synchronisation step named in a reader's own language, on the Sync screen.
 *
 * `MapperRegistry::steps()` is the list of things this platform reads out of Odoo, and three
 * tables on `/admin/sync` are keyed on it: the checkpoint list, the last run, and completeness
 * against Odoo. Each looks the step up in `admin.sync.steps` and falls back to printing the key
 * when it finds nothing — so a step added to the registry and not to the two dictionaries
 * renders `tax_groups` at the reader, in a column headed "Data set", with nothing failing and
 * nothing logged.
 *
 * That is not hypothetical. Five of the thirty steps — `tax_groups`, `taxes`,
 * `fiscal_positions`, `units_of_measure` and `invoice_taxes` — had no label in either language
 * until this test was written, and the only reason it was noticed was that someone rendered the
 * page and read it. This is the cheaper way to notice.
 *
 * Not asserted: that the word is the right word. An Arabic reader judges the Arabic; a test
 * can only insist there is some.
 */
final class SyncVocabularyCoverageTest extends TestCase
{
    private const DICTIONARIES = ['resources/js/i18n/en.js', 'resources/js/i18n/ar.js'];

    #[Test]
    public function every_synchronisation_step_is_named_in_both_languages(): void
    {
        $keys = array_column(MapperRegistry::steps(), 'key');

        self::assertNotEmpty($keys, 'The mapper registry declares no steps at all.');

        foreach (self::DICTIONARIES as $relative) {
            $steps = $this->stepVocabulary($relative);

            $missing = array_values(array_diff($keys, array_keys($steps)));
            sort($missing);

            self::assertSame(
                [],
                $missing,
                $relative.' has no word for '.count($missing).' of the '.count($keys)
                    .' synchronisation steps, so the Sync screen prints the raw key for each: '
                    .implode(', ', $missing),
            );
        }
    }

    #[Test]
    public function the_vocabulary_names_no_step_the_registry_has_dropped(): void
    {
        $keys = array_column(MapperRegistry::steps(), 'key');

        foreach (self::DICTIONARIES as $relative) {
            $extra = array_values(array_diff(array_keys($this->stepVocabulary($relative)), $keys));
            sort($extra);

            // Not a defect a reader ever sees, but a word for a step that no longer exists is a
            // word nobody will ever maintain, and it misleads the next person reading the file.
            self::assertSame(
                [],
                $extra,
                $relative.' words '.count($extra).' steps the registry no longer has: '
                    .implode(', ', $extra),
            );
        }
    }

    /**
     * The `admin.sync.steps` block of a dictionary, as key => label.
     *
     * Read as text rather than through Node, for the same reason
     * {@see StatusVocabularyCoverageTest} does: this suite has PHP and nothing else.
     *
     * @return array<string, string>
     */
    private function stepVocabulary(string $relative): array
    {
        $path = base_path($relative);

        self::assertFileExists($path, $relative.' is missing.');

        $source = (string) file_get_contents($path);

        // `steps: {` appears once inside the admin.sync section, and other pages have steps of their
        // own: find the section first, then take the block up to its closing brace. The entries are
        // one per line, `key: 'label',`.
        $section = strpos($source, "\n        sync: {\n", (int) strpos($source, "\n    admin: {\n"));

        self::assertNotFalse($section, $relative.' has no admin.sync section.');

        $start = strpos($source, "            steps: {\n", $section);

        self::assertNotFalse($start, $relative.' has no admin.sync.steps block.');

        $end = strpos($source, "\n            },", $start);

        self::assertNotFalse($end, $relative.' has an unterminated admin.sync.steps block.');

        preg_match_all(
            "/^\s*([a-z_]+): '(.*)',$/mu",
            substr($source, $start, $end - $start),
            $matches,
            PREG_SET_ORDER,
        );

        $steps = [];
        foreach ($matches as $match) {
            $steps[$match[1]] = $match[2];

            self::assertNotSame(
                '',
                trim($match[2]),
                $relative.' words '.$match[1].' with an empty string, which prints as nothing.',
            );
        }

        return $steps;
    }
}
