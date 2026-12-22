<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Models\LegalRisk;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Whoever approved, recorded or withdrew something is still named after their account is closed.
 *
 * An account is closed by being left out of every query, and a relation is a query: without saying
 * otherwise, the page about a decision reads as though nobody had taken it.
 */
final class ClosedAccountsKeepTheirNamesTest extends TestCase
{
    /** Where a closed account has to read as nobody. */
    private const NOBODY_WHEN_CLOSED = [
        'LegalSource::readerNamer' => 'Whoever is named to read a source is so on the word of somebody who still works here.',
    ];

    #[Test]
    public function whoever_did_something_is_named_after_they_have_left(): void
    {
        $acts = 0;
        $lost = [];

        foreach (glob(app_path('Models/{*,Concerns/*}.php'), GLOB_BRACE) ?: [] as $file) {
            preg_match_all('/function (\w+)\(\)[^{]*\{\s*return \$this->belongsTo\(User::class, \'(\w+_by|\w+_by_user_id|actor_id)\'\)(.*?);/s', (string) file_get_contents($file), $relations, PREG_SET_ORDER);

            foreach ($relations as [, $relation, , $rest]) {
                $acts++;
                $name = basename($file, '.php').'::'.$relation;

                if (! str_contains($rest, '->withTrashed()') && ! isset(self::NOBODY_WHEN_CLOSED[$name])) {
                    $lost[] = $name;
                }
            }
        }

        self::assertGreaterThan(120, $acts, 'the relations to people are no longer found');
        self::assertSame([], $lost, 'Add ->withTrashed(), or say in NOBODY_WHEN_CLOSED why a closed account has to read as nobody.');
    }

    #[Test]
    public function the_relation_really_finds_them(): void
    {
        self::assertContains(SoftDeletingScope::class, (new LegalRisk)->closer()->getQuery()->removedScopes());
    }
}
