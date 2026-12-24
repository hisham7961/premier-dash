<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Guard;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Guard\WhatTheGuardiansTell;
use App\Models\StrategyIncident;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GuardedCompany;
use Tests\Support\PlansWorld;
use Tests\TestCase;

/** Work of a plan that came out of an incident is told there, and ends nothing: only the guardian finds that it is over. */
final class AnIncidentAndItsPlanTest extends TestCase
{
    use GuardedCompany;
    use PlansWorld;
    use RefreshDatabase;

    private int $plan;

    private StrategyIncident $fall;

    protected function setUp(): void
    {
        parent::setUp();
        $this->guardFrom(permissions: array_values(array_unique([...self::READS_ALL, ...self::SEES])));
        $this->decider = $this->userWith([P::STRATEGY_VIEW, P::STRATEGY_APPROVE, ...self::SEES], [$this->books['ours']->id]);
        $this->weAre();
        $this->salesThatFall();
        $this->look();
        $this->fall = $this->incident('sales_fall');
        $this->plan = $this->inForce();
    }

    #[Test]
    public function an_incident_tells_the_plan_that_came_out_of_it_and_how_far_it_is(): void
    {
        $places = $this->say('GET', 'plan-material?only=places')->assertOk()->assertJsonMissingPath('data.people')->json('data.places');
        $this->assertContains(['plan_id' => $this->plan, 'plan' => 'Grow the shop', 'item' => 'initiative', 'key' => 'campaign', 'name' => 'Run a campaign'], $places);
        $this->hang()->assertCreated()->assertJsonPath('data.links.0.withheld', false);

        $told = $this->whole()['plans'];
        $this->assertSame(['Grow the shop', 'in_force', 'Run a campaign', 'led_to', 'not_begun', '2026-10-31'], [$told[0]['plan'], $told[0]['plan_state']['value'], $told[0]['name'], $told[0]['role'], $told[0]['stands']['value'], $told[0]['stands']['due_on']]);

        $this->step('underway', '2026-07-05');
        $this->assertSame(['underway', '2026-07-05'], [$this->whole()['plans'][0]['stands']['value'], $this->whole()['plans'][0]['stands']['on']]);
    }

    #[Test]
    public function work_that_is_done_does_not_end_an_incident_that_is_still_found(): void
    {
        $this->hang()->assertCreated();
        $this->step('done', '2026-07-05');
        $this->assertSame(['done', 'open'], [$this->whole()['plans'][0]['stands']['value'], $this->whole()['state']]);

        // The guardian looks again and the sales are as they were.
        $this->laterBy(1);
        $this->look();
        $this->assertSame('open', $this->incident('sales_fall')->state);
    }

    #[Test]
    public function an_incident_is_over_when_its_guardian_does_not_find_it_any_more_whatever_the_plan_says(): void
    {
        $this->hang()->assertCreated();
        // June is as good as the three months before it: eight more orders of 100.
        foreach (range(1, 8) as $day) {
            $this->sold(sprintf('2026-06-%02d', 20 + $day), '100.000');
        }
        $this->laterBy(1);
        $this->look();
        $whole = $this->whole();
        $this->assertSame(['settled', 'not_begun'], [$whole['state'], $whole['plans'][0]['stands']['value']]);
    }

    #[Test]
    public function whoever_may_not_see_what_an_incident_rests_on_is_told_that_something_hangs_there_and_not_what(): void
    {
        $this->hang()->assertCreated();
        $needs = $this->unattended($this->ours, function (): array {
            $this->fall->forceFill(['needs' => [P::SALES_VIEW]])->save();

            return $this->fall->needs;
        });
        $this->assertSame([P::SALES_VIEW], $needs);
        $reader = $this->userWith([P::STRATEGY_VIEW, ...self::SEES], [$this->books['ours']->id]);
        $link = $this->say('GET', "plans/{$this->plan}/links", by: $reader)->assertOk()->json('data.links.0');
        $this->assertSame([true, null], [$link['withheld'], $link['record']]);

        // And nobody hangs what he may not see.
        $writer = $this->userWith([P::STRATEGY_VIEW, P::STRATEGY_PREPARE, ...self::SEES], [$this->books['ours']->id]);
        $this->hang($writer, 'objective', 'more-sales')->assertUnprocessable();
    }

    private function hang(?User $by = null, string $item = 'initiative', string $key = 'campaign')
    {
        return $this->say('POST', "plans/{$this->plan}/links", ['kind' => WhatTheGuardiansTell::INCIDENT, 'record_id' => (int) $this->fall->id, 'item' => $item, 'item_key' => $key, 'role' => 'led_to', 'because' => 'Sales fall'], $by);
    }

    private function step(string $state, string $on): void
    {
        $this->say('POST', "plans/{$this->plan}/steps", ['initiative' => 'campaign', 'state' => $state, 'on' => $on])->assertSuccessful();
    }

    /** @return array<string, mixed> */
    private function whole(): array
    {
        return $this->say('GET', 'guard/incidents/'.$this->fall->id)->assertOk()->json('data');
    }
}
