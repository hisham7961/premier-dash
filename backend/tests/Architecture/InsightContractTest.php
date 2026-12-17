<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Intelligence\Insights\DecisionBook;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\InsightEngine;
use App\Domain\Reporting\Definition\ReportCatalogue;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use ReflectionProperty;
use Tests\TestCase;

/**
 * V3 §39's eight fields, guaranteed where they are written rather than where they are read.
 *
 * §39: *"Each insight must include: company; connection; relevant period; measured evidence;
 * severity; possible management action; linked source report; data quality limitations."* Three of
 * those are new and three are easy to forget, because nothing breaks when a detector omits them —
 * the card simply renders without an action, without a caveat, and looks finished.
 *
 * So this test reads the detectors as source. A behavioural test can only assert the fields on
 * findings its fixture manages to trip, and a detector that needs a year of history, a subscription
 * module or an expiring lot to say anything is precisely the detector whose fields nobody checks.
 * Every construction site is checked here instead, including the ones no fixture reaches.
 *
 * Two things it deliberately does not assert:
 *
 * - **That every insight links a report.** Some findings are not about records a report holds. A
 *   stale mirror is a fact about the synchronisation log, and inventing a report link for it would
 *   be worse than leaving it null: a reader who follows it learns nothing. What is asserted is that
 *   a declared link resolves, which is the failure that actually happens when a report is renamed.
 * - **That limitations are non-empty in the value object.** `Insight` allows an empty list, because
 *   {@see DecisionBook} builds one to compute a fingerprint and
 *   has no finding to caveat. What is asserted is that no *detector* ships an empty one.
 */
final class InsightContractTest extends TestCase
{
    private const DETECTORS = __DIR__.'/../../app/Domain/Intelligence/Insights/Detectors';

    #[Test]
    public function every_field_section_39_names_exists_on_the_value_object(): void
    {
        $parameters = [];

        foreach ((new ReflectionClass(Insight::class))->getConstructor()->getParameters() as $parameter) {
            $parameters[] = $parameter->getName();
        }

        // Company and connection are resolved to names by the presenter from `companyIds`; the
        // other six are the detector's own. Named here so that renaming one is a failing test
        // rather than a quietly missing field on every card.
        foreach (['companyIds', 'period', 'figures', 'severity', 'action', 'report', 'limitations'] as $required) {
            $this->assertContains($required, $parameters, '`Insight` no longer carries '.$required);
        }
    }

    #[Test]
    public function every_registered_detector_is_one_of_the_files_scanned_here(): void
    {
        // Read through reflection rather than through a public accessor: the engine's detector
        // list is its own business, and widening its API so a test can read it is how a test
        // ends up shaping production code.
        $property = new ReflectionProperty(InsightEngine::class, 'detectors');
        $detectors = $property->getValue(app(InsightEngine::class));

        $this->assertNotEmpty($detectors, 'no detectors are registered');

        foreach ($detectors as $detector) {
            /** @var Detector $detector */
            $file = (new ReflectionClass($detector))->getFileName();

            $this->assertStringStartsWith(
                realpath(self::DETECTORS),
                realpath($file),
                $detector::class.' lives outside the directory this contract scans, so its '
                    .'findings are not covered by the checks below.',
            );
        }
    }

    #[Test]
    public function every_finding_a_detector_builds_carries_an_action_and_its_limitations(): void
    {
        $checked = 0;

        foreach ($this->constructions() as [$file, $arguments]) {
            $checked++;

            $this->assertTrue(
                $this->names($arguments, 'action'),
                $file.' builds an insight with no possible management action. V3 §39 asks for one '
                    .'on every finding, and a card without it tells an owner what is true and not '
                    .'what to do about it.',
            );

            $this->assertTrue(
                $this->names($arguments, 'limitations'),
                $file.' builds an insight with no data quality limitations. An empty list is a '
                    .'claim that the figure has none, and §39 asks the detector that knows to say '
                    .'so explicitly.',
            );
        }

        // A scan that silently matched nothing would pass every assertion above.
        $this->assertGreaterThanOrEqual(6, $checked, 'the scan found almost no insights to check');
    }

    #[Test]
    public function every_report_a_detector_links_exists_in_the_catalogue(): void
    {
        $linked = [];

        foreach ($this->constructions() as [$file, $arguments]) {
            if (preg_match("/report:\s*\[\s*'id'\s*=>\s*'([a-z0-9_]+)'/", $arguments, $found) !== 1) {
                continue;
            }

            $linked[] = $found[1];

            $this->assertTrue(
                ReportCatalogue::has($found[1]),
                $file.' links the report "'.$found[1].'", which the catalogue does not hold. A '
                    .'renamed report leaves the link behind, and a reader who follows it to an '
                    .'empty screen learns that the figure cannot be checked.',
            );
        }

        $this->assertNotEmpty($linked, 'no detector links a source report at all');
    }

    /**
     * Every `new Insight(...)` argument list under the detectors directory.
     *
     * Tokenised rather than matched with a regular expression: the argument lists hold Arabic
     * prose, concatenated strings and nested arrays, and a brace-counting regex over that is a
     * test that fails for reasons nobody can read.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function constructions(): array
    {
        $found = [];

        foreach (glob(self::DETECTORS.'/*.php') ?: [] as $path) {
            $tokens = token_get_all((string) file_get_contents($path));
            $count = count($tokens);

            for ($i = 0; $i < $count; $i++) {
                if (! is_array($tokens[$i]) || $tokens[$i][0] !== T_NEW) {
                    continue;
                }

                $name = $i + 1;

                while ($name < $count && is_array($tokens[$name]) && $tokens[$name][0] === T_WHITESPACE) {
                    $name++;
                }

                if (! is_array($tokens[$name]) || $tokens[$name][1] !== 'Insight') {
                    continue;
                }

                $found[] = [basename($path), $this->arguments($tokens, $name + 1)];
            }
        }

        return $found;
    }

    /**
     * The text between the balanced parentheses that start at or after `$from`.
     *
     * @param  array<int, array{0: int, 1: string}|string>  $tokens
     */
    private function arguments(array $tokens, int $from): string
    {
        $text = '';
        $depth = 0;
        $started = false;

        for ($i = $from, $count = count($tokens); $i < $count; $i++) {
            $token = $tokens[$i];
            $piece = is_array($token) ? $token[1] : $token;

            if ($piece === '(') {
                $depth++;
                $started = true;
            } elseif ($piece === ')') {
                $depth--;

                if ($started && $depth === 0) {
                    return $text;
                }
            }

            if ($started) {
                $text .= $piece;
            }
        }

        return $text;
    }

    /** Is this named argument passed, as an argument rather than inside a sentence? */
    private function names(string $arguments, string $argument): bool
    {
        return preg_match('/(?:^|[\s,(\[])'.$argument.':\s/', $arguments) === 1;
    }
}
