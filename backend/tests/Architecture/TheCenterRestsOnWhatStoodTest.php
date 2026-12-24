<?php

declare(strict_types=1);

namespace Tests\Architecture;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TestsNamedInDocuments;
use Tests\TestCase;

/** Everything the specification wants kept has its place in the map, on what stood before where that could carry it, and every conclusion names the profile it rests on. */
final class TheCenterRestsOnWhatStoodTest extends TestCase
{
    use RefreshDatabase;
    use TestsNamedInDocuments;

    private const MAP = 'docs/v5/ARCHITECTURE_AND_REUSE.md';

    /** What is advised, weighed or decided for a company, and the code that writes it. */
    private const CONCLUDED = [
        'strategy_analyses' => 'Planning/AnalysisDesk',
        'strategy_board_sessions' => 'Board/BoardRoom',
        'strategy_briefs' => 'Office/BriefMaker',
        'strategy_capital_options' => 'Group/OptionDesk',
        'strategy_decision_versions' => 'Board/DecisionDesk',
        'strategy_finds' => 'Discovery/FindsDesk',
        'strategy_incidents' => 'Guard/IncidentBook',
        'strategy_item_matches' => 'Rivals/ItemMatches',
        'strategy_market_entry_versions' => 'Markets/EntryDesk',
        'strategy_market_gaps' => 'Markets/GapDesk',
        'strategy_markets' => 'Markets/MarketBook',
        'strategy_opportunities' => 'Chances/ChanceBook',
        'strategy_opportunity_looks' => 'Chances/FindsChances',
        'strategy_paper_versions' => 'Chances/PaperDesk',
        'strategy_parties' => 'Parties/PartyBook',
        'strategy_plan_versions' => 'Planning/PlanDesk',
        'strategy_presence_advice' => 'Presence/Advice/Adviser',
        'strategy_research_runs' => 'Discovery/ResearchRuns',
        'strategy_rival_responses' => 'Rivals/ResponseDesk',
        'strategy_rivals' => 'Rivals/PeerFit',
        'strategy_scores' => 'Scoring/ScoreDesk',
    ];

    #[Test]
    public function everything_the_specification_wants_kept_has_a_place_that_is_there(): void
    {
        self::assertSame(1, preg_match('/Logical concepts to map into actual architecture: (.+?)\.\s/', $this->document('docs/specifications/MASTER_V5.md'), $said));
        self::assertSame(1, preg_match('/^\| Named in §29 .+?\n\|[-|]+\n(.+?)\n\n/ms', $this->document(self::MAP), $map));
        $rows = array_map(static fn (string $line): array => array_map(trim(...), array_slice(explode('|', $line), 1, 3)), explode("\n", $map[1]));

        self::assertSame(explode('; ', $said[1]), array_column($rows, 0));
        $there = Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false);

        foreach ($rows as [$what, $new, $stood]) {
            preg_match_all('/`(\w+)`/', $new, $its);
            preg_match_all('/`(\w+)`/', $stood, $before);
            self::assertNotEmpty($its[1], $what);
            self::assertSame([], array_diff([...$its[1], ...$before[1]], $there), $what);
            self::assertSame([], preg_grep('/^(?:strategy|research)_/', $before[1]), $what.' stands on what came with it');
        }
    }

    #[Test]
    public function what_is_advised_weighed_or_decided_names_the_version_of_the_profile(): void
    {
        $with = array_filter(Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false), static fn (string $table): bool => Schema::hasColumn($table, 'profile_version_id'));
        self::assertEqualsCanonicalizing(array_keys(self::CONCLUDED), array_values($with));

        foreach (self::CONCLUDED as $table => $by) {
            self::assertStringContainsString("'profile_version_id' => ", $this->document("backend/app/Domain/Strategy/{$by}.php"), $table);
        }
    }
}
