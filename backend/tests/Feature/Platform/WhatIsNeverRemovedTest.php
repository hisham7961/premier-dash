<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Domain\Research\BoundedAllowance;
use App\Domain\Research\Observations;
use App\Domain\Research\PageReader;
use App\Domain\Research\PageRequest;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Models\ResearchVisit;
use App\Models\StrategyProfileVersion;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventedWeb;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/**
 * The nights of three years, over what the strategic center stands on.
 *
 * Every command of the schedule that takes something away is run, and every table of the center and of the
 * research is compared, so one that comes later is held to the same.
 */
final class WhatIsNeverRemovedTest extends TestCase
{
    use InventedWeb;
    use RefreshDatabase;
    use StrategyWorld;

    /** What leaves in its time: a table, or a column of one that is emptied. docs/v5/UPGRADE.md says when. */
    private const LEAVES = ['research_visits' => null, 'research_page_versions' => ['wording', 'links'], 'research_hosts' => ['updated_at'], 'research_pages' => ['updated_at']];

    #[Test]
    public function only_the_words_of_a_page_and_the_list_of_visits_leave_and_every_fact_and_conclusion_stays(): void
    {
        $this->openTheStrategy();
        $this->web(['shop.example.test/lamp' => ['body' => '<html lang="en"><title>Lamp</title><main><h1>Lamp</h1><p>A lamp for the desk, made of brass, with a cable.</p></main>'
            .'<script type="application/ld+json">{"@context":"https://schema.org","@type":"Product","name":"Lamp","offers":{"@type":"Offer","price":"12.50","priceCurrency":"KWD"}}</script></html>']]);
        $version = app(PageReader::class)->read(new PageRequest('https://shop.example.test/lamp', 'comparison', 0, false), BoundedAllowance::forPages(5, 0))->version;
        $seen = array_values(array_filter(app(Observations::class)->of($version), static fn ($one): bool => $one->kind === 'price'))[0];

        $this->unattended($this->ours, function () use ($seen): void {
            StrategyProfileVersion::make($this->ours, [], $this->owner);
            app(EvidenceDesk::class)->keep($this->ours, EvidenceDraft::ofObservation($seen));
        });

        $before = $this->kept();
        $this->assertGreaterThan(0, count($before['strategy_evidence']));
        $this->assertStringContainsString('12.5', (string) json_encode($before['research_observations']));
        $this->assertNotSame(0, ResearchVisit::query()->count());
        $this->travel(3)->years();
        $run = 0;

        foreach (app(Schedule::class)->events() as $event) {
            if (preg_match('/^(?:Delete|Remove|Let go|Erase)/', (string) $event->description) === 1 && preg_match('/artisan\'?\s+(.+)$/', (string) $event->command, $command) === 1) {
                $this->artisan($command[1])->assertSuccessful();
                $run++;
            }
        }

        $this->assertGreaterThan(4, $run);
        $this->assertSame($before, $this->kept());
        $this->assertSame(0, ResearchVisit::query()->count());
        $this->assertNull($version->refresh()->wording);
        $this->assertSame(64, strlen($version->wording_digest));
        $this->assertNotSame('', $seen->excerpt);
    }

    /** @return array<string, list<mixed>> */
    private function kept(): array
    {
        $kept = [];

        foreach (array_column(DB::select("select table_name from information_schema.tables where table_schema = current_schema() and table_type = 'BASE TABLE' and table_name ~ '^(strategy|research)_' order by 1"), 'table_name') as $table) {
            if (! array_key_exists($table, self::LEAVES) || self::LEAVES[$table] !== null) {
                $kept[$table] = DB::table($table)->selectRaw("to_jsonb({$table}) as said")->pluck('said')->sort()->values()
                    ->map(static fn (string $said): array => array_diff_key(json_decode($said, true), array_flip(self::LEAVES[$table] ?? [])))->all();
            }
        }

        return $kept;
    }
}
