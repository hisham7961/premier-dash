<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WhatADocumentNames;
use Tests\TestCase;

/** What the documents of the connectivity and operational intelligence center name is there, and every requirement stands in one row. */
final class DocumentsOfV7Test extends TestCase
{
    use WhatADocumentNames;

    private const AREAS = ['Domain/Connect/', 'Domain/Enterprise/', 'Domain/Fabric/'];

    private const DOCUMENTS = '../docs/v7/';

    /** The states of paragraph 17.1, in its words. */
    private const STATES = 'NOT_STARTED|PARTIAL|IMPLEMENTED|TESTED|VERIFIED|EXTERNAL_BLOCKED';

    /** Those that name only what stands. The design and the briefs name what is to come, and are added here when it is there. */
    private const NAMES_WHAT_STANDS = ['READINESS_BEFORE_V7', 'IMPLEMENTATION_TRACKER', 'RESUME_HERE', 'OWNER_DECISIONS', 'SECURITY_AND_PRIVACY', 'RUNBOOKS', 'PERFORMANCE_AND_MIGRATION', 'TEST_FAMILIES', 'ARCHITECTURE_AND_REUSE', 'WORKFORCE_AND_AUTONOMY', 'TEST_EVIDENCE', 'INDEPENDENT_REVIEW'];

    /** @return array<string, array{string}> */
    public static function documents(): array
    {
        $data = array_map(static fn (string $path): string => 'data/'.basename($path, '.md'), glob(__DIR__.'/../../../docs/v7/data/*.md') ?: []);

        // Contracts for what is built, held to the code by tests of their own.
        $all = array_diff([...self::NAMES_WHAT_STANDS, ...$data], ['data/DATASETS', 'data/MANIFEST']);

        return array_combine($all, array_map(static fn (string $one): array => [$one], $all));
    }

    #[Test]
    #[DataProvider('documents')]
    public function what_a_document_of_the_center_names_is_there(string $name): void
    {
        preg_match_all('/`([^`\n]+)`/', self::read("docs/v7/{$name}.md"), $named);
        self::assertNotSame([], $named[1]);
        self::assertSame([], array_values(array_filter(array_unique($named[1]), fn (string $one): bool => ! $this->isThere($one))), $name);
    }

    #[Test]
    public function every_requirement_has_one_row_and_what_was_asked_for_stands_beside_it(): void
    {
        preg_match_all('/^([A-Z][A-Za-z0-9.-]*) \| /m', self::read('tools/v7/requirements.txt'), $asked);
        preg_match_all('/^\| ([A-Z][A-Za-z0-9.-]*) \| .* \| (?:'.self::STATES.') \|/m', self::read('docs/v7/REQUIREMENT_COMPLETION_MATRIX.md'), $rows);
        self::assertGreaterThan(450, count($asked[1]));
        self::assertSame(array_unique($asked[1]), $asked[1], 'a requirement stands twice');
        self::assertEqualsCanonicalizing($asked[1], $rows[1]);

        // The specification to the byte as it was handed over, with all its paragraphs, and the owner's words.
        self::assertSame('465f72870ba94733dd4709bd7531d36880ea103aa634baf47841c5a31ba50278', hash_file('sha256', base_path('../docs/specifications/MASTER_V7.md')));
        preg_match_all('/^## (\d+)\. /m', self::read('docs/specifications/MASTER_V7.md'), $paragraphs);
        self::assertSame(range(0, 20), array_map(intval(...), array_values(array_unique($paragraphs[1]))));
        self::assertStringContainsString('PREMIER DASH V7', self::read('docs/v7/OWNER_DIRECTIVE.md'));
        self::assertMatchesRegularExpression('/^## \d+\. V7, .*$[\s\S]*MASTER_V7\.md[\s\S]*OWNER_DIRECTIVE\.md/m', self::read('docs/IMPLEMENTATION_TRACKER.md'));
    }

    /** Whoever goes on finds a brief for every piece that has rows. */
    #[Test]
    public function every_piece_with_rows_has_a_brief(): void
    {
        preg_match_all('/^[A-Z][A-Za-z0-9.-]* \| ([a-z]+) \| /m', self::read('tools/v7/requirements.txt'), $pieces);

        foreach (array_diff(array_unique($pieces[1]), ['lead']) as $piece) {
            self::assertFileExists(base_path("../docs/v7/handoff/briefs/{$piece}.md"));
        }
    }

