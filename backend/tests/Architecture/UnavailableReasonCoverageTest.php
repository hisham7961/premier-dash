<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Analytics\Support\Unavailable;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\TestCase;

/**
 * A refusal the reader can read, in both languages, on both clients.
 *
 * Every figure the platform cannot produce says which of `Unavailable`'s reasons applies, and each
 * client turns that machine code into a sentence out of its own dictionary. There are five copies
 * of the list: the constants themselves, `en.js`, `ar.js`, and the two tables in the handset's
 * `strings.dart`. Each client has a test that its dictionary answers a list of codes — but every
 * one of those lists is *written out by hand*, so adding a constant and forgetting the list makes
 * all four tests pass while the owner reads "Not available" where a specific explanation existed.
 *
 * This is the index over the five. It reflects the constants and demands each one appear in every
 * dictionary and in the hand-written list the web test iterates, so the hand lists cannot fall
 * behind the class they claim to enumerate. It reads the client files as text rather than parsing
 * them: a key is present or it is not, and a grep is enough to say which, in a backend test that
 * needs neither Node nor the Dart SDK to run.
 *
 * The same shape of defect as the R1 sweep's root cause, one layer down: a register that could not
 * be searched by the thing it registers.
 */
final class UnavailableReasonCoverageTest extends TestCase
{
    /** @return list<string> */
    private function reasons(): array
    {
        /** @var list<string> $values */
        $values = array_values((new ReflectionClass(Unavailable::class))->getConstants());

        return $values;
    }

    #[Test]
    public function every_reason_has_a_sentence_in_both_web_languages(): void
    {
        foreach (['resources/js/i18n/en.js', 'resources/js/i18n/ar.js'] as $relative) {
            $contents = (string) file_get_contents(__DIR__.'/../../'.$relative);

            foreach ($this->reasons() as $reason) {
                self::assertStringContainsString(
                    sprintf("            %s: '", $reason),
                    $contents,
                    "{$relative} has no sentence for the reason '{$reason}'",
                );
            }
        }
    }

    /**
     * Both of the handset's tables, counted.
     *
     * One entry is not enough: `strings.dart` holds an English table and an Arabic one in the same
     * file, and a code added to only the first prints English on an Arabic screen — which is the
     * exact defect `metric_reason_test.dart` was written for after the handset printed raw codes.
     */
    #[Test]
    public function every_reason_appears_in_both_handset_tables(): void
    {
        $contents = (string) file_get_contents(__DIR__.'/../../../mobile/lib/l10n/strings.dart');

        /*
         * Each table on its own, not a count of two across the file.
         *
         * It used to count two, and two in the English table satisfied it: a code inserted twice
         * into `_en` and never into `_ar` passed, which is a duplicate key in a Dart constant map
         * — a compile error — and a raw code on every Arabic screen. The count answered "is it in
         * the file twice", and the question is "is it in each table once".
         */
        $halves = explode('const Map<String, String> _ar = {', $contents);

        self::assertCount(2, $halves, 'strings.dart no longer declares an `_ar` table this test can find');

        foreach (['English' => $halves[0], 'Arabic' => $halves[1]] as $language => $table) {
            foreach ($this->reasons() as $reason) {
                self::assertSame(
                    1,
                    substr_count($table, "'metric.reason.{$reason}':"),
                    "strings.dart should carry '{$reason}' exactly once in the {$language} table",
                );
            }
        }
    }

    /**
     * And the web's own hand-written list, which is what actually iterates the dictionaries.
     *
     * Without this, a reason could be added to `en.js` and `ar.js` and still never be checked by
     * the test that claims to check them all.
     */
    #[Test]
    public function the_web_test_iterates_every_reason(): void
    {
        $contents = (string) file_get_contents(__DIR__.'/../../resources/js/i18n/i18n.test.mjs');

        foreach ($this->reasons() as $reason) {
            self::assertStringContainsString(
                "        '{$reason}',",
                $contents,
                "i18n.test.mjs does not iterate the reason '{$reason}', so its dictionaries are unchecked for it",
            );
        }
    }

    /** The reasons are worth having only if the server can describe them too. */
    #[Test]
    public function every_reason_is_described_by_the_server_in_both_languages(): void
    {
        $fallback = Unavailable::describe('a_reason_that_does_not_exist');

        foreach ($this->reasons() as $reason) {
            $described = Unavailable::describe($reason);

            self::assertNotSame(
                $fallback['en'],
                $described['en'],
                "Unavailable::describe() falls through to the generic sentence for '{$reason}'",
            );
            self::assertNotSame($fallback['ar'], $described['ar']);
        }
    }

    /** A sanity check on the reflection itself, so a renamed class cannot empty this test. */
    #[Test]
    public function the_reason_list_is_not_empty(): void
    {
        self::assertGreaterThanOrEqual(17, count($this->reasons()));
        self::assertContains('measured_in_points', $this->reasons());
    }
}
