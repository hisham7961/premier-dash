<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Tower;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Orders\Stage;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\WorkforceOffice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Support\TurnsTheEnterprise;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** What the first page of the center tells of the employees: read in their office, by whoever asks, and nothing private. */
final class WorkOfTheEmployeesInTheCenterTest extends TestCase
{
    use RefreshDatabase;
    use TurnsTheEnterprise;
    use WorkforceWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheOffices([P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_OPERATIONS]);
        $this->turnTheEnterprise(true);

        foreach ([$this->ours, $this->theirs] as $company) {
            $this->turnTheEnterprise(true, $company);
        }
    }

    public function test_what_came_to_nothing_is_an_alert_and_what_runs_is_told_by_name_with_its_link(): void
    {
        $layla = $this->employ($this->oursOffice);
        $this->order($this->oursOffice, $layla, ['stage' => Stage::Running->value]);
        $failed = $this->order($this->oursOffice, $layla, ['stage' => Stage::Failed->value, 'stage_reason' => 'Invented']);
        $this->order($this->theirsOffice, $this->employ($this->theirsOffice), ['stage' => Stage::Failed->value, 'stage_reason' => 'Invented'], $this->stranger);

        $alerts = $this->alertsOf($this->insider, $this->ours);
        self::assertSame(['workforce.order:'.$failed->id.'-'.$this->ours->id], array_column($alerts, 'key'));

        $rows = array_column($this->today($this->insider)['blocks'], null, 'key')['employees']['rows'];
        self::assertCount(1, $rows, 'What runs, and not what came to nothing or runs elsewhere.');
        self::assertStringContainsString('Layla', json_encode($rows));
        self::assertStringContainsString('/workforce/', json_encode($rows, JSON_UNESCAPED_SLASHES), 'It leads to the work, where it is answered.');
    }

    public function test_private_work_and_the_work_of_an_office_that_is_closed_or_off_is_not_told(): void
    {
        $layla = $this->employ($this->oursOffice);
        $shared = $this->order($this->oursOffice, $layla, ['stage' => Stage::Failed->value, 'stage_reason' => 'Invented']);
        $private = $this->order($this->oursOffice, $layla, ['stage' => Stage::Failed->value, 'stage_reason' => 'Invented', 'private_to' => $this->owner->id]);

        self::assertSame(['workforce.order:'.$shared->id.'-'.$this->ours->id], array_column($this->alertsOf($this->insider, $this->ours), 'key'));
        self::assertNotContains('workforce.order:'.$private->id.'-'.$this->ours->id, array_column($this->alertsOf($this->owner, $this->ours), 'key'), 'Not even to the one it is of: the page is shared with others.');

        $outside = $this->userWith([P::ENTERPRISE_VIEW, P::STRATEGY_VIEW], [$this->books['ours']->id]);
        self::assertSame([], $this->alertsOf($outside, $this->ours), 'Whoever may not enter the office.');
        self::assertNull(array_column($this->today($outside)['blocks'], null, 'key')['employees'] ?? null);

        $this->putOffice($this->oursOffice, WorkforceOffice::PAUSED);
        self::assertSame([], $this->alertsOf($this->insider, $this->ours));
    }

    /** @return list<array<string, mixed>> */
    private function alertsOf(User $reader, LegalEntity $company): array
    {
        Cache::flush();
        $this->app->forgetScopedInstances();
        $all = $this->actingAs($reader)->getJson('/api/v1/enterprise/views/tower.alerts?companies='.$company->id)->assertOk()->json('data.blocks');

        return array_column($all, null, 'key')['alerts']['rows'] ?? [];
    }

    /** @return array<string, mixed> */
    private function today(User $reader): array
    {
        Cache::flush();
        $this->app->forgetScopedInstances();

        return $this->actingAs($reader)->getJson('/api/v1/enterprise/views/tower.today?companies='.$this->ours->id)->assertOk()->json('data');
    }
}
