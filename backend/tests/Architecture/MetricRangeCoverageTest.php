<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Analytics\Support\Metric;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Both clients know every state a metric can arrive in, and a band is never drawn as a figure.
 *
 * `Metric` is the one envelope every figure in this platform travels in, and its state is the
 * reader's only guide to what the number in front of them means. §21 added a fourth state —
 * `range`, a figure known only to fall between two bounds — because a penalty rule that states
 * "between 1,000 and 5,000" has no single amount, and the two things a program reaches for when
 * it wants one anyway are both lies: the midpoint is a figure nobody worked out, and either end
 * is true only at that end.
 *
 * That makes the client side the whole risk. A state a client has not been taught falls through
 * whatever its parser's default branch is, and on both clients that branch is the honest one —
 * `WITH_VALUE` on the web does not list `range`, and `MetricState.parse` answers `unknown` — so
 * an untaught client says "not available" instead of printing a wrong number. This test is what
 * keeps that true in both directions: it fails when a state is added to the server and not to a
 * client, AND it fails if someone ever puts `range` on either client's single-figure list.
 *
 * It reads both client files as text, so it needs neither Node nor the Dart SDK, in the shape of
 * {@see MetricVocabularyCoverageTest} and {@see InsightVocabularyCoverageTest}. It checks that a
 * word exists and that one word is absent from one list; whether the sentence is well written is
 * a reader's judgement and no test holds it.
 */
final class MetricRangeCoverageTest extends TestCase
{
    /** The web's reader for the envelope. */
    private const WEB_READER = 'resources/js/lib/metric.js';

    /** The web dictionaries. */
    private const WEB = ['resources/js/i18n/en.js', 'resources/js/i18n/ar.js'];

    /** The handset's reader for the envelope. */
    private const HANDSET_READER = '../mobile/lib/models/metric.dart';

    /** The handset's dictionary file, which holds both languages, so every key appears twice. */
    private const HANDSET = '../mobile/lib/l10n/strings.dart';

    #[Test]
    public function the_web_parses_every_state_the_server_can_send(): void
    {
        $source = $this->read(self::WEB_READER);

        self::assertMatchesRegularExpression(
            '/export const METRIC_STATES = \[[^\]]+\]/',
            $source,
            self::WEB_READER.' no longer publishes the list of states this test holds the server to.',
        );

        foreach (Metric::STATES as $state) {
            self::assertStringContainsString(
                "'".$state."'",
                $source,
                self::WEB_READER.' never names the state "'.$state.'", so a metric in that state '
                    .'falls through every branch of the web reader.',
            );
        }
    }

    #[Test]
    public function the_handset_parses_every_state_the_server_can_send(): void
    {
        $source = $this->read(self::HANDSET_READER);

        foreach (Metric::STATES as $state) {
            self::assertStringContainsString(
                "'".$state."' => MetricState.",
                $source,
                'MetricState.parse has no branch for "'.$state.'", so the handset reads a metric '
                    .'in that state as MetricState.unknown.',
            );
        }
    }

    /**
     * The fail-closed rule, stated as a test rather than as a comment.
     *
     * A range is not one figure, so neither client may treat it as one. Adding `range` to the
     * web's `WITH_VALUE` or to the handset's `isAvailable` would make `metricValue()` return a
     * bound and every tile on both clients would print the low end of a band as though it were
     * the amount — silently, with no other test noticing.
     */
    #[Test]
    public function neither_client_counts_a_range_among_the_states_that_carry_a_figure(): void
    {
        $web = $this->read(self::WEB_READER);

        self::assertMatchesRegularExpression(
            "/const WITH_VALUE = \['ok', 'estimated'\];/",
            $web,
            'the web\'s list of states that carry a single figure has changed. If `range` is now '
                .'on it, every tile prints one end of a band as the amount.',
        );

        $handset = $this->read(self::HANDSET_READER);

        self::assertMatchesRegularExpression(
            '/bool get isAvailable =>\s*\(state == MetricState\.ok \|\| state == MetricState\.estimated\) && raw != null;/',
            $handset,
            'the handset\'s isAvailable has changed. If it now admits MetricState.range, every '
                .'tile prints one end of a band as the amount.',
        );
    }

    /**
     * A band needs its own words, not an estimate's.
     *
     * R4.21 asks for the accompanying sentence in English and Arabic on both clients. The badge
     * alone is not enough: "Range" over two numbers does not say why there is no third, and that
     * is the one thing a reader has to understand before acting on it.
     */
    #[Test]
    public function a_range_is_explained_in_both_languages_on_both_clients(): void
    {
        foreach (self::WEB as $relative) {
            $dictionary = $this->read($relative);

            foreach (['range', 'rangeNote', 'rangeSpan'] as $key) {
                self::assertStringContainsString(
                    '        '.$key.': ',
                    $dictionary,
                    $relative.' has no metric.'.$key.', so a band renders with its own key on screen.',
                );
            }
        }

        $handset = $this->read(self::HANDSET);

        foreach (['range', 'rangeNote', 'rangeSpan'] as $key) {
            self::assertSame(
                2,
                substr_count($handset, "'metric.".$key."':"),
                'strings.dart does not carry metric.'.$key.' in both of its tables.',
            );
        }
    }

    /** The span pattern must name both ends, in both languages, on both clients. */
    #[Test]
    public function the_span_pattern_names_both_ends(): void
    {
        foreach ([...self::WEB, self::HANDSET] as $relative) {
            $contents = $this->read($relative);

            foreach (['{low}', '{high}'] as $placeholder) {
                self::assertStringContainsString(
                    $placeholder,
                    $contents,
                    $relative.' writes a range span without '.$placeholder.', so one end of the '
                        .'band is dropped.',
                );
            }
        }
    }

    private function read(string $relative): string
    {
        $path = base_path($relative);

        self::assertFileExists($path);

        return (string) file_get_contents($path);
    }
}
