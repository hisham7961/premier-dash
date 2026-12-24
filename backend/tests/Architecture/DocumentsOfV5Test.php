<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TestsNamedInDocuments;
use Tests\TestCase;

/** What the specification of V5 and the owner's order ask to be written down is there, and goes on being kept. */
final class DocumentsOfV5Test extends TestCase
{
    use TestsNamedInDocuments;

    private const SPECIFICATION = 'docs/specifications/MASTER_V5.md';

    private const DIRECTIVE = 'docs/v5/OWNER_DIRECTIVE.md';

    /** Fewer words than this are a heading and a promise. */
    private const LEAST_WORDS = 200;

    #[Test]
    public function every_document_they_ask_for_is_there_and_says_something(): void
    {
        preg_match_all('#\bdocs/[\w./-]+\.md\b#', $this->document(self::SPECIFICATION).$this->document(self::DIRECTIVE), $named);
        $named = array_unique($named[0]);
        self::assertGreaterThan(15, count($named));

        foreach ($named as $path) {
            self::assertGreaterThan(self::LEAST_WORDS, count((array) preg_split('/\s+/', $this->document($path), flags: PREG_SPLIT_NO_EMPTY)), $path);
        }
    }

    #[Test]
    public function both_trackers_say_where_every_milestone_stands(): void
    {
        preg_match_all('/^- \*\*(M\d+) /m', $this->document(self::SPECIFICATION), $milestones);
        self::assertSame(array_map(static fn (int $nth): string => 'M'.$nth, range(0, 10)), $milestones[1]);
        $ofTheProject = explode('## 11. V5', $this->document('docs/IMPLEMENTATION_TRACKER.md'))[1] ?? '';
        $ofThePieces = $this->document('docs/v5/IMPLEMENTATION_TRACKER.md');

        foreach ($milestones[1] as $milestone) {
            self::assertSame(2, preg_match_all("/^\\| {$milestone}[ ,|]/m", explode('### 11.3', $ofTheProject)[0]), "{$milestone}: what it brought, and its gate");
            self::assertSame(1, preg_match("/^\\| {$milestone} /m", $ofThePieces), $milestone);
        }
    }

    #[Test]
    public function whoever_goes_on_finds_every_file_they_are_sent_to(): void
    {
        $this->assertEveryFileIsThere('docs/v5/RESUME_HERE.md');
    }

    /** The gates of the milestones name folders and classes of tests. A folder that moved would make a gate that tries nothing. */
    #[Test]
    public function every_gate_names_tests_that_are_there(): void
    {
        $gates = explode('### 11.3', explode('### 11.2', $this->document('docs/IMPLEMENTATION_TRACKER.md'))[1])[0];
        preg_match_all('#\b((?:Feature|Architecture|Unit)/[\w/]+(?:\.php)?)#', $gates, $named);
        self::assertGreaterThan(20, count($named[1]));

        foreach (array_unique($named[1]) as $path) {
            self::assertFileExists(base_path('tests/'.$path));
        }
    }
}
