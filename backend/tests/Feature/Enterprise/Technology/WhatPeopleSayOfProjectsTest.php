<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Technology;

use App\Domain\Access\Permissions as P;
use App\Models\Approval;
use App\Models\ConnectSource;
use App\Models\EnterpriseProjectPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\TechnologyWorld;
use Tests\TestCase;

/** A plan and a rule about costs count once a second person has said yes, and only for the company they are of. */
final class WhatPeopleSayOfProjectsTest extends TestCase
{
    use AsksForFigures;
    use RefreshDatabase;
    use TechnologyWorld;

    /** @var array<string, int> */
    private array $project = [];

    private ConnectSource $teller;

    private User $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-20T10:00:00Z');
        $this->openTheEnterprise([self::VIEW, P::ENTERPRISE_PLAN_BUDGETS]);
        $this->everythingIsReadSince('2026-01-01');
        $this->teller = $this->teller($this->ownBooks);
        $this->second = $this->personOf([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, self::VIEW, P::ENTERPRISE_PLAN_BUDGETS, P::LEGAL_VIEW]);
        $work = static fn (string $key, string $kind, array $as): array => $as + ['key' => $key, 'kind' => $kind, 'seen_at' => '2026-05-10T00:00:00Z', 'project_key' => 'Lantern', 'made_at' => '2026-05-04T09:00:00Z'];
        $this->tells($this->teller, 'work_items', [
            $work('c12', 'change', ['number' => '12', 'state' => 'merged', 'merged_at' => '2026-05-05T09:00:00Z']), $work('c13', 'change', ['number' => '13', 'state' => 'open']), $work('i4', 'issue', ['number' => '4', 'state' => 'open']),
            $work('r2', 'release', ['number' => '2', 'version' => 'v2.0', 'state' => 'published', 'made_at' => '2026-05-08T09:00:00Z']), $work('o1', 'change', ['project_key' => 'Compass', 'number' => '1', 'state' => 'merged', 'merged_at' => '2026-05-05T09:00:00Z']),
        ]);
        $this->project = $this->projectsOf($this->ownBooks);
    }

    /** @param  array<string, mixed>  $with */
    private function calls(string $method, string $what, array $with = [], ?User $by = null): TestResponse
    {
        return $this->actingAs($by ?? $this->insider)->json($method, "/api/v1/enterprise/companies/{$this->ownBooks->id}/{$what}", $with);
    }

    private function answers(int $approval, ?User $by = null, string $how = 'approval'): TestResponse
    {
        return $this->actingAs($by ?? $this->second)->postJson("/api/v1/legal/approvals/{$approval}/{$how}", ['note' => 'Read and compared.', 'seen_digest' => (string) Approval::query()->withoutGlobalScopes()->findOrFail($approval)->payload_digest]);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    private function plan(array $items, string $project = 'Lantern'): array
    {
        return ['project' => $this->project[$project], 'name' => 'Second generation', 'why' => 'What was agreed with the owner', 'items' => $items];
    }

    /** @return array<string, mixed> */
    private static function item(string $code, int $weight, string $needs, string ...$shownBy): array
    {
        return ['code' => $code, 'title' => 'Item '.$code, 'weight' => $weight, 'needs' => $needs, 'shown_by' => $shownBy];
    }

    #[Test]
    public function progress_is_told_against_the_plan_a_second_person_approved_and_never_from_changes_alone(): void
    {
        $this->assertSame(['Lantern' => '-', 'Compass' => '-'], $this->progress());

        $asked = $this->calls('POST', 'project-plans', $this->plan([self::item('one', 2, 'merged', 'change:12'), self::item('two', 1, 'merged', 'change:13'), self::item('three', 1, 'seen', 'change:12')]))->assertCreated()->json('data');
        $this->assertSame(['proposed', 1], [$asked['state']['value'], $asked['version']]);
        $this->assertSame('-', $this->progress()['Lantern']);
        $this->calls('POST', 'project-plans', $this->plan([self::item('one', 1, 'merged')]))->assertConflict();
        $this->answers($asked['approval_id'], $this->insider)->assertForbidden();
        $this->answers($asked['approval_id'])->assertOk();

        // Two of four parts of its weight. Whether the last was seen at work no source can say.
        $this->assertSame(['Lantern' => '50', 'Compass' => '-'], $this->progress());
        $told = $this->calls('GET', "project-plans/{$asked['id']}")->assertOk()->json('data');
        $this->assertSame([true, false, false], array_column($told['items'], 'is_done'));
        $this->assertSame('50', self::cell($told['progress']));

        $this->calls('POST', "project-plans/{$asked['id']}/items/{$told['items'][2]['id']}/seen", ['how' => 'short'])->assertUnprocessable();
        $this->calls('POST', "project-plans/{$asked['id']}/items/{$told['items'][2]['id']}/seen", ['how' => 'Opened it with a customer'])->assertOk();
        $this->calls('POST', "project-plans/{$asked['id']}/items/{$told['items'][2]['id']}/seen", ['how' => 'Opened it once more'])->assertConflict();
        $this->assertSame('75', $this->progress()['Lantern']);
    }

    /** Six of eight are done. Then the plan grows to twelve: what somebody saw stays seen, and progress falls to half. */
    #[Test]
    public function a_plan_changed_after_half_of_it_was_done_keeps_what_was_seen_and_is_measured_anew(): void
    {
        $first = $this->holds('project-plans', $this->plan([self::item('one', 3, 'merged', 'change:12'), self::item('seen', 3, 'seen', 'change:12'), self::item('open', 2, 'merged', 'change:13')]));
        $item = collect($this->calls('GET', "project-plans/{$first}")->json('data.items'))->firstWhere('code', 'seen')['id'];
        $this->calls('POST', "project-plans/{$first}/items/{$item}/seen", ['how' => 'Opened it with a customer'])->assertOk();
        $this->assertSame('75', $this->progress()['Lantern']);

        $second = $this->holds('project-plans', $this->plan([self::item('one', 3, 'merged', 'change:12'), self::item('seen', 3, 'seen', 'change:12'), self::item('open', 2, 'merged', 'change:13'), self::item('new', 4, 'merged', 'change:13')]));
        $this->assertSame('50', $this->progress()['Lantern']);
        $this->assertSame(['replaced', 'holds'], [EnterpriseProjectPlan::query()->withoutGlobalScopes()->findOrFail($first)->state, EnterpriseProjectPlan::query()->withoutGlobalScopes()->findOrFail($second)->state]);

        $this->calls('POST', "project-plans/{$second}/end")->assertOk();
        $this->assertSame('-', $this->progress()['Lantern']);
        $this->calls('POST', "project-plans/{$second}/end")->assertConflict();
    }

    /** 90 of hosting for Lantern by its label, 60 of the network that both share: by the rule two to one, and with nobody before it. */
    #[Test]
    public function costs_find_their_project_by_an_approved_label_and_shared_ones_by_an_approved_driver_and_the_rest_stays_with_nobody(): void
    {
        $cost = static fn (string $key, string $service, string $category, string $amount, array $as = []): array => $as + ['key' => $key, 'seen_at' => '2026-05-16T00:00:00Z', 'on_day' => '2026-04-06', 'service' => $service, 'category' => $category, 'kind' => 'usage', 'amount' => $amount, 'currency' => 'USD'];
        $this->tells($this->teller, 'cost_lines', [$cost('a', 'Invented hosting', 'compute', '90', ['tags' => ['team' => 'light']]), $cost('b', 'Invented network', 'network', '60'), $cost('c', 'Invented storage', 'storage', '7')]);
        $this->assertSame([['No project named', '157 USD']], $this->whose());
        $this->assertSame([['Left with nobody', '157 USD']], $this->shared());

        $labels = $this->calls('GET', 'cost-rules')->assertOk()->json('meta.labels');
        $this->assertSame([['value' => "team\nlight", 'title' => 'team = light']], $labels);
        $why = ['from_day' => '2026-04-01', 'why' => 'So the team keeps them'];
        $this->holds('cost-rules', ['kind' => 'label', 'project' => $this->project['Lantern'], 'label' => $labels[0]['value']] + $why);
        $driver = $this->holds('cost-rules', ['kind' => 'driver', 'category' => 'network', 'divided_by' => 'named', 'shares' => [['project' => $this->project['Lantern'], 'weight' => '2'], ['project' => $this->project['Compass'], 'weight' => '1']]] + $why);

        $this->assertSame([['Lantern', '90 USD'], ['No project named', '67 USD']], $this->whose());
        $this->assertSame([['Lantern', '40 USD'], ['Compass', '20 USD'], ['Left with nobody', '7 USD']], $this->shared());

        $this->calls('POST', "cost-rules/{$driver}/end")->assertOk();
        $listed = $this->calls('GET', 'cost-rules')->json('data');
        $this->assertSame(['holds', 'ended'], array_column(array_column($listed, 'state'), 'value'));
        $this->assertSame([['name' => 'Lantern', 'weight' => '2'], ['name' => 'Compass', 'weight' => '1']], $listed[1]['shares']);
    }

    #[Test]
    public function what_is_asked_for_is_said_whole_and_nothing_of_another_company_can_be_named(): void
    {
        $why = ['from_day' => '2026-05-01', 'why' => 'So the team keeps them'];

        foreach ([['kind' => 'label', 'project' => $this->project['Lantern']], ['kind' => 'driver'], ['kind' => 'driver', 'divided_by' => 'use'], ['kind' => 'driver', 'divided_by' => 'named'], ['kind' => 'driver', 'divided_by' => 'revenue', 'project' => $this->project['Lantern']], ['kind' => 'label', 'project' => $this->project['Lantern'], 'label' => 'team'], ['kind' => 'driver', 'divided_by' => 'named', 'shares' => [['project' => $this->project['Lantern'], 'weight' => '0']]]] as $asked) {
            $this->calls('POST', 'cost-rules', $asked + $why)->assertUnprocessable();
        }

        $other = $this->teller($this->theirs);
        $this->tells($other, 'work_items', [['key' => 'x', 'kind' => 'change', 'seen_at' => '2026-05-10T00:00:00Z', 'project_key' => 'Foreign', 'made_at' => '2026-05-04T09:00:00Z', 'number' => '1', 'state' => 'open']]);
        $theirs = $this->projectsOf($this->theirs)['Foreign'];
        $this->calls('POST', 'project-plans', ['project' => $theirs] + $this->plan([self::item('one', 1, 'merged')]))->assertUnprocessable()->assertSee('not one of this company');
        $this->calls('POST', 'cost-rules', ['kind' => 'driver', 'divided_by' => 'named', 'shares' => [['project' => $theirs, 'weight' => '1']]] + $why)->assertUnprocessable();
        $this->calls('POST', 'project-plans', $this->plan([self::item('one', 1, 'merged', 'somebody said so')]))->assertUnprocessable();

        $mine = $this->holds('project-plans', $this->plan([self::item('one', 1, 'merged')]));
        $this->actingAs($this->insider)->getJson("/api/v1/enterprise/companies/{$this->ours->id}/project-plans/{$mine}")->assertNotFound();
        $this->actingAs($this->insider)->getJson("/api/v1/enterprise/companies/{$this->theirs->id}/project-plans")->assertNotFound();
        $this->assertSame([], $this->actingAs($this->insider)->getJson("/api/v1/enterprise/companies/{$this->ours->id}/project-plans")->assertOk()->json('data'));

        $reader = $this->personOf([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, self::VIEW]);
        $this->assertFalse($this->calls('GET', 'cost-rules', by: $reader)->assertOk()->json('meta.may_propose'));
        $this->calls('POST', 'cost-rules', ['kind' => 'driver', 'divided_by' => 'revenue'] + $why, $reader)->assertForbidden();
        $this->calls('GET', 'project-plans', by: $this->personOf([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW]))->assertForbidden();
    }

    /** @param  list<string>  $permissions */
    private function personOf(array $permissions): User
    {
        $user = $this->userWith($permissions, []);
        DB::table('user_legal_entity_access')->insert(['user_id' => $user->id, 'legal_entity_id' => $this->ownBooks->id, 'granted_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);

        return $user;
    }

    /** @param  array<string, mixed>  $said */
    private function holds(string $what, array $said): int
    {
        $asked = $this->calls('POST', $what, $said)->assertCreated()->json('data');
        $this->answers($asked['approval_id'])->assertOk();

        return $asked['id'];
    }

    /** @return array<string, string> */
    private function progress(): array
    {
        $rows = self::rows($this->look('work', $this->ownBooks), 'progress', 'project', 'plan');

        return ['Lantern' => $this->ofProject($rows, 'Lantern'), 'Compass' => $this->ofProject($rows, 'Compass')];
    }

    /** @param  array<string, list<string>>  $rows */
    private function ofProject(array $rows, string $name): string
    {
        return collect($rows)->first(static fn (array $row): bool => $row[0] === $name)[1] ?? '-';
    }

    /** @return list<list<string>> whose the costs of April are */
    private function whose(): array
    {
        return array_values(self::rows($this->look('clouds', $this->ownBooks, ['currency' => 'USD', 'start' => '2026-04-01', 'end' => '2026-04-30']), 'whose', 'project', 'cost'));
    }

    /** @return list<list<string>> how what nobody had of April is divided */
    private function shared(): array
    {
        return array_values(self::rows($this->look('plans', $this->ownBooks, ['currency' => 'USD']), 'shared', 'project', 'amount'));
    }
}
