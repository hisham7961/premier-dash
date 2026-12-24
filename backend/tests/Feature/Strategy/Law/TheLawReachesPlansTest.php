<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Law;

use App\Domain\Access\Permissions as P;
use App\Models\StrategyPlan;
use App\Models\StrategyPlanReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ChangesTheLaw;
use Tests\Support\PlansWorld;
use Tests\TestCase;

/** A rule that comes, is replaced or is taken back is told at once to the plans about that country, and to no other. */
final class TheLawReachesPlansTest extends TestCase
{
    use ChangesTheLaw;
    use PlansWorld;
    use RefreshDatabase;

    #[Test]
    public function a_plan_is_reviewed_when_the_law_of_its_country_moves_and_a_plan_elsewhere_is_not(): void
    {
        $this->openThePlans([P::LEGAL_VIEW]);
        $this->theLawIsRead();
        $this->weAre();
        $this->country('BH');
        $this->country('OM');
        $here = $this->inForce();
        $there = $this->inForce(['name' => 'Another country', 'countries' => ['OM']]);

        $rule = $this->aRuleComes('OM');
        $this->assertSame([[], ['law_changed']], [$this->found($here), $this->found($there)]);

        $this->itIsTakenBack($rule);
        // The law reads as it did when the plan was written, so nothing is left to say of it.
        $this->assertSame([[], []], [$this->found($here), $this->found($there)]);

        $rule = $this->aRuleComes('BH');
        $this->assertSame([['law_changed'], []], [$this->found($here), $this->found($there)]);
        $this->assertSame(1, $this->unattended($this->ours, static fn (): int => StrategyPlan::query()->whateverItNeeds()->whereKey($there)->count()));
        $was = $this->open($here);
        $this->travelTo('2026-07-20 09:00:00');
        $this->itIsReplaced($rule, '2026-07-16');
        $this->assertNotEquals($was, $this->open($here), 'What it says is of the rule that is in force now.');
        $this->assertSame([], $this->found($there));
    }

    /** @return list<string> the changes of the law its open review holds, looked at by nobody but the center itself */
    private function found(int $plan): array
    {
        return array_values(array_intersect(array_column($this->open($plan), 'kind'), ['law_changed', 'law_blocks_it']));
    }

    /** @return list<array<string, mixed>> */
    private function open(int $plan): array
    {
        return $this->unattended($this->ours, static fn (): array => StrategyPlanReview::query()->whateverItNeeds()->where('strategy_plan_id', $plan)->where('state', 'open')->latest('id')->first()->found ?? []);
    }
}
