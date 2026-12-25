<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Governance;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Grants;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\User;
use App\Models\WorkforceDeployment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

final class PoliciesAndGrantsTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    private const LENT = ['permissions' => [P::FINANCE_VIEW_PROFIT], 'purpose' => 'The margin of June', 'because' => 'The board asked', 'days' => 3];

    private User $governor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheOffices([P::WORKFORCE_STAFF, P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT]);
        $this->testsSay(true);
        $this->governor = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_GOVERN, P::WORKFORCE_VIEW_AUDIT, P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT], [$this->books['ours']->id]);
    }

    #[Test]
    public function a_rule_is_set_by_who_governs_and_the_one_before_stays_on_record(): void
    {
        $rule = ['act' => 'research_public', 'rule' => 'approve', 'because' => 'It costs time'];
        $this->asks($this->insider, 'POST', 'governance/policies', $rule)->assertForbidden();
        $first = $this->asks($this->governor, 'POST', 'governance/policies', $rule)->assertCreated()->assertJsonPath('data.act.name', 'Research on public pages')->json('data.id');
        $this->asks($this->governor, 'POST', 'governance/policies', $rule)->assertOk()->assertJsonPath('data.id', $first);
        $second = $this->asks($this->governor, 'POST', 'governance/policies', ['rule' => 'forbid'] + $rule)->assertCreated()->json('data.id');

        $told = $this->asks($this->insider, 'GET', 'governance')->assertOk()->json('data');
        $this->assertSame([[$second], [$first], ['ask_grant']], [array_column($told['policies'], 'id'), array_column($told['policies_before'], 'id'), $told['may']]);
        $this->asks($this->governor, 'POST', "governance/policies/{$second}/end", ['why' => 'It was tried'])->assertOk()->assertJsonPath('data.ended_because', 'It was tried');
        $this->asks($this->governor, 'POST', "governance/policies/{$second}/end", ['why' => 'Again'])->assertUnprocessable()->assertJsonPath('problems', ['policy_has_ended']);
    }

    #[Test]
    public function what_no_employee_ever_does_and_what_nobody_wrote_down_takes_no_rule(): void
    {
        foreach (['pay' => 'never_done_here', 'tidy_up' => 'act_not_known'] as $act => $why) {
            $this->asks($this->governor, 'POST', 'governance/policies', ['act' => $act, 'rule' => 'forbid', 'because' => 'Invented'])->assertUnprocessable()->assertJsonPath('problems', [$why]);
        }

        $this->asks($this->governor, 'POST', 'governance/policies', ['act' => 'spend', 'rule' => 'approve', 'because' => 'Invented'])->assertUnprocessable()->assertJsonPath('problems', ['money_is_only_forbidden']);
        $this->asks($this->governor, 'POST', 'governance/policies', ['act' => 'spend', 'rule' => 'forbid', 'because' => 'Invented'])->assertCreated();
    }

    #[Test]
    public function permissions_are_lent_by_somebody_else_who_holds_them_until_a_day_and_taken_back_at_once(): void
    {
        $one = $this->employ($this->oursOffice, ['permissions' => [P::FINANCE_VIEW]]);
        $grant = $this->asks($this->insider, 'POST', "governance/employees/{$one->id}/grants", self::LENT)->assertCreated()->assertJsonPath('data.state.key', 'asked')->json('data');
        $this->assertSame([], $this->lentTo($one), 'Asked for is not given.');

        $asked = $this->asks($this->governor, 'GET', "approvals/{$grant['approval_id']}")->assertOk()->assertJsonPath('data.about.purpose', 'The margin of June')->json('data');
        $this->asks($this->insider, 'POST', "approvals/{$asked['id']}/approve", ['digest' => $asked['digest']])->assertForbidden();
        $this->asks($this->governor, 'POST', "approvals/{$asked['id']}/approve", ['digest' => $asked['digest']])->assertOk();
        $this->assertSame([P::FINANCE_VIEW_PROFIT], $this->lentTo($one));

        // Three days, each of them whole on the clock of the office.
        $this->travel(4)->days();
        $this->assertSame([], $this->lentTo($one));
        $this->asks($this->insider, 'GET', 'governance')->assertJsonPath('data.grants.0.state.key', 'ran_out');
        $this->travelBack();

        $this->asks($this->insider, 'POST', "governance/grants/{$grant['id']}/take-back", ['why' => 'It is done'])->assertForbidden();
        $this->asks($this->governor, 'POST', "governance/grants/{$grant['id']}/take-back", ['why' => 'It is done'])->assertOk()->assertJsonPath('data.state.key', 'taken_back');
        $this->assertSame([], $this->lentTo($one));
    }

    #[Test]
    public function nobody_gives_what_they_do_not_hold_and_nothing_an_employee_never_holds(): void
    {
        $one = $this->employ($this->oursOffice, ['permissions' => [P::FINANCE_VIEW]]);
        $ask = fn (array $with): TestResponse => $this->asks($this->insider, 'POST', "governance/employees/{$one->id}/grants", $with + self::LENT);
        $ask(['permissions' => [P::WORKFORCE_APPOINT]])->assertUnprocessable()->assertJsonPath('problems', ['not_for_an_employee']);
        $ask(['permissions' => [P::FINANCE_VIEW]])->assertUnprocessable()->assertJsonPath('problems', ['in_its_terms_already']);
        $ask(['days' => 31])->assertUnprocessable()->assertJsonPath('problems', ['too_many_days']);

        $id = $ask([])->assertCreated()->json('data.approval_id');
        $asked = $this->asks($this->governor, 'GET', "approvals/{$id}")->json('data');
        $this->governor->permissionOverrides()->detach(Permission::query()->where('key', P::FINANCE_VIEW_PROFIT)->value('id'));
        $this->asks($this->governor->refresh(), 'POST', "approvals/{$id}/approve", ['digest' => $asked['digest']])->assertUnprocessable()->assertJsonPath('problems', ['you_do_not_hold_it']);
    }

    #[Test]
    public function whoever_asked_takes_it_back_before_it_is_answered(): void
    {
        $one = $this->employ($this->oursOffice, ['permissions' => [P::FINANCE_VIEW]]);
        $grant = $this->asks($this->insider, 'POST', "governance/employees/{$one->id}/grants", self::LENT)->json('data');
        $this->assertSame(['withdraw'], $grant['may']);
        $this->asks($this->insider, 'POST', "governance/grants/{$grant['id']}/withdraw")->assertOk()->assertJsonPath('data.state.key', 'withdrawn');
        $this->asks($this->governor, 'GET', "approvals/{$grant['approval_id']}")->assertJsonPath('data.status', 'withdrawn');
    }

    #[Test]
    public function what_a_rule_and_a_request_can_name_is_told_in_words(): void
    {
        $one = $this->employ($this->oursOffice);
        $order = $this->order($this->oursOffice, $one, ['stage' => 'running']);
        $this->order($this->theirsOffice, $this->employ($this->theirsOffice), ['stage' => 'running']);

        $told = $this->asks($this->governor, 'GET', 'governance/choices')->assertOk()->json('data');
        $this->assertSame([$one->id], array_column($told['employees'], 'id'));
        $this->assertSame([[$order->id, $one->id]], array_map(static fn (array $its): array => [$its['id'], $its['employee']], $told['work']));
        $this->assertContains('open_task', array_column($told['acts'], 'key'));
        $this->assertSame(['forbid', 'approve'], array_column($told['rules'], 'key'));
        $this->assertSame([], array_intersect(['workforce.govern', 'workforce.appoint'], array_column($told['permissions'], 'key')), 'What only people hold is never offered.');
        $this->assertGreaterThan(0, $told['most_days']);
    }

    #[Test]
    public function the_trail_of_an_office_is_its_own_and_takes_its_own_right(): void
    {
        $this->asks($this->governor, 'POST', 'governance/policies', ['act' => 'simulate', 'rule' => 'forbid', 'because' => 'Invented'])->assertCreated();
        $this->callAs($this->owner, 'POST', "/api/v1/workforce/offices/{$this->theirsOffice->id}/governance/policies", ['act' => 'notify', 'rule' => 'forbid', 'because' => 'Invented'])->assertCreated();

        $this->asks($this->insider, 'GET', 'trail')->assertForbidden();
        $told = $this->asks($this->governor, 'GET', 'trail?action=workforce.policy.')->assertOk()->json();
        $this->assertSame([1, 'workforce.policy.set', (int) $this->governor->id], [$told['meta']['total'], $told['data'][0]['action'], $told['data'][0]['by']['id'] ?? null]);
        $this->assertSame([['act', 'Simulate'], ['rule', 'Forbidden']], [[$told['data'][0]['said'][0]['what'], $told['data'][0]['said'][0]['names'][0]['name']], [$told['data'][0]['said'][1]['what'], $told['data'][0]['said'][1]['to']['name']]]);
        $this->assertContains((int) $this->governor->id, array_column($told['meta']['people'], 'id'));
        $this->assertSame([], array_diff(array_column($told['meta']['people'], 'id'), AuditLog::query()->withoutGlobalScopes()->whereRaw("(context->>'workforce_office_id')::bigint = ?", [$this->oursOffice->id])->pluck('user_id')->all()), 'Whoever did nothing here is not named.');
    }

    #[Test]
    public function another_office_and_somebody_from_outside_find_nothing_here(): void
    {
        $one = $this->employ($this->oursOffice);

        foreach (['approvals', 'governance', 'governance/choices', 'emergency', 'emergency/foreseen?scope=office', 'trail'] as $where) {
            $this->asks($this->stranger, 'GET', $where)->assertNotFound();
            $this->assertContains($this->asks($this->adviser, 'GET', $where)->status(), [403, 404], $where);
        }

        $this->callAs($this->owner, 'POST', "/api/v1/workforce/offices/{$this->theirsOffice->id}/governance/employees/{$one->id}/grants", self::LENT)->assertNotFound();
        $this->assertContains($this->callAs($this->adviser, 'GET', '/api/v1/workforce/mine/approvals')->status(), [200, 403, 404]);
    }

    /** @return list<string> */
    private function lentTo(WorkforceDeployment $one): array
    {
        return app(Grants::class)->besideTheCeiling(ActingFor::employee($one, $this->insider, $this->oursOffice, []));
    }

    /** @param  array<string, mixed>  $with */
    private function asks(User $who, string $how, string $where, array $with = []): TestResponse
    {
        return $this->callAs($who, $how, "/api/v1/workforce/offices/{$this->oursOffice->id}/{$where}", $with);
    }
}
