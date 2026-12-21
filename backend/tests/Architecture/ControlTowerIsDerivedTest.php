<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Legal\ControlTower;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;
use Tests\TestCase;

/**
 * No compliance figure is stored, and this is what holds that.
 *
 * The companion to `CoverageIsDerivedTest`, one layer up. That test holds who may write
 * `jurisdictions.coverage_status`, because a jurisdiction marked "active" with no rules behind it
 * promises law it does not have. This one holds that §4's figures are not written down at all.
 *
 * ## Why storing one would be worse than it looks
 *
 * A compliance score is a function of things that move constantly: the nightly evaluation re-dates
 * obligations and reopens them for a new period, a reviewer records evidence and marks one compliant,
 * a fetcher notices an authority has amended a source, a pack is published for a country that had
 * none. A number written to a row on Tuesday keeps saying what was true on Tuesday — and unlike a
 * stale list, which looks stale, a stale score looks exactly like a fresh one. The reader has no way
 * to tell, and §4's whole subject is figures a reader is entitled to trust.
 *
 * Worse in one specific direction: the score that goes stale in the reassuring direction is the one
 * nobody reports. An owner whose screen says 94% while three filings have fallen overdue since the
 * figure was computed has been told the opposite of what they needed to know.
 *
 * ## What is actually checked
 *
 * Two things, because either alone is easy to satisfy and useless.
 *
 * - **No table carries a column that looks like a stored legal score.** Read from
 *   `information_schema` against the live schema, so a migration adding one fails here rather than
 *   at the moment somebody wonders why two screens disagree.
 * - **Nothing under `app/` assigns such a column**, which catches a score stored in an existing
 *   `jsonb` blob — `applicability_reason`, a settings payload, a cache entry — where no column name
 *   would ever appear in the schema.
 *
 * Caching is a related decision and is deliberately *not* forbidden here: a cache that expires is a
 * different thing from a column that does not, and `ControlTower`'s docblock records why it is not
 * cached today. If that changes, this test is still the right place to say what the limit is.
 */
final class ControlTowerIsDerivedTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Names a stored legal figure would plausibly be given.
     *
     * Matched as substrings against every column in the database. Deliberately broad: the cost of a
     * false positive is one conversation about whether the column is really derived, and the cost of
     * a false negative is a figure nobody recomputes.
     *
     * @var list<string>
     */
    private const SCORE_LIKE = [
        'compliance_score',
        'compliance_percent',
        'compliance_rate',
        'legal_health',
        'legal_score',
        'audit_readiness',
        'readiness_score',
        'risk_score',
        'penalty_exposure',
        'compliance_percentage',
    ];

    /** The one file that may name these, because it computes them and returns them. */
    private const THE_ONE_PLACE = 'Domain/Legal/ControlTower.php';

    /**
     * Verbs that write. `ControlTower` may contain none of them.
     *
     * Checked rather than assumed, because excusing a file from the line scan and then trusting it is
     * how an allowlist becomes a hole. The tower reads and divides; the moment it saves anything it
     * has become the stored-score problem with extra steps.
     *
     * @var list<string>
     */
    private const WRITES = ['->save(', '->update(', '->create(', '->insert(', '->forceFill(', '->delete(', '->upsert('];

    #[Test]
    public function the_one_place_that_names_these_figures_writes_nothing(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2).'/app/'.self::THE_ONE_PLACE);

        self::assertNotSame('', $source, 'ControlTower is missing, so the exclusion above excuses nothing.');

        foreach (self::WRITES as $verb) {
            self::assertStringNotContainsString(
                $verb,
                $source,
                "ControlTower contains `{$verb}`. It is excused from the assignment scan because it "
                    .'only returns these figures; a write in it makes that excuse false.',
            );
        }
    }

    #[Test]
    public function no_table_stores_a_legal_compliance_figure(): void
    {
        $columns = DB::select(<<<'SQL'
            select table_name, column_name
            from information_schema.columns
            where table_schema = 'public'
            order by table_name, column_name
        SQL);

        $found = [];

        foreach ($columns as $column) {
            foreach (self::SCORE_LIKE as $needle) {
                if (str_contains((string) $column->column_name, $needle)) {
                    $found[] = $column->table_name.'.'.$column->column_name;
                }
            }
        }

        self::assertSame([], $found, 'These columns store a figure §4 requires be derived at read '
            .'time: '.implode(', ', $found).'. A stored compliance figure goes stale silently, and it '
            .'goes stale in the reassuring direction. Compute it in `ControlTower` instead.');
    }

    #[Test]
    public function nothing_in_the_codebase_assigns_one(): void
    {
        $offenders = [];

        foreach ($this->phpFiles() as $file) {
            $source = (string) file_get_contents($file->getPathname());
            $relative = str_replace(dirname(__DIR__, 2).'/app/', '', $file->getPathname());

            // `ControlTower` names every one of these as a key of the array it *returns*, which is
            // the opposite of storing them. It is excused from the line scan and held to a stricter
            // rule instead, below: it must contain no write at all.
            if ($relative === self::THE_ONE_PLACE) {
                continue;
            }

            foreach (explode("\n", $source) as $number => $line) {
                foreach (self::SCORE_LIKE as $needle) {
                    // The shape every write in this codebase is spelled in, whether through
                    // `forceFill`, `update`, `create` or `insert`. Reading one, or naming it in a
                    // response, cannot store it.
                    if (str_contains($line, "'".$needle."' =>")) {
                        $offenders[] = $relative.':'.($number + 1);
                    }
                }
            }
        }

        self::assertSame([], $offenders, 'These lines assign a legal compliance figure: '
            .implode(', ', $offenders).'. Even into a jsonb payload, that is a figure that will be '
            .'read back later as though it were current.');
    }

    /** The figures exist and are not an empty list this test could pass against. */
    #[Test]
    public function the_tower_still_publishes_the_figures_this_test_is_about(): void
    {
        $figures = app(ControlTower::class)->figures();

        self::assertArrayHasKey('compliance_score', $figures['figures']);
        self::assertArrayHasKey('coverage', $figures['figures']);
        self::assertArrayHasKey('obligations_in_breach', $figures['figures']);
        self::assertGreaterThanOrEqual(20, count($figures['figures']));

        // And the class has no state of its own that a figure could be cached in.
        $properties = (new ReflectionClass(ControlTower::class))->getProperties();

        foreach ($properties as $property) {
            self::assertTrue(
                $property->isReadOnly(),
                "ControlTower::\${$property->getName()} is writable, so a figure could be memoised "
                    .'onto it and then served after the data moved.',
            );
        }
    }

    /** @return list<SplFileInfo> */
    private function phpFiles(): array
    {
        $files = [];

        /** @var iterable<SplFileInfo> $iterator */
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/app', RecursiveDirectoryIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file;
            }
        }

        return $files;
    }
}
