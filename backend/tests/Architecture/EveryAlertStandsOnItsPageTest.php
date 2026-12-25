<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Notifications\NotificationTypes;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TestsNamedInDocuments;
use Tests\TestCase;

/** The page on alerts names every kind there is, with the right it takes and whether it can be silenced. */
final class EveryAlertStandsOnItsPageTest extends TestCase
{
    use TestsNamedInDocuments;

    #[Test]
    public function every_kind_is_named_with_the_right_it_takes_and_whether_it_can_be_silenced(): void
    {
        $page = $this->document('docs/NOTIFICATIONS.md');
        $table = explode("\n## 3. ", explode("\n## 2. The types", $page)[1])[0];
        preg_match_all('/^\| `([a-z_]+)` \| [^|]+ \| ([^|]+) \| (\*\*no\*\*|yes) \|$/m', $table, $rows, PREG_SET_ORDER);
        $told = array_combine(array_column($rows, 1), array_map(static fn (array $row): array => ['right' => $row[2], 'mayBeSilenced' => $row[3] === 'yes'], $rows));
        $kinds = NotificationTypes::catalogue();

        self::assertSame([], array_diff(array_keys($kinds), array_keys($told)), 'Kinds of alerts the page does not name.');
        self::assertSame([], array_diff(array_keys($told), array_keys($kinds)), 'Kinds the page names and nothing raises.');

        foreach ($kinds as $kind => $what) {
            self::assertSame($what['configurable'], $told[$kind]['mayBeSilenced'], $kind);

            if (is_string($what['permission'] ?? null)) {
                self::assertStringContainsString('`'.$what['permission'].'`', $told[$kind]['right'], $kind);
            }
        }
    }
}
