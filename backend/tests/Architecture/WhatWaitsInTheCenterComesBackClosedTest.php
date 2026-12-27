<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Legal\Restore\EntityRestore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    /** The states of work that was asked for or begun, and that a turn may take up. */
    private const UNFINISHED = '(waiting|waits_for_a_yes|at_work|running|asked|sitting)';

    /** @var array<string, string> */
    private const NOTHING_TAKES_IT_UP = [
        'strategy_searches' => 'a question of a search or of a look at something watched, asked by nobody but those',
        'strategy_research_steps' => 'a step of a search, which comes back stopped',
        'strategy_guard_runs' => 'taken up only on the day it was begun, and does what its guardian does on its own days',
        'strategy_forecasts' => 'waits for the day it is held against what came, which asks nobody and nothing outside',
        'strategy_capital_options' => 'waits for a person who weighs it',
        'strategy_group_views' => 'companies working together, which people carry out',
        'connect_deliveries' => 'word a system sent, read only where the connectivity center of the company is on, and that comes back off',
        'connect_hosts' => 'an address on a list that a second person reads, and nothing is asked of it before',
        'connect_runs' => 'a reading that goes on only where the connectivity center of the company is on, and that comes back off',
        'connect_storages' => 'an address of files on a list that a person reads, and nothing is asked of it before',
        'enterprise_experiments' => 'an experiment people carry out elsewhere and end here by hand',
        'enterprise_improvement_overlaps' => 'a question to whoever leads two improvements, whether they are one gain',
        'enterprise_process_looks' => 'worked out anew from the records whenever somebody opens the page',
        'fabric_event_turns' => 'news inside the platform, told to its own readers and to nobody outside',
        'fabric_promotions' => 'what a source told of a promotion of its own',
        'fabric_refunds' => 'what a source told of a refund of its own',
        'fabric_returns' => 'what a source told of a return of its own',
        'fabric_supplies' => 'what a source told of a purchase of its own',
        'work_turns' => 'says that a piece of work was done, and the adviser asks for the piece itself',
    ];

    /** What says until when somebody may do something, or whether something works by itself. */
    private const LETS_OR_WORKS = '^(revoked_at|expires_at|enabled|is_enabled|is_on|until|closes_at)$';

    /** @var array<string, string> */
    private const LETS_NOBODY = [
        'connect_stops' => 'holds the reading of an account back and lets nobody do anything: one that was ended since the backup stands again until somebody ends it',
        'connect_streams' => 'is read only where the connectivity center of the company is on, and that comes back off',
        'adviser_assignments' => 'opens a record only under the engagement it was given in, which comes back ended',
        'enterprise_price_rules' => 'says until when a price is meant as it is: whoever reads the audit is told so, and nobody may do anything by it',
        'legal_entity_module_decisions' => 'what was decided on which day about the parts of the legal center a company uses',
        'legal_entity_module_switches' => 'which parts of the legal center a company uses: a page, and no permission to open it',
        'legal_research_preferences' => 'without a row law is looked for as well, and what may be paid is in the budgets, which come back ended',
        'strategy_guardians' => 'watches only where the strategic center of the company is on, and that comes back off',
    ];

    /** The legal center and the books are held to it as the strategic center is. */
    #[Test]
    public function every_record_that_lets_somebody_or_works_by_itself_says_how_it_comes_back(): void
    {
        $lets = array_column(DB::select(<<<'SQL'
            select distinct c.table_name as name from information_schema.columns c
            where c.table_schema = 'public' and c.column_name ~ ? and c.table_name in (select table_name from information_schema.columns where table_schema = 'public' and column_name = 'legal_entity_id') order by 1
            SQL, [self::LETS_OR_WORKS]), 'name');
        $named = array_map(static fn (string $said): string => (string) strstr($said, ':', true), array_keys(EntityRestore::COMES_BACK_CLOSED));

        self::assertContains('user_entity_permissions', $lets);
        self::assertSame([], array_values(array_diff($lets, $named, array_keys(self::LETS_NOBODY))), 'These let somebody do something or work by themselves, and nothing in '.EntityRestore::class.' says how they come back.');
        self::assertSame([], array_values(array_diff(array_keys(self::LETS_NOBODY), $lets)), 'These are excused and let nobody do anything any more.');
    }

    #[Test]
    public function every_record_of_the_center_with_unfinished_work_says_how_it_comes_back(): void
    {
        $unfinished = array_column(DB::select(<<<'SQL'
            select distinct conrelid::regclass::text as name from pg_constraint
            where contype = 'c' and conrelid::regclass::text ~ '^(strategy|research|work|enterprise|connect|fabric|budget)_' and pg_get_constraintdef(oid) ~ ('\m(state|stage|status)\M.*''' || ? || '''') order by 1
            SQL, [self::UNFINISHED]), 'name');
        $named = array_map(static fn (string $said): string => (string) strstr($said, ':', true), array_keys(EntityRestore::COMES_BACK_CLOSED));

        self::assertContains('strategy_officer_steps', $unfinished);
        self::assertSame([], array_values(array_diff($unfinished, $named, array_keys(self::NOTHING_TAKES_IT_UP))), 'These hold work that is not finished, and nothing in '.EntityRestore::class.' says how it comes back.');
        self::assertSame([], array_values(array_diff(array_keys(self::NOTHING_TAKES_IT_UP), $unfinished)), 'These are excused and hold no unfinished work any more.');
    }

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
            static fn (string $table): bool => preg_match('/^(strategy|research|enterprise|connect|fabric|budget)_/', $table) === 1 && Schema::hasColumn($table, 'approval_id'),
        ));

        self::assertGreaterThan(8, count($waits));
        self::assertSame([], array_values(array_diff($waits, $named, array_keys(self::NEVER_WAITS))), 'These wait for an approval, and nothing in '.EntityRestore::class.' says how they come back.');
        self::assertSame([], array_values(array_diff(array_keys(self::NEVER_WAITS), $waits)), 'These are excused and wait for nothing any more.');
    }
}
