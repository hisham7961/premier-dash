<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Guard;

use App\Models\StrategyGuardRun;
use App\Models\StrategyIncident;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GuardedCompany;
use Tests\TestCase;

/** The look of the guardians from the turn that is due to the incident that comes of it. */
final class GuardiansLookTest extends TestCase
{
    use GuardedCompany;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->guardFrom();
    }

    #[Test]
    public function sales_that_fall_become_one_incident_with_what_speaks_for_it_and_ways_to_go_on(): void
    {
        $this->salesThatFall();
        $turn = $this->look();

        $this->assertSame('done', $turn->came_to['state'], (string) json_encode($turn->came_to));
        if (getenv('SHOW')) {
            file_put_contents('/tmp/claude-0/s/917611822860/scratchpad/guard/o.json', json_encode($this->unattended($this->ours, fn () => ['turn' => $turn->came_to, 'runs' => StrategyGuardRun::query()->get()->map(fn ($r) => [$r->guardian, $r->state, $r->counts, array_map(fn ($c) => [$c['question'], $c['state'], $c['why']['en'] ?? $c['why']], $r->checks)]), 'inc' => StrategyIncident::query()->with('remedies', 'steps')->get()]), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        }
        $found = $this->incident('sales_fall');
        $this->assertNotNull($found, json_encode($this->checks('revenue')));
        $this->assertSame(['open', 'revenue'], [$found->state, $found->guardian]);
        $this->assertNotSame([], $found->diagnosis);
        $this->unattended($this->ours, function () use ($found): void {
            $this->assertGreaterThan(2, $found->remedies()->count());
            $this->assertSame('do_nothing', $found->remedies()->orderByDesc('rank')->value('way'));
        });
        $this->assertNull($this->look(), 'What was looked at is not due again.');
    }

    /** 1000, 900, 800, 700 by month, and one order more in each month than the month after. */
    private function salesThatFall(): void
    {
        foreach (['2026-03' => 1000, '2026-04' => 900, '2026-05' => 800, '2026-06' => 700] as $month => $sum) {
            for ($order = 0; $order < $sum / 100; $order++) {
                $this->sold(sprintf('%s-%02d', $month, 6 + 2 * $order), '100.000');
            }
        }
    }
}
