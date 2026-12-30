<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\DimensionPermissions;
use App\Domain\Access\Permissions;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\StatisticsRegistry;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A page asks the engine of figures only for what its reader may have.
 *
 * Beside their own answer a few pages draw a panel of the statistics, or put a question of their own. The web keeps the rights these want in
 * one file and does not ask where one of them is missing. The server decides all the same, so this test holds the two to each other: every
 * panel and every figure a page names stands in that file, with the rights the registries of the server give it.
 */
final class WhatAPageAsksForTest extends TestCase
{
    private const WANTS = 'resources/js/lib/figureRights.js';

    #[Test]
    public function every_panel_a_page_draws_wants_what_its_figures_want(): void
    {
        $said = $this->said('PANEL_WANTS');
        self::assertSame($this->named("/usePanel\\('([a-z_]+)'/"), array_keys($said), self::WANTS.' names the panels the pages draw, and no other.');

        foreach ($said as $id => $rights) {
            $panel = StatisticsRegistry::get($id);
            self::assertSame($this->rightsOf($panel->metrics), $rights, "The rights of the panel {$id}.");
            self::assertSame([], DimensionPermissions::behind($panel->dimensions), "What the panel {$id} is grouped by is open to whoever may see its figures.");
        }
    }

    #[Test]
    public function every_figure_a_page_asks_for_wants_what_the_server_wants(): void
    {
        $said = $this->said('FIGURE_WANTS');
        $figures = [];
        foreach ($this->named('/useQuestion\\(\\(\\) => \\(\\{ metrics: \\[([^\\]]+)\\]/') as $list) {
            preg_match_all("/'([a-z_]+)'/", $list, $each);
            $figures = [...$figures, ...$each[1]];
        }
        sort($figures);
        self::assertSame(array_values(array_unique($figures)), array_keys($said), self::WANTS.' names the figures the pages ask for, and no other.');

        foreach ($said as $id => $rights) {
            self::assertSame($this->rightsOf([$id]), $rights, "The rights of the figure {$id}.");
        }
    }

    #[Test]
    public function the_engine_is_asked_only_by_whoever_may_open_it(): void
    {
        self::assertSame(1, preg_match("/export const ENGINE_WANTS = '([a-z_.]+)';/", (string) file_get_contents(base_path(self::WANTS)), $said), self::WANTS.' says what the engine wants.');

        foreach (['api.v1.statistics.panel', 'api.v1.analytics.query'] as $name) {
            $rights = array_values(array_filter(Route::getRoutes()->getByName($name)?->gatherMiddleware() ?? [], static fn (mixed $one): bool => is_string($one) && str_starts_with($one, 'permission:')));
            self::assertSame(["permission:{$said[1]}"], $rights, "What {$name} stands behind.");
        }
    }

    /**
     * @param  list<string>  $metrics
     * @return list<string> what a reader needs for all of them and for what they are worked out from
     */
    private function rightsOf(array $metrics): array
    {
        $rights = [];
        foreach ($metrics as $id) {
            $metric = MetricRegistry::get($id);
            $rights = [...$rights, ...Permissions::figuresNeed($metric->permission)];
        }
        sort($rights);

        return array_values(array_unique($rights));
    }

    /** @return array<string, list<string>> */
    private function said(string $name): array
    {
        self::assertSame(1, preg_match('/export const '.$name.' = \\{(.*?)\\n\\};/s', (string) file_get_contents(base_path(self::WANTS)), $body), self::WANTS." says {$name}.");
        preg_match_all('/^    ([a-z_]+): \\[([^\\]]*)\\],$/m', $body[1], $lines, PREG_SET_ORDER);
        $said = [];
        foreach ($lines as [, $id, $list]) {
            preg_match_all("/'([a-z_.]+)'/", $list, $rights);
            $said[$id] = $rights[1];
            sort($said[$id]);
        }
        ksort($said);

        return $said;
    }

    /** @return list<string> everything the pages and what they are made of name in this way, once, in order */
    private function named(string $pattern): array
    {
        $named = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('resources/js'), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (! in_array($file->getExtension(), ['js', 'vue'], true) || preg_match_all($pattern, (string) file_get_contents($file->getPathname()), $found) === 0) {
                continue;
            }
            $named = [...$named, ...$found[1]];
        }
        sort($named);

        return array_values(array_unique($named));
    }
}
