<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboards;

use App\Domain\Dashboards\WidgetKind;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Every **panel** source the widget registry declares has a screen on the handset.
 *
 * A panel widget holds no answer of its own: it holds a pointer to the screen that owns the
 * figure, and the pointer is the `source` this server sends from {@see WidgetKind::catalogue()}.
 * The Flutter client turns that source into a destination in one `switch`, and anything the
 * switch does not name falls through to `_ => null`, which draws "This panel opens on the web."
 *
 * That sentence is a lie the moment the screen exists on the phone, and it is a lie nothing
 * notices: the handset's own tests build dashboards from a hand-written list of kinds, and the
 * recorded `dashboard-catalogue` fixture they fetch carries no `source` at all. So a source
 * added here — the registry is a server-side file — leaves every Dart test green and tells
 * readers to go and use a web page that is already on their phone. The registry is the half of
 * that pair this repository can read from PHP, which is why the check lives here rather than in
 * `mobile/test/`: it has to fail when THIS file gains a panel, not when the handset does.
 *
 * The switch is read as text. That is the point — the alternative is a second copy of the list
 * in a fixture, and a second copy is the defect this test exists to prevent.
 */
final class PanelParityTest extends TestCase
{
    /** The handset file that maps a panel source to a screen. */
    private const SCREEN = '../mobile/lib/ui/screens/dashboards_screen.dart';

    /** The page that documents the mapping for a reader who is not going to open either file. */
    private const MATRIX = '../docs/v3/FEATURE_PARITY_MATRIX.md';

    /**
     * Every `source` the registry gives a panel-shaped widget.
     *
     * @return list<string>
     */
    private function registrySources(): array
    {
        $sources = [];

        foreach (WidgetKind::catalogue() as $kind => $spec) {
            if (($spec['shape'] ?? null) !== WidgetKind::SHAPE_PANEL) {
                continue;
            }

            $source = $spec['source'] ?? null;

            $this->assertIsString(
                $source,
                "The panel widget {$kind} declares no source, so nothing can route it.",
            );

            $sources[] = $source;
        }

        sort($sources);

        return $sources;
    }

    /** The `_panelScreen()` switch, as the handset file spells it. */
    private function handsetSwitch(): string
    {
        $path = base_path(self::SCREEN);

        $this->assertFileExists($path, 'The handset screen this test reads is not in the tree.');

        $source = (string) file_get_contents($path);
        $start = strpos($source, 'Widget? _panelScreen() => switch (built.source) {');

        $this->assertNotFalse($start, '_panelScreen() is not where this test expects it.');

        $end = strpos($source, "\n  };", $start);

        $this->assertNotFalse($end, 'The _panelScreen() switch does not end where expected.');

        return substr($source, $start, $end - $start);
    }

    #[Test]
    public function every_panel_source_has_a_handset_screen(): void
    {
        $body = $this->handsetSwitch();

        foreach ($this->registrySources() as $source) {
            $this->assertStringContainsString(
                "'".$source."'",
                $body,
                "The registry declares the panel source {$source} and the handset's "
                .'_panelScreen() does not map it, so the panel on the phone will say the screen '
                .'opens on the web. Add an arm for it in '.self::SCREEN.', or give the reader a '
                .'reason there is none.',
            );
        }
    }

    #[Test]
    public function the_handset_maps_nothing_the_registry_does_not_send(): void
    {
        preg_match_all("/'([a-z0-9._-]+)'\s*(?:\|\||=>)/", $this->handsetSwitch(), $matches);

        $mapped = array_values(array_unique($matches[1]));

        $this->assertNotEmpty($mapped, 'No sources were read out of the handset switch.');

        foreach ($mapped as $source) {
            $this->assertContains(
                $source,
                $this->registrySources(),
                "The handset routes the panel source {$source}, which this registry never sends. "
                .'Either the source was renamed here and not there, or the arm is dead.',
            );
        }
    }

    #[Test]
    public function an_unmapped_source_still_falls_through_rather_than_throwing(): void
    {
        // The honest end of the switch. A source with no screen has to reach it: the panel then
        // says it opens on the web, which is true of a source nobody has built a screen for.
        $this->assertStringContainsString('_ => null', $this->handsetSwitch());
    }

    #[Test]
    public function the_parity_matrix_lists_the_panels_it_claims_to(): void
    {
        $path = base_path(self::MATRIX);

        $this->assertFileExists($path);

        $page = (string) file_get_contents($path);
        $sources = $this->registrySources();

        foreach ($sources as $source) {
            $this->assertStringContainsString(
                '| `'.$source.'` |',
                $page,
                "The parity matrix's table of panels has no row for {$source}, so the page "
                .'undercounts what the builder offers.',
            );
        }

        // And no more rows than there are panels: a row for a source the registry dropped would
        // read as a destination that still exists.
        // Only the rows of the panel table: the page carries other tables with a backticked
        // second column, and counting those would make this assertion agree by accident.
        $table = strstr($page, '| Panel | Source | Handset screen |');

        $this->assertIsString($table, 'The parity matrix has no table of panels.');

        $table = strstr($table, "\n\n", true) ?: $table;

        preg_match_all('/^\| [^|]+ \| `([a-z0-9._-]+)` \| /m', $table, $rows);

        $listed = array_values(array_unique($rows[1]));
        sort($listed);

        $this->assertSame(
            $sources,
            $listed,
            'The panel table in '.self::MATRIX.' is not the set of panel sources this registry '
            .'declares.',
        );
    }
}
