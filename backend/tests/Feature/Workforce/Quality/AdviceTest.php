<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Quality;

use App\Domain\Access\Permissions as P;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ChecksWork;
use Tests\TestCase;

/** What could be changed about the staff, out of counts and never by itself. */
final class AdviceTest extends TestCase
{
    use ChecksWork;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheQuality([P::WORKFORCE_STAFF]);
    }

    #[Test]
    public function the_same_finding_three_times_asks_for_training_and_twice_does_not(): void
    {
        $one = $this->analyst();
        $this->reviewed($one, 'missing_source', 2);
        self::assertSame([], $this->advice());
        $this->reviewed($one, 'missing_source', 1);

        $said = $this->advice();
        self::assertSame([['train', 'd'.$one->id, 'academy']], array_map(static fn (array $of): array => [$of['kind']['code'], $of['who']['id'], $of['leads_to']], $said));
        self::assertSame('The same finding on 3 of 3 reviewed: Source missing', $said[0]['because'][0]['en']);
        // Nothing was changed by saying it.
        self::assertSame(WorkforceDeployment::ACTIVE, $this->pastTheDoors(static fn () => $one->refresh()->state));
        self::assertSame(1, DB::table('workforce_deployment_versions')->where('deployment_id', $one->id)->count());
    }

    #[Test]
    public function three_critical_findings_ask_for_a_pause_and_loosen_no_check(): void
    {
        $one = $this->analyst();
        $this->reviewed($one, 'wrong_figure', 3, 'critical');
        self::assertSame(['hold', 'train'], array_map(static fn (array $of): string => $of['kind']['code'], $this->advice()));
        self::assertSame(0, DB::table('workforce_quality_rules')->count());
    }

    #[Test]
    public function good_at_one_kind_of_work_and_not_at_another_is_told_apart(): void
    {
        $one = $this->analyst();
        // Ten of ten at one, six of ten at the other: 100 and 60 of a hundred.
        $this->reviewed($one, null, 10, work: 'sales');
        $this->reviewed($one, null, 6, work: 'taxes');
        foreach (['unclear', 'unclear', 'missed_point', 'missed_point'] as $issue) {
            $this->reviewed($one, $issue, 1, work: 'taxes');
        }

        $said = collect($this->advice())->firstWhere('kind.code', 'specialise');
        self::assertSame(['100.0', '60.0'], array_column($said['because'], 'share'));
        self::assertStringContainsString('6 of 10', $said['because'][1]['en']);
    }

    #[Test]
    public function two_of_one_role_with_little_to_do_could_be_one_and_one_without_work_could_go(): void
    {
        [$one, $other, $idle] = [$this->analyst(), $this->analyst(), $this->analyst('risk_analyst')];
        self::assertSame([], $this->advice(), 'Nobody is judged by their first days');
        $this->pastTheDoors(static fn () => DB::table('workforce_deployments')->update(['created_at' => now()->subDays(120)]));
        $this->order($this->oursOffice, $one);
        $this->order($this->oursOffice, $other);

        $said = $this->advice();
        self::assertSame([['join', 'd'.$one->id, 'd'.$other->id], ['retire', 'd'.$idle->id, null]], array_map(static fn (array $of): array => [$of['kind']['code'], $of['who']['id'], $of['with']['id'] ?? null], $said));
    }

    #[Test]
    public function work_piles_up_with_one_while_another_of_the_role_is_free(): void
    {
        [$one, $other] = [$this->analyst(), $this->analyst()];

        for ($i = 0; $i < 11; $i++) {
            $this->order($this->oursOffice, $one);
        }

        $said = $this->advice();
        self::assertSame(['move_work', 'd'.$one->id, 'd'.$other->id, 11, 0], [$said[0]['kind']['code'], $said[0]['who']['id'], $said[0]['with']['id'], $said[0]['because'][0]['count'], $said[0]['because'][1]['count']]);
    }

    #[Test]
    public function a_role_several_offices_hardly_use_could_be_shared_and_no_foreign_office_is_named(): void
    {
        [$here, $there] = [$this->analyst(), $this->analyst(in: $this->twoBooksOffice)];
        $this->analyst(in: $this->theirsOffice);
        $this->pastTheDoors(static fn () => DB::table('workforce_deployments')->update(['created_at' => now()->subDays(120)]));

        $said = $this->callAs($this->insider, 'GET', '/api/v1/workforce/center/advice/sharing')->assertOk()->json('data');
        self::assertSame([['financial_analyst', ['d'.$here->id, 'd'.$there->id]]], array_map(static fn (array $of): array => [$of['role'], array_column(array_column($of['staff'], 'who'), 'id')], $said));
        self::assertSame([], $this->callAs($this->stranger, 'GET', '/api/v1/workforce/center/advice/sharing')->assertOk()->json('data'));
        $this->callAs($this->userWith([P::WORKFORCE_VIEW], []), 'GET', '/api/v1/workforce/center/advice/sharing')->assertForbidden();
    }

    private function analyst(string $role = 'financial_analyst', ?WorkforceOffice $in = null): WorkforceDeployment
    {
        return $this->employ($in ?? $this->oursOffice, [], ['template_key' => $role, 'template_version' => 1]);
    }

    private function reviewed(WorkforceDeployment $one, ?string $issue, int $times, string $severity = 'minor', string $work = 'sales'): void
    {
        for ($i = 0; $i < $times; $i++) {
            $order = $this->order($this->oursOffice, $one, ['stage' => 'completed', 'skill_key' => $work]);
            $made = DB::table('workforce_deliverables')->insertGetId(['office_id' => $order->office_id, 'order_id' => $order->id, 'number' => 1, 'form' => 'answer', 'content' => '{}', 'digest' => str_repeat('b', 64), 'state' => 'passed', 'plan_version' => 1,
                'deployment_id' => $one->id, 'version_id' => $one->version_id, 'checked_at' => now(), 'settled_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('workforce_checks')->insert(['office_id' => $order->office_id, 'order_id' => $order->id, 'deliverable_id' => $made, 'gate' => (string) str()->uuid(), 'moment' => 'after', 'key' => 'has_its_sources', 'state' => 'passed', 'severity' => 'material', 'saw' => '{}',
                'plan_version' => 1, 'deployment_id' => $one->id, 'version_id' => $one->version_id, 'digest' => str_repeat('b', 64), 'list_version' => 1, 'created_at' => now()]);
            $this->pastTheDoors(fn () => WorkforceReview::query()->create([
                'office_id' => $order->office_id, 'order_id' => $order->id, 'deliverable_id' => $made, 'kind' => 'sample', 'level' => 'person', 'why' => 'it_was_drawn', 'state' => 'given', 'verdict' => $issue === null ? 'accepted' : 'returned', 'severity' => $issue === null ? null : $severity,
                'findings' => $issue === null ? [] : [['issue' => $issue, 'severity' => $severity, 'said' => null, 'evidence' => [], 'order' => null]], 'method' => 'read_by_a_person', 'digest' => str_repeat('b', 64), 'plan_version' => 1,
                'worker_id' => $one->id, 'worker_version_id' => $one->version_id, 'reviewer_user_id' => $this->owner->id, 'given_at' => now(),
            ]));
        }
    }

    /** @return list<array<string, mixed>> */
    private function advice(): array
    {
        return $this->callAs($this->insider, 'GET', $this->at('quality/advice'))->assertOk()->json('data');
    }
}
