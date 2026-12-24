<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Legal\Restore\EntityRestore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A request that comes back from an old copy comes back withdrawn. Whoever adds a record of the strategic center that
 * waits for one has to say how it comes back, or it would wait for an answer nobody can give.
 */
final class WhatWaitsInTheCenterComesBackClosedTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, string> */
    private const NEVER_WAITS = [
        'strategy_guardian_versions' => 'a version is written with the yes that made it, the proposal is what waits',
        'strategy_score_models' => 'weights are written with the yes that made them, the proposal is what waits',
    ];

    #[Test]
    public function every_record_of_the_center_that_waits_for_an_approval_says_how_it_comes_back(): void
    {
        $named = [];

        foreach (EntityRestore::COMES_BACK_CLOSED as $said => $statement) {
            $table = strstr($said, ':', true);
            self::assertStringContainsString("update restoring_{$table} ", $statement, "The line '{$said}' closes another table.");
            $named[] = $table;
        }

        $waits = array_values(array_filter(
            Schema::getTableListing(schemaQualified: false),
            static fn (string $table): bool => preg_match('/^(strategy|research)_/', $table) === 1 && Schema::hasColumn($table, 'approval_id'),
        ));

        self::assertGreaterThan(8, count($waits));
        self::assertSame([], array_values(array_diff($waits, $named, array_keys(self::NEVER_WAITS))), 'These wait for an approval, and nothing in '.EntityRestore::class.' says how they come back.');
        self::assertSame([], array_values(array_diff(array_keys(self::NEVER_WAITS), $waits)), 'These are excused and wait for nothing any more.');
    }
}
