<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Intelligence\Insights\InsightEngine;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Every finding and every figure on it, named in a reader's own language on both clients.
 *
 * A finding carries two machine codes a person is meant to read as words: its `kind`, which heads
 * the card, and the keys of its `figures`, which label the rows of evidence underneath. Each client
 * turns those into a phrase out of its own dictionary — `insights.kind.<kind>` and
 * `insights.figure.<key>` — and each falls back to the code itself when the dictionary has no
 * entry. The fallback is why this test exists: nothing breaks, no test fails, and an Arabic reader
 * is shown `nothing_going_out` and `ceiling_days` in a column of otherwise careful prose.
 *
 * That is exactly what had happened. Seven detectors were added after the dictionaries were
 * written, and 51 of their figure keys and all seven of their kinds had no entry in any of the four
 * dictionaries. Three further entries were wrong rather than missing: `bucket`, `found` and
 * `anomalous_period` were labelled "Day", "Days flagged" and "Unusual day", written when the only
 * anomaly scan ran by day — both scans take their grain from the range, so a year-long range was
 * already reporting months under a heading that said day.
 *
 * The same shape as {@see UnavailableReasonCoverageTest}, one register further out: the four
 * dictionaries are hand-written lists, and nothing held them to the detectors they claim to
 * describe. This reads the registry and the detector source and demands each key appear in all
 * four. It reads the client files as text — a key is present or it is not — so it needs neither
 * Node nor the Dart SDK.
 *
 * What it deliberately does not check is the *values*: `cover_basis` is labelled, and the
 * `nothing_going_out` it carries still reaches the screen as a code. That needs a vocabulary for
 * each figure's values and a screen that looks it up, which is listed in `docs/v3/INSIGHTS.md` §6
 * with the rest of the interface work.
 */
final class InsightVocabularyCoverageTest extends TestCase
{
    private const DETECTORS = __DIR__.'/../../app/Domain/Intelligence/Insights/Detectors';

    /** The web dictionaries, where an entry is indented inside its own section. */
    private const WEB = ['resources/js/i18n/en.js', 'resources/js/i18n/ar.js'];

    /** The handset's file, which holds both languages, so every key must appear twice. */
    private const HANDSET = '../mobile/lib/l10n/strings.dart';

    #[Test]
    public function every_registered_kind_is_named_in_both_web_languages(): void
    {
        foreach (self::WEB as $relative) {
            $contents = $this->read($relative);

            foreach ($this->kinds() as $kind) {
                self::assertStringContainsString(
                    sprintf("            %s: '", $kind),
                    $contents,
                    $relative.' has no name for the finding kind "'.$kind.'", so the card is headed '
                        .'with the code itself.',
                );
            }
        }
    }

    #[Test]
    public function every_registered_kind_is_named_in_both_handset_languages(): void
    {
        $contents = $this->read(self::HANDSET);

        foreach ($this->kinds() as $kind) {
            self::assertSame(
                2,
                substr_count($contents, sprintf("'insights.kind.%s': '", $kind)),
                'strings.dart does not name the finding kind "'.$kind.'" in both of its tables.',
            );
        }
    }

    #[Test]
    public function every_figure_a_detector_reports_is_labelled_in_both_web_languages(): void
    {
        foreach (self::WEB as $relative) {
            $contents = $this->read($relative);

            foreach ($this->figures() as $key => $detectors) {
                self::assertStringContainsString(
                    sprintf("            %s: '", $key),
                    $contents,
                    $relative.' has no label for the figure "'.$key.'", reported by '
                        .implode(' and ', $detectors).'. The row is headed with the key itself.',
                );
            }
        }
    }

    #[Test]
    public function every_figure_a_detector_reports_is_labelled_in_both_handset_languages(): void
    {
        $contents = $this->read(self::HANDSET);

        foreach ($this->figures() as $key => $detectors) {
            self::assertSame(
                2,
                substr_count($contents, sprintf("'insights.figure.%s': '", $key)),
                'strings.dart does not label the figure "'.$key.'", reported by '
                    .implode(' and ', $detectors).', in both of its tables.',
            );
        }
    }