    /** What a connector tells, asks for and is proven by is written out of its manifest, and nobody edited it to say more. */
    #[Test]
    public function the_page_about_the_connectors_is_the_one_their_manifests_write(): void
    {
        $this->artisan('premier:connectors-doc --check')->assertSuccessful();
    }

    /**
     * What section 18 asks of the last report, and one of the four classes of section 19. How much is done, on which commit it
     * was tried and in which run are those on record.
     */
    #[Test]
    public function the_report_to_the_owner_answers_what_was_asked_and_tells_the_figures_on_record(): void
    {
        $report = self::read('docs/v7/FINAL_OWNER_REPORT_AR.md');
        self::assertDoesNotMatchRegularExpression('/\{[A-Z0-9]+\}/', $report, 'a place waits to be filled in');
        self::assertStringContainsString('`CONDITIONAL GO — CODE / FIXTURE ACCEPTANCE ONLY`', explode("\n## 1. ", $report)[0]);

        foreach (range(1, 18) as $part) {
            self::assertGreaterThan(30, count((array) preg_split('/\s+/', self::partOf($report, $part), flags: PREG_SPLIT_NO_EMPTY)), "part {$part}");
        }

        foreach (range(1, 11) as $decision) {
            self::assertStringContainsString(sprintf('D%02d', $decision), self::partOf($report, 4));
        }

        $states = array_count_values(array_column(json_decode(self::read('tools/v7/delivered.json'), true, 512, JSON_THROW_ON_ERROR), 'state'));
        self::assertSame(1, preg_match('/(\d+) متطلبًا من (\d+) مكتمل ومختبَر\. الباقي (\d+): (\d+) [^،]+، و(\d+) /u', self::partOf($report, 1), $told));
        self::assertSame([$states['TESTED'], preg_match_all('/^[A-Z][A-Za-z0-9.-]* \| /m', self::read('tools/v7/requirements.txt')), $states['PARTIAL'] + $states['EXTERNAL_BLOCKED'], $states['PARTIAL'], $states['EXTERNAL_BLOCKED']], array_map(intval(...), array_slice($told, 1)));

        // The questions to the owner are those that are open.
        preg_match_all('/^\| (\d+) \| /m', self::read('docs/v7/OWNER_DECISIONS.md'), $open);
        preg_match_all('/^\| (\d+) \| /m', self::partOf($report, 15), $asked);
        self::assertSame($open[1], $asked[1]);

        $results = explode('### 13.4', explode('### 13.3', self::read('docs/IMPLEMENTATION_TRACKER.md'))[1])[0];

        foreach (['/`([0-9a-f]{8,40})`/', '/\b(\d{11})\b/'] as $pattern) {
            self::assertSame(1, preg_match($pattern, explode("\n## 1. ", $report)[0], $named), $pattern);
            self::assertStringContainsString($named[1], $results);
        }
    }

    /** No document points at a picture that is not there, and none lies there that nobody sees. */
    #[Test]
    public function every_picture_a_document_shows_is_there_and_is_shown(): void
    {
        preg_match_all('/!\[[^\]\n]+\]\((pictures\/[\w.-]+)\)/', self::read('docs/v7/USER_GUIDE.md'), $shown);
        $there = array_map(static fn (string $path): string => 'pictures/'.basename($path), glob(base_path('../docs/v7/pictures/*')) ?: []);
        self::assertNotSame([], $there);
        self::assertEqualsCanonicalizing($there, array_values(array_unique($shown[1])));
    }

    #[Test]
    public function what_is_not_there_is_found(): void
    {
        foreach (['NoSuchClass', 'Fabric\Contracts\Row::noSuchThing()', 'docs/no-such.md', 'premier:no-such', '/enterprise/no-such'] as $one) {
            self::assertFalse($this->isThere($one), $one);
        }
    }

    private static function partOf(string $report, int $part): string
    {
        self::assertSame(1, preg_match("/^## {$part}\\. [^\n]+\n(.*?)(?=^## |\\z)/msu", $report, $found), "there is no part {$part}");

        return $found[1];
    }

    private static function read(string $path): string
    {
        return (string) file_get_contents(base_path('../'.$path));
    }
}
