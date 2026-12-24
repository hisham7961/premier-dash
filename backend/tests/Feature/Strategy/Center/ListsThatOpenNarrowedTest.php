<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Center;

use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Said;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Support\StrategyRecords;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/**
 * A list that opens on what still stands is asked once more, without that, before it says that there is
 * nothing. The web and the phone ask with the filter written here, and tell how many it brings.
 */
final class ListsThatOpenNarrowedTest extends TestCase
{
    use RefreshDatabase;
    use StrategyWorld;

    private const BY = 'whoever decided';

    /** @var array<string, array{0: string, 1: string, 2: array<string, mixed>, 3: array<string, mixed>}> the list, its table, what puts a row out of its opening, and what brings that back */
    private const LISTS = [
        'brands' => ['brands', 'strategy_brands', ['state' => 'archived'], ['state' => 'all']],
        'what is sold' => ['offers', 'strategy_offers', ['state' => 'archived'], ['state' => 'all']],
        'assets' => ['assets', 'strategy_assets', ['state' => 'archived'], ['state' => 'all']],
        'facts' => ['facts', 'strategy_profile_facts', ['state' => 'refused', 'decided_by' => self::BY, 'decided_at' => '2026-12-01 08:00:00'], ['state' => 'all']],
        'competitors' => ['rivals', 'strategy_parties', ['state' => 'excluded', 'decided_by' => self::BY, 'decided_at' => '2026-12-01 08:00:00'], ['state' => 'all']],
        'what may follow at a competitor' => ['rival-outlooks', 'strategy_rival_outlooks', ['state' => 'settled', 'settled_on' => '2026-12-01'], ['state' => 'all']],
        'analyses' => ['analyses', 'strategy_analyses', ['state' => 'ended'], ['state' => 'all']],
        'ways to place capital' => ['capital-options', 'strategy_capital_options', ['state' => 'withdrawn', 'state_because' => 'invented'], ['state' => 'all']],
        'findings of the presence' => ['presence/findings', 'strategy_presence_findings', ['state' => 'cleared', 'cleared_on' => '2026-12-01'], ['state' => 'all']],
        'advice on the presence' => ['presence/advice', 'strategy_presence_advice', ['state' => 'dropped', 'decided_by' => self::BY, 'decided_at' => '2026-12-01 08:00:00', 'because' => 'invented'], ['state' => 'all']],
        'opportunities' => ['opportunities', 'strategy_opportunities', ['stage' => 'abandoned'], ['stage' => 'all']],
        'decisions' => ['decisions', 'strategy_decisions', ['state' => 'closed'], ['state' => 'all']],
        'incidents' => ['guard/incidents', 'strategy_incidents', ['state' => 'closed'], ['state' => 'all']],
        'remedies' => ['guard/remedies', 'strategy_remedies', ['state' => 'dropped', 'weight' => 'material'], ['state' => 'all']],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy();
        // The records bring the turn of the center themselves.
        DB::table('strategy_companies')->where('legal_entity_id', $this->ours->id)->delete();
        StrategyRecords::makeFor($this->ours, $this->owner);
        Sanctum::actingAs($this->owner);
    }

    public function test_every_list_that_opens_narrowed_brings_what_it_hides_when_it_is_asked_as_the_pages_ask(): void
    {
        $sure = Confidence::of(Confidence::HIGH, Said::of('strategy_rivals.fit.named_by_a_person'));
        DB::table('strategy_incidents')->update(['confidence' => json_encode($sure->toKept(), JSON_THROW_ON_ERROR)]);
        $said = [];

        foreach (self::LISTS as $name => [$list, $table, $hides, $brings]) {
            $by = in_array(self::BY, $hides, true) ? ['decided_by' => $this->owner->id] : [];
            DB::table($table)->where('legal_entity_id', $this->ours->id)->update([...$hides, ...$by]);
            $said[$name] = [$this->total($list, []), min(1, $this->total($list, $brings))];
        }

        self::assertSame(array_fill_keys(array_keys(self::LISTS), [0, 1]), $said, 'each has nothing as it opens, and something when it is asked for all');
    }

    /** @param  array<string, mixed>  $asked */
    private function total(string $list, array $asked): int
    {
        return (int) $this->getJson("/api/v1/strategy/companies/{$this->ours->id}/{$list}?".http_build_query($asked))->assertOk()->json('meta.total');
    }
}
