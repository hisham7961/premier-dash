<?php

namespace Tests\Feature\Strategy\Board;

use App\Domain\Access\Permissions as P;
use App\Models\Approval;
use App\Models\StrategyDecision;
use App\Models\StrategyPlanVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PlansWorld;
use Tests\TestCase;

/** A plan is approved in the decision center by the gate it is approved with on its own page, and a decision hangs on it. */
final class PlansMeetTheBoardTest extends TestCase
{
    use PlansWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openThePlans();
        $this->weAre();
    }

    #[Test]
    public function a_plan_that_waits_is_one_entry_and_its_yes_puts_it_in_force(): void
    {
        $plan = $this->begun();
        $this->say('POST', "plans/{$plan}/versions/1/submit", ['revision' => $this->say('GET', "plans/{$plan}?version=1")->json('data.version.revision')])->assertOk();
        $request = (int) Approval::query()->withoutGlobalScopes()->where('operation', 'strategy.plan.approve')->sole()->id;

        $waits = array_values(array_filter($this->say('GET', 'inbox', by: $this->decider)->assertOk()->json('data'), static fn (array $one): bool => str_contains(json_encode([$one['kind'], $one['also']]), 'plans.version')));
        $this->assertCount(1, $waits);
        $this->assertSame(['approve', 'refuse'], array_column($waits[0]['answers'], 'act'));

        $digest = $this->say('GET', "requests/{$request}", by: $this->decider)->assertOk()->assertJsonPath('data.may_answer', true)->json('data.digest');
        $this->callAs($this->decider, 'POST', $this->at("requests/{$request}/approve"), ['seen_digest' => $digest], true)->assertOk();
        $this->assertSame('in_force', StrategyPlanVersion::query()->withoutGlobalScopes()->sole()->state);
        $this->callAs($this->decider, 'POST', $this->at("plans/{$plan}/versions/1/approve"), ['digest' => $digest], true)->assertUnprocessable();
    }

    #[Test]
    public function a_decision_hangs_on_a_plan_and_each_page_tells_of_the_other(): void
    {
        $plan = $this->inForce();
        $decision = (int) $this->say('POST', 'decisions', ['kind' => 'investment', 'language' => 'en', 'question' => 'Do we open a shop?'])->assertCreated()->assertJsonPath('data.plans', [])->json('data.id');
        $its = ['kind' => 'board.decision', 'record_id' => $decision, 'item' => 'objective', 'item_key' => 'more-sales', 'role' => 'serves'];
        $this->say('POST', "plans/{$plan}/links", $its)->assertCreated()->assertJsonPath('data.links.0.record.title', 'Do we open a shop?');
        $this->say('GET', "decisions/{$decision}")->assertOk()->assertJsonPath('data.plans.0.name', 'Sell more')->assertJsonPath('data.plans.0.plan_id', $plan);

        // Whoever may not read the decision is told that something hangs there, and not what.
        StrategyDecision::query()->withoutGlobalScopes()->findOrFail($decision)->forceFill(['needs' => [P::LEGAL_VIEW]])->save();
        $this->say('GET', "plans/{$plan}/links", by: $this->decider)->assertOk()->assertJsonPath('data.links.0.withheld', true)->assertJsonPath('data.links.0.record', null);
    }
}
