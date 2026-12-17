<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\MetricRegistry;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Every heading in the explorer, in a reader's own language on both clients.
 *
 * The metric registry sorts its figures into groups and the dimension registry names the ways of
 * cutting them, and both travel to the clients as identifiers: `logistics`, `expiry_window`. Each
 * client turns those into a phrase out of its own dictionary — `metricGroup.<id>` and
 * `dimension.<id>` — and `t()` falls back to the key itself when the dictionary has no entry. So a
 * group added after the dictionaries were written renders its own identifier as a heading, with
 * nothing failing and nothing logged.
 *
 * That is what had happened, and at a scale worth recording: `logistics` and `purchasing` were
 * never labelled in any of the four dictionaries, so 27 of the 87 figures in the explorer sat
 * under a heading that read `metricGroup.logistics`, in English and in Arabic, on the web and on
 * the handset. Eight of the thirty-three dimensions — `product_type`, `expense_category`,
 * `revenue_category`, `transfer_status`, `expiry_window`, `supplier`, `payment_journal` and
 * `account` — were in the same state.
 *
 * The same shape as {@see InsightVocabularyCoverageTest} one register in: the dictionaries are
 * hand-written and nothing held them to the registries they describe. This asks the registries
 * and reads the client files as text, so it needs neither Node nor the Dart SDK. It checks only
 * that a word exists, not that it is the right word — that part is a reader's judgement and no
 * test can hold it.
 *
 * Deliberately not checked: the *values* a dimension groups by. Those carry their words with them
 * in `value_labels`, set on the definition itself, which is why a dimension of codes needs no
 * client dictionary at all — see `DimensionDefinition::$valueLabels`.
 */
final class MetricVocabularyCoverageTest extends TestCase
{
    /** The web dictionaries, where an entry is indented inside its own section. */
    private const WEB = ['resources/js/i18n/en.js', 'resources/js/i18n/ar.js'];

    /** The handset's file, which holds both languages, so every key must appear twice. */
    private const HANDSET = '../mobile/lib/l10n/strings.dart';

    #[Test]
    public function every_metric_group_is_named_in_both_web_languages(): void
    {
        foreach (self::WEB as $relative) {
            $section = $this->section($relative, 'metricGroup');

            foreach ($this->metricGroups() as $group => $metrics) {
                self::assertStringContainsString(
                    sprintf("        %s: '", $group),
                    $section,
                    $relative.' has no name for the metric group "'.$group.'", which heads '
                        .count($metrics).' figures in the explorer. The heading renders as the '
                        .'identifier itself.',
                );
            }
        }
    }

    #[Test]
    public function every_metric_group_is_named_in_both_handset_languages(): void
    {
        $contents = $this->read(self::HANDSET);

        foreach ($this->metricGroups() as $group => $metrics) {
            self::assertSame(
                2,
                substr_count($contents, sprintf("'metricGroup.%s': '", $group)),
                'strings.dart does not name the metric group "'.$group.'" in both of its tables; it '
                    .'heads '.count($metrics).' figures.',
            );
        }
    }

    #[Test]
    public function every_dimension_is_named_in_both_web_languages(): void
    {
        foreach (self::WEB as $relative) {
            $section = $this->section($relative, 'dimension');

            foreach ($this->dimensions() as $id) {
                self::assertStringContainsString(
                    sprintf("        %s: '", $id),
                    $section,
                    $relative.' has no name for the dimension "'.$id.'", so the grouping is offered '
                        .'under its own identifier.',
                );
            }
        }
    }

    #[Test]
    public function every_dimension_is_named_in_both_handset_languages(): void
    {
        $contents = $this->read(self::HANDSET);

        foreach ($this->dimensions() as $id) {
            self::assertSame(
                2,
                substr_count($contents, sprintf("'dimension.%s': '", $id)),
                'strings.dart does not name the dimension "'.$id.'" in both of its tables.',
            );
        }
    }

    /**
     * The groups the registry actually uses, with the figures in each.
     *
     * @return array<string, list<string>>
     */
    private function metricGroups(): array
    {
        $groups = [];

        foreach (MetricRegistry::all() as $metric) {
            $groups[$metric->group][] = $metric->id;
        }

        self::assertGreaterThanOrEqual(8, count($groups), 'the registry reported almost no groups');

        return $groups;
    }

    /** @return list<string> */
    private function dimensions(): array
    {
        $ids = DimensionRegistry::ids();

        self::assertNotEmpty($ids, 'no dimension is registered at all');

        return $ids;
    }

    /**
     * One named block of a web dictionary, so a key is looked for where it would be read from.
     *
     * `supplier` and `account` are words this product uses in several places, and a search of the
     * whole file finds them under `reports` or `admin` and passes while the explorer still shows
     * the identifier. The block is taken from its opening line to the first closing brace at the
     * same indentation, which is how every section in these files is written.
     */
    private function section(string $relative, string $name): string
    {
        $contents = $this->read($relative);
        $open = sprintf("    %s: {\n", $name);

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