    /**
     * Every detector reports figures this test can read.
     *
     * The scan reads the keys out of the `figures:` argument, so a detector that assembles that
     * array somewhere else would be skipped in silence and its keys would go unlabelled with every
     * assertion above still passing. Keep the keys where the index can see them.
     */
    #[Test]
    public function the_scan_reads_figures_from_every_detector(): void
    {
        $perFile = [];

        foreach ($this->figures() as $key => $detectors) {
            foreach ($detectors as $detector) {
                $perFile[$detector][] = $key;
            }
        }

        foreach (glob(self::DETECTORS.'/*.php') ?: [] as $path) {
            $file = basename($path);

            self::assertArrayHasKey(
                $file,
                $perFile,
                $file.' reports no figures this scan could read. Every finding carries its own '
                    .'evidence, so either the keys moved out of the `figures:` argument - put them '
                    .'back, or this index cannot hold the client dictionaries to them - or the '
                    .'detector reports none, which §39 does not allow.',
            );
        }

        self::assertGreaterThanOrEqual(13, count($perFile), 'the scan found almost no detectors');
    }

    /**
     * The kinds the application has actually registered, asked of the engine rather than listed.
     *
     * @return list<string>
     */
    private function kinds(): array
    {
        $keys = app(InsightEngine::class)->keys();

        self::assertNotEmpty($keys, 'no detector is registered at all');

        return $keys;
    }

    /**
     * Figure keys by detector, read from the `figures:` argument of each `new Insight(...)`.
     *
     * Only the top level: a nested array's keys are parts of one figure's value and are never
     * looked up in a dictionary. A key written as a condition - `$spend ? 'consumption' :
     * 'achievement' =>` - contributes both of its branches, because either can reach a card.
     *
     * Read by bracket depth and not by indentation. An earlier version anchored on the sixteen
     * spaces this codebase indents one key per line with, and so could not see the single-line
     * arrays `StaleData` writes - whose `never_synchronised` was unlabelled in all four
     * dictionaries while this test passed. A formatting convention is not a parser.
     *
     * @return array<string, list<string>>
     */
    private function figures(): array
    {
        $found = [];

        foreach (glob(self::DETECTORS.'/*.php') ?: [] as $path) {
            $contents = (string) file_get_contents($path);
            $offset = 0;

            while (($at = strpos($contents, 'figures:', $offset)) !== false) {
                $offset = $at + 8;
                $body = $this->topLevel($contents, $at);

                if ($body === null) {
                    continue;
                }

                foreach ($this->keysOf($body) as $key) {
                    $found[$key][] = basename($path);
                }
            }
        }

        return array_map(
            static fn (array $detectors): array => array_values(array_unique($detectors)),
            $found,
        );
    }

    /**
     * The keys of one array's entries: every quoted name that labels a value.
     *
     * An entry is whatever lies between two top-level commas, and its key is whatever precedes the
     * `=>`. Both branches of a conditional key are taken, since either can reach a card.
     *
     * @return list<string>
     */
    private function keysOf(string $body): array
    {
        $keys = [];

        foreach (explode(',', $body) as $entry) {
            $at = strpos($entry, '=>');

            if ($at === false) {
                continue;
            }

            preg_match_all("/'([a-z0-9_]+)'/", substr($entry, 0, $at), $found);

            foreach ($found[1] as $key) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * The text inside the outermost brackets that open after `$at`, without their nested contents.
     *
     * Every bracket, brace and parenthesis counts as nesting, so a key cannot be smuggled up from
     * a nested array, a match arm or a closure, and a comma inside a call does not end an entry.
     * Nested text becomes spaces rather than vanishing, keeping offsets and line breaks intact.
     */
    private function topLevel(string $contents, int $at): ?string
    {
        $start = strcspn($contents, '[', $at) + $at;

        if ($start >= strlen($contents)) {
            return null;
        }

        // Only a literal array, and only this argument's own. `StaleData` passes its figures on
        // from a private helper as `figures: $figures`, and the next bracket after that belongs to
        // the `where:` beside it - which is how `route` arrived as a figure key. The keys
        // themselves are literal at that helper's three call sites, where this does read them.
        if (preg_match('/^\s*(?:[a-z_]+\s*\(\s*)*$/i', substr($contents, $at + 8, $start - $at - 8)) !== 1) {
            return null;
        }

        $depth = 0;
        $text = '';

        for ($i = $start, $length = strlen($contents); $i < $length; $i++) {
            $character = $contents[$i];

            if (in_array($character, ['[', '{', '('], true)) {
                $depth++;

                if ($depth === 1) {
                    continue;
                }
            }

            if (in_array($character, [']', '}', ')'], true)) {
                $depth--;

                if ($depth === 0) {
                    return $text;
                }
            }

            $text .= $depth === 1 ? $character : ($character === "\n" ? "\n" : ' ');
        }

        return null;
    }

    private function read(string $relative): string
    {
        $path = __DIR__.'/../../'.$relative;

        self::assertFileExists($path);

        return (string) file_get_contents($path);
    }
}
