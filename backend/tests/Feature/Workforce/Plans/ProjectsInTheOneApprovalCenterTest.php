<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Plans;

use App\Models\Approval;
use App\Models\User;
use App\Models\WorkforceProject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ProjectsInAnOffice;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/** Plans and results of projects wait where everything else waits, and a yes there is a yes to what was read. */
final class ProjectsInTheOneApprovalCenterTest extends TestCase
{
    use ProjectsInAnOffice;
    use RefreshDatabase;
    use SignsInAfresh;

    #[Test]
    public function a_plan_waits_there_with_whom_each_part_is_given_to_and_begins_as_it_was_read(): void
    {
        $this->openTheProjects();
        $this->hire($this->rolesOf('month_of_finance'));
        $project = $this->askFor('Monthly review of finance for last month');
        self::assertSame([], $this->does('askForAYes', $project, number: 1, note: null)[1]);

        $line = $this->center($this->owner, 'GET', '')->assertOk()->assertJsonPath('meta.total', 1)->json('data.0');
        $read = $this->center($this->owner, 'GET', "/{$line['id']}")->assertOk()->json('data');
        $about = $read['about'];
        self::assertSame(['plan', $project->id, 1, true, '/workforce/projects/'.$project->id], [$about['kind'], $about['id'], $about['number'], $about['is_the_same'], $about['to']]);
        // Every part of it by its own name, each with the employee that would do it.
        self::assertSame([5, 5], [$about['steps'], count(array_unique(array_column($about['parts'], 'title')))]);
        self::assertGreaterThan(1, count(array_unique(array_filter(array_map(static fn (array $one): ?int => $one['employee']['id'] ?? null, $about['parts'])))));

        // The plan is changed after it was read: that yes is no yes to the other one.
        self::assertSame([], $this->does('change', $project, known: ['without' => ['owed']], because: null));
        $this->center($this->owner, 'POST', "/{$line['id']}/approve", ['digest' => $read['digest']])->assertStatus(409);
        self::assertNotSame(WorkforceProject::RUNNING, $this->fresh($project)->state);

        self::assertSame([], $this->does('askForAYes', $project, number: 2, note: null)[1]);
        $next = $this->center($this->owner, 'GET', '')->json('data.0');
        $this->center($this->owner, 'POST', "/{$next['id']}/approve", ['digest' => $read['digest']])->assertStatus(409);
        $this->center($this->owner, 'POST', "/{$next['id']}/approve", ['digest' => $next['digest']])->assertOk()->assertJsonPath('data.status', Approval::APPROVED);
        self::assertSame([WorkforceProject::RUNNING, 2], [$this->fresh($project)->state, (int) $this->pastTheDoors(fn (): int => $this->plan($project)->number)]);
        // Once: the same yes again changes nothing.
        $this->center($this->owner, 'POST', "/{$next['id']}/approve", ['digest' => $next['digest']])->assertStatus(409);
    }

    #[Test]
    public function a_result_waits_there_with_whom_each_part_came_from_and_only_the_one_that_was_read_is_accepted(): void
    {
        $this->openTheProjects();
        $this->hire($this->rolesOf('compliance_health'));
        $project = $this->workersCome($this->begun('How is our compliance?', ['reviewer' => 'u'.$this->owner->id]));

        $line = $this->center($this->owner, 'GET', '')->assertOk()->json('data.0');
        $read = $this->center($this->owner, 'GET', "/{$line['id']}")->assertOk()->json('data');
        self::assertSame(['project_result', (int) $project->result_id, true], [$read['about']['kind'], $read['about']['number'], $read['about']['is_the_same']]);
        self::assertNotSame([], array_filter(array_column($read['about']['parts'], 'employee')));

        $this->center($this->owner, 'POST', "/{$line['id']}/approve", ['digest' => str_repeat('0', 64)])->assertStatus(409);
        self::assertSame(WorkforceProject::TO_DECIDE, $this->fresh($project)->state);
        // Whoever asked for it does not say yes to it, and whoever is of another office finds nothing.
        self::assertContains($this->center($this->insider, 'POST', "/{$line['id']}/approve", ['digest' => $read['digest']])->status(), [403, 422]);
        self::assertContains($this->center($this->stranger, 'GET', "/{$line['id']}")->status(), [403, 404]);

        $this->center($this->owner, 'POST', "/{$line['id']}/approve", ['digest' => $read['digest']])->assertOk();
        self::assertSame([WorkforceProject::COMPLETED, 'accepted'], [$this->fresh($project)->state, $this->fresh($project)->verdict]);
    }

    /** @param  array<string, mixed>  $says */
    private function center(User $by, string $method, string $path, array $says = []): TestResponse
    {
        return $this->callAs($by, $method, "/api/v1/workforce/offices/{$this->oursOffice->id}/approvals{$path}", $says);
    }
}
