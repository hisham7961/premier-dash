<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Navigation\Pages\StrategyPages;
use App\Domain\Research\PageRead;
use App\Domain\Research\SourceKind;
use App\Domain\Strategy\Profile\Facts\FactBook;
use App\Domain\Strategy\Profile\HowComplete;
use App\Domain\Strategy\Profile\Imports\EvidenceImports;
use App\Models\ResearchPage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TestsNamedInDocuments;
use Tests\TestCase;

/** The pages about the profile, the reader of the web and what can be seen outside say what the code does, and the browser stands where they say it does. */
final class WhatIsReadOutsideIsDescribedAsItIsTest extends TestCase
{
    use TestsNamedInDocuments;

    private const PROFILE = 'docs/v5/STRATEGIC_PROFILE_AND_BRAND_KNOWLEDGE.md';

    private const READER = 'docs/v5/RESEARCH_BROWSER_AND_SOURCE_POLICY.md';

    private const COVERAGE = 'docs/v5/SOURCE_AND_MARKET_COVERAGE.md';

    private const COMPOSE = 'infrastructure/docker-compose.prod.yml';

    #[Test]
    public function the_page_on_the_profile_names_every_standing_its_limits_and_its_pages(): void
    {
        $page = $this->document(self::PROFILE);
        $this->assertEveryFileIsThere(self::PROFILE);
        self::assertSame(array_values((array) trans('strategy_core.standing', locale: 'en')), self::firstCells($page, 'Standing'));

        self::assertStringContainsString('up to '.EvidenceImports::MOST_ROWS.' rows', $page);
        self::assertStringContainsString('older than '.HowComplete::HOLDS_FOR_DAYS.' days', $page);
        self::assertStringContainsString('asked again after '.(new \ReflectionClassConstant(FactBook::class, 'HOLDS_FOR_DAYS'))->getValue().' days', $page);

        $known = array_map(static fn ($one): string => $one->address, StrategyPages::all());
        preg_match_all('/`(\/strategy\/[^`]+)`/', $page, $named);
        self::assertGreaterThan(4, count($named[1]));
        self::assertSame([], array_diff(array_map(static fn (string $one): string => (string) preg_replace('/\{(\w+)\}/', ':$1', $one), $named[1]), $known));
    }

    #[Test]
    public function the_page_on_the_reader_names_every_state_setting_and_limit(): void
    {
        $page = $this->document(self::READER);
        $this->assertEveryFileIsThere(self::READER);

        self::assertSame(1, preg_match('/one of (\w+) states, and none of them says "nothing there": (.+?)\. A page/s', $page, $said));
        $states = array_map(static fn (string $one): string => str_replace(' ', '_', trim((string) preg_replace('/\(.*?\)|\s+/', ' ', $one))), explode(', ', (string) preg_replace('/\s+/', ' ', $said[2])));
        self::assertEqualsCanonicalizing([...array_values((new \ReflectionClass(PageRead::class))->getConstants()), ResearchPage::MOVED], $states);
        self::assertSame('ten', $said[1]);
        self::assertCount(10, $states);

        preg_match_all('/`(RESEARCH_[A-Z_]+)(?:=[^`]*)?`/', $page, $settings);
        preg_match_all("/env\\('(RESEARCH_[A-Z_]+)'/", $this->document('backend/config/premier.php'), $asked);
        self::assertSame([], array_diff($settings[1], $asked[1]));

        self::assertStringContainsString('at most '.config('premier.research.render_requests').' times and for '.config('premier.research.render_seconds').' seconds', $page);
        self::assertStringContainsString('kept for '.config('premier.research.keep_days').' days', $page);
    }

    #[Test]
    public function the_page_on_coverage_has_a_line_for_every_kind_of_source(): void
    {
        $page = $this->document(self::COVERAGE);
        $kinds = array_diff_key((array) trans('strategy_fetch.kinds', locale: 'en'), [SourceKind::UNKNOWN => true]);
        self::assertGreaterThan(12, count($kinds));
        $named = mb_strtolower(implode(', ', self::firstCells($page, 'Kind')));

        foreach ($kinds as $kind => $name) {
            self::assertStringContainsString(mb_strtolower($name), $named, $kind);
        }

        self::assertStringContainsString('unknown kind until a person says', (string) preg_replace('/\s+/', ' ', $page));
    }

    #[Test]
    public function the_browser_has_no_secret_no_volume_no_port_and_no_network_but_the_two_sealed_ones(): void
    {
        [$browser, $gate, $worker] = [$this->service('renderer'), $this->service('gate'), $this->service('worker')];

        self::assertSame(['browser', 'browser-out'], self::networks($browser));
        self::assertSame(['browser-out', 'web'], self::networks($gate));
        self::assertMatchesRegularExpression('/^  browser: \{internal: true\}$/m', $this->document(self::COMPOSE));
        self::assertMatchesRegularExpression('/^  browser-out: \{internal: true\}$/m', $this->document(self::COMPOSE));

        foreach ([$browser, $gate] as $one) {
            self::assertDoesNotMatchRegularExpression('/^    (?:volumes|ports|env_file|secrets|network_mode|privileged):|\*app|PASSWORD|_KEY|TOKEN|SECRET|DB_|REDIS/m', $one);
        }

        // One address goes in, and nothing beside it says who asks. Its only setting is the way to the gate.
        self::assertSame(['RENDERER_GATE'], self::settings($browser));
        self::assertSame(['GATE_UPSTREAM', 'GATE_UPSTREAM_BY_NAME', 'GATE_APPLICATION', 'GATE_NEVER_HOSTS'], self::settings($gate));

        foreach (['read_only: true', 'cap_drop: [ALL]', 'mem_limit: ', 'cpus: ', 'pids_limit: ', 'no-new-privileges:true'] as $bound) {
            self::assertStringContainsString($bound, $browser);
        }

        // Whoever broke out of the browser finds the worker alone, which listens on nothing.
        self::assertContains('browser', self::networks($worker));
        self::assertDoesNotMatchRegularExpression('/^    (?:ports|expose):/m', $worker);

        foreach (['postgres', 'redis', 'php', 'nginx', 'scheduler', 'litellm', 'litellm-db', 'clamav'] as $other) {
            self::assertSame([], array_intersect(['browser', 'browser-out', 'web'], self::networks($this->service($other))), $other);
        }
    }

    /** @return list<string> the first cell of each row of the table that begins with this heading */
    private static function firstCells(string $page, string $heading): array
    {
        self::assertSame(1, preg_match('/^\| '.preg_quote($heading, '/').' \|.*\n\|[-|]+\n((?:\|.*\n)+)/m', $page, $table));

        return array_map(static fn (string $line): string => trim(explode('|', $line)[1]), explode("\n", trim($table[1])));
    }

    private function service(string $name): string
    {
        self::assertSame(1, preg_match('/^  '.preg_quote($name, '/').':.*\n((?:(?:    .*)?\n|  #.*\n)*)/m', $this->document(self::COMPOSE), $block), $name);

        return (string) preg_replace('/^\s*#.*\n/m', '', $block[1]);
    }

    /** @return list<string> */
    private static function networks(string $service): array
    {
        return preg_match('/^    networks: \[(.+)\]$/m', $service, $its) === 1 ? explode(', ', $its[1]) : [];
    }

    /** @return list<string> */
    private static function settings(string $service): array
    {
        self::assertSame(1, preg_match('/^    environment:\n((?:      .*\n)+)/m', $service, $its));
        preg_match_all('/^      (\w+):/m', $its[1], $names);

        return $names[1];
    }
}
