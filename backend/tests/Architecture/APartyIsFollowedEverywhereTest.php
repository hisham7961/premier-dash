<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Strategy\Parties\KeepsRowsOfAParty;
use App\Models\Concerns\GoesIntoAnother;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Two parties of the book of everybody outside may turn out to be one. Whoever adds a table that names a party has to
 * say what becomes of its rows then: a part tagged {@see KeepsRowsOfAParty} answers for the column, or it stands here
 * with the reason why nothing has to follow.
 */
final class APartyIsFollowedEverywhereTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, string> */
    private const NOTHING_FOLLOWS = [
        'strategy_parties.merged_into_id' => 'it is what says that two became one, and a chain of them is followed when it is read',
        'strategy_party_roles.strategy_party_id' => 'what a party is to the company is carried over by the book itself, in the act of joining',
    ];

    #[Test]
    public function every_column_that_names_a_party_is_answered_for_by_one_part_or_needs_none(): void
    {
        $there = [];

        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            foreach (Schema::getForeignKeys($table) as $key) {
                if ($key['foreign_table'] === 'strategy_parties') {
                    $there[] = $table.'.'.array_values(array_diff($key['columns'], ['legal_entity_id']))[0];
                }
            }
        }

        $answered = [];

        foreach (app()->tagged(KeepsRowsOfAParty::class) as $part) {
            $answered = [...$answered, ...$part::answersFor()];
        }

        $this->assertGreaterThan(15, count($there), 'The keys are read from the database, and there are more than these.');
        $this->assertSame([], array_values(array_diff_assoc($answered, array_unique($answered))), 'Two parts answer for one column, and would both move its rows.');
        $this->assertSame([], array_intersect($answered, array_keys(self::NOTHING_FOLLOWS)));
        $this->assertEqualsCanonicalizing($there, [...$answered, ...array_keys(self::NOTHING_FOLLOWS)], 'A column names a party and nobody says what becomes of its rows when two parties become one, or a column that is not there is answered for.');
    }

    /** A row that went into another has to be left out wherever rows are counted, so its model says so. */
    #[Test]
    public function every_table_whose_rows_go_into_one_another_leaves_out_those_that_went(): void
    {
        $tables = array_values(array_filter(Schema::getTableListing(schemaQualified: false), static fn (string $table): bool => str_starts_with($table, 'strategy_') && Schema::hasColumn($table, 'joined_into_id')));
        $models = [];

        foreach (glob(app_path('Models/Strategy*.php')) ?: [] as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');
            in_array(GoesIntoAnother::class, class_uses_recursive($class), true) && $models[] = (new $class)->getTable();
        }

        $this->assertNotSame([], $tables);
        $this->assertEqualsCanonicalizing($tables, $models);
    }
}
