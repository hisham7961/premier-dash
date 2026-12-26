<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Governance;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Work\ResultOfASkill;
use App\Models\Permission;
use App\Models\User;
use App\Models\WorkforceOrder;
use App\Models\WorkforceRun;
use App\Models\WorkforceRunStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PaysForTheWorkforce;
use Tests\Support\WorkInAnOffice;
use Tests\TestCase;

/**
 * Work that cannot go on says what stands in its way by its name, and leads to where that is given: which right and
 * whose, what is missing, who paused it and why. Whoever may not know it reads that it is so, and no more.
 */
final class WhatStandsInTheWayTest extends TestCase
{
    use PaysForTheWorkforce;
    use RefreshDatabase;
    use WorkInAnOffice;

    private User $governor;

    private User $clerk;

    private User $colleague;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWork();
        $ours = [$this->books['ours']->id];
        $this->governor = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_GOVERN, P::WORKFORCE_STOP, P::SALES_VIEW], $ours);
        $this->clerk = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_ASSIGN], $ours);
        $this->colleague = $this->userWith([P::WORKFORCE_VIEW], $ours);
    }

    #[Test]
    public function a_right_that_is_missing_is_named_with_whose_it_is_to_whoever_can_give_it_and_to_the_person(): void
    {
        $order = $this->stands('not_permitted');

        $told = $this->read($this->governor, $order)['ways'];
        $this->assertSame(['right:sales.view'], array_column($told, 'key'));
        $this->assertStringContainsString($this->clerk->name, $told[0]['text']);
        $this->assertStringContainsString($this->clerk->name, $told[0]['text_ar']);
        $this->assertDoesNotMatchRegularExpression('/sales\.view|:who|:right/', $told[0]['text'].$told[0]['text_ar']);
        $this->assertSame('/admin/users', $told[0]['to']);

        $own = $this->read($this->clerk, $order)['ways'];
        $this->assertSame(['right:sales.view'], array_column($own, 'key'));
        $this->assertStringNotContainsString($this->clerk->name, $own[0]['text']);

        $this->assertSame([], $this->read($this->colleague, $order)['ways']);

        // What it always takes is given, and a part of it is still closed: that right is named with the one it lies within.
        $this->give(P::SALES_VIEW);
        $this->assertSame(['right:strategy.view', 'right:strategy.view_finance'], array_slice(array_column($this->read($this->governor, $order)['ways'], 'key'), 0, 2));

        // Once all is given nothing is missing, whatever the work was stopped for.
        $this->give(P::STRATEGY_VIEW, P::STRATEGY_VIEW_FINANCE, P::REPORTS_VIEW, P::FINANCE_VIEW, P::INVENTORY_VIEW, P::SALES_VIEW_CUSTOMERS);
        $this->assertSame([], $this->read($this->governor, $order)['ways']);
    }

    #[Test]
    public function what_an_office_has_not_got_is_told_by_its_name_with_the_page_that_gives_it(): void
    {
        $told = $this->read($this->colleague, $this->stands('something_is_missing', ['skill_key' => 'group_portfolio']))['ways'];

        $this->assertContains('a_group', array_column($told, 'key'));
        $of = $told[array_search('a_group', array_column($told, 'key'), true)];
        $this->assertSame('/workforce/settings', $of['to']);
        $this->assertNotSame($of['text'], $of['text_ar']);
        $this->assertStringNotContainsString('a_group', $of['text'].$of['text_ar']);
    }

    #[Test]
    public function work_that_wants_a_budget_a_model_or_a_source_leads_to_where_it_is_given(): void
    {
        foreach (['no_budget' => '/workforce/costs/budgets', 'no_model_is_there' => '/admin/ai', 'research_is_paused' => '/strategy/sources'] as $why => $to) {
            $this->assertSame([$to], array_column($this->read($this->colleague, $this->stands($why))['ways'], 'to'), $why);
        }
    }

    #[Test]
    public function whoever_may_read_a_pause_reads_who_asked_for_it_why_and_where_it_is_lifted(): void
    {
        $order = $this->stands('held');
        $this->asks($this->governor, 'POST', 'emergency', ['scope' => 'office', 'kind' => 'pause', 'why' => 'The figures are wrong'])->assertCreated();

        $hold = $this->read($this->colleague, $order)['hold'];
        $this->assertSame([true, '/workforce/emergency?office='.$this->oursOffice->id, 'The figures are wrong', $this->governor->name], [$hold['is_told'], $hold['to'], $hold['why'], $hold['asked_by']['name']]);
        $this->assertNotNull($hold['asked_at']);
        $this->assertNull($this->read($this->colleague, $this->stands('not_permitted', ['stage' => 'completed']))['hold']);
    }

    #[Test]
    public function a_step_that_wants_a_yes_waits_and_was_not_refused(): void
    {
        $order = $this->stands('needs_approval');
        $run = $this->pastTheDoors(static fn (): WorkforceRun => WorkforceRun::query()->create(['office_id' => $order->office_id, 'order_id' => $order->id, 'deployment_id' => $order->deployment_id, 'version_id' => $order->version_id, 'on_behalf_of' => $order->on_behalf_of, 'number' => 1, 'queued_at' => now(), 'ended_at' => now(), 'state' => WorkforceRun::ENDED, 'outcome' => WorkforceRun::BLOCKED, 'why' => 'needs_approval']));

        foreach (['needs_approval', 'not_permitted'] as $n => $why) {
            $this->pastTheDoors(static fn () => WorkforceRunStep::query()->create(['office_id' => $order->office_id, 'run_id' => $run->id, 'position' => $n + 1, 'key' => 's'.$n, 'kind' => 'skill', 'skill_key' => 'commerce', 'state' => 'refused', 'why' => $why, 'title' => ['en' => 'Sales', 'ar' => 'المبيعات'],
                'result' => ResultOfASkill::written(new SkillResult(SkillResult::REFUSED, $why, unknown: ['why:policy_wants_approval']))]));
        }

        $steps = $this->asks($this->governor, 'GET', "orders/{$order->id}/runs/{$run->id}")->assertOk()->json('data.steps');
        $this->assertSame(['needs_approval', 'refused'], array_column($steps, 'state'));
        $this->assertSame(['Waits for an approval', 'تنتظر اعتماداً'], [$steps[0]['state_text']['text'], $steps[0]['state_text']['text_ar']]);
        $this->assertSame(['right:sales.view'], array_column($steps[1]['ways'], 'key'));
        // Why it stands still is no result: nothing came of either, and nobody reads of a thing that is not known.
        $this->assertSame([null, null], array_column($steps, 'gave'));
    }

    private function give(string ...$rights): void
    {
        $this->clerk->permissionOverrides()->syncWithoutDetaching(Permission::query()->whereIn('key', $rights)->pluck('id')->all());
    }

    /** @param  array<string, mixed>  $as */
    private function stands(string $why, array $as = []): WorkforceOrder
    {
        return $this->order($this->oursOffice, $this->employ($this->oursOffice), $as + ['stage' => 'blocked', 'stage_reason' => $why, 'skill_key' => 'commerce'], $this->clerk);
    }

    /** @return array<string, mixed> */
    private function read(User $who, WorkforceOrder $order): array
    {
        return $this->asks($who, 'GET', "orders/{$order->id}")->assertOk()->json('data');
    }

    /** @param  array<string, mixed>  $with */
    private function asks(User $who, string $how, string $where, array $with = []): TestResponse
    {
        return $this->callAs($who, $how, "/api/v1/workforce/offices/{$this->oursOffice->id}/{$where}", $with);
    }
}
