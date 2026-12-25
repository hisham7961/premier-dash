<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Studio;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Studio\Proposals;
use App\Models\StrategyPlan;
use App\Models\StrategyPlanVersion;
use App\Models\User;
use App\Models\WorkforceDeployment as D;
use App\Models\WorkforceEmployee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Staff is proposed from what is known: work nobody has, hands that are full, a plan nobody follows. Never where somebody has time. */
final class ProposalsOfStaffTest extends TestCase
{
    use RefreshDatabase;
    use WritesInAStudio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStudio();
    }

    #[Test]
    public function work_that_waits_while_somebody_has_time_asks_for_nobody(): void
    {
        $one = $this->employ($this->oursOffice, $this->can('stock_and_reorder', 'abc_classes', 'notify'), ['template_key' => 'inventory_monitor', 'template_version' => 1]);
        $this->order($this->oursOffice, null, ['skill_key' => 'stock_and_reorder']);
        $this->assertSame([], $this->fromTheWork($this->writes));

        // Its hands are full: more at once first, and another one only where no more may be done at once.
        foreach (range(1, 3) as $running) {
            $this->order($this->oursOffice, $one, ['stage' => 'running', 'skill_key' => 'stock_and_reorder']);
        }
        $this->order($this->oursOffice, $one, ['stage' => 'queued', 'skill_key' => 'stock_and_reorder', 'due_on' => now()->subDays(2)->toDateString(), 'due_zone' => 'UTC', 'due_at' => now()->subDay()]);
        $told = $this->fromTheWork($this->writes);
        $this->assertSame(['widen:'.$one->id => ['work_nobody_has' => 1, 'work_is_late' => 1]], $told);
    }

    #[Test]
    public function an_employee_whose_role_has_the_skill_is_taught_it_before_another_is_taken_in(): void
    {
        $one = $this->employ($this->oursOffice, $this->can('abc_classes'), ['template_key' => 'inventory_monitor', 'template_version' => 1]);
        $this->order($this->oursOffice, $one, ['stage' => 'queued', 'skill_key' => 'stock_and_reorder']);

        $this->assertSame(['teach:'.$one->id.':stock_and_reorder' => ['work_waits_for_a_skill' => 1]], $this->fromTheWork($this->writes));
    }

    #[Test]
    public function two_who_do_the_same_are_named_when_one_of_them_does_nothing(): void
    {
        $one = $this->employ($this->oursOffice, $this->can('stock_and_reorder'));
        $two = $this->employ($this->oursOffice, $this->can('stock_and_reorder'), ['name_en' => 'Omar', 'name_ar' => 'عمر']);
        $this->order($this->oursOffice, $one, ['stage' => 'running']);

        $this->assertSame(['does_nothing_now' => 1], $this->all($this->writes)['join:'.$one->id.'-'.$two->id]);
    }

    #[Test]
    public function what_a_reader_may_not_see_is_not_told_as_a_reason_and_what_is_there_already_is_named(): void
    {
        $this->pastTheDoors(fn () => app(LegalEntityContext::class)->runOnly((int) $this->ours->id, function (): void {
            $plan = StrategyPlan::query()->create(['legal_entity_id' => $this->ours->id, 'name' => 'Invented plan', 'started_by' => $this->owner->id]);
            $version = StrategyPlanVersion::query()->create(['legal_entity_id' => $this->ours->id, 'strategy_plan_id' => $plan->id, 'version' => 1, 'origin' => 'person', 'name' => 'Invented plan', 'language' => 'en', 'made_by' => $this->owner->id, 'writers' => [(int) $this->owner->id]]);
            $plan->forceFill(['state' => StrategyPlan::IN_FORCE, 'in_force_version_id' => $version->id])->save();
        }));
        $strategist = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_STAFF, P::STRATEGY_VIEW], [$this->books['ours']->id]);
        $this->assertNotContains('plans_are_in_force', array_merge(...array_map(array_keys(...), array_values($this->all($this->writes)))));
        $told = $this->all($strategist);
        $key = array_key_first(array_filter($told, static fn (array $why): bool => isset($why['plans_are_in_force'])));
        $this->assertStringStartsWith('appoint:', (string) $key);
        $this->assertSame(1, $told[$key]['plans_are_in_force']);

        // A shared one of whoever asks is named as the other way, with those here who could.
        $shared = $this->pastTheDoors(fn (): WorkforceEmployee => WorkforceEmployee::query()->create(['kind' => WorkforceEmployee::SHARED, 'template_key' => 'financial_analyst', 'template_version' => 1, 'name_en' => 'Rana', 'name_ar' => 'رنا', 'title_en' => 'Analyst', 'title_ar' => 'محللة', 'look' => ['cast' => 'w01', 'cloth' => 'navy', 'accent' => 'teal'], 'created_by' => $this->writes->id]));
        $books = array_values(array_filter($this->whole($this->writes), static fn (array $one): bool => isset(array_column($one['reasons'], 'count', 'key')['books_nobody_reads'])))[0];
        $this->assertSame(['financial_analyst', [(int) $shared->id], 'routine', 'asks_no_provider'], [$books['role'], $books['instead']['shared'], $books['risk'], $books['cost']['state']]);
        $this->assertSame(0, $this->pastTheDoors(static fn (): int => D::query()->count()));
    }

    /** @return array<string, mixed> */
    private function can(string ...$skills): array
    {
        return ['skills' => array_map(static fn (string $one): array => ['key' => $one, 'version' => 1], $skills), 'permissions' => [P::DASHBOARD_VIEW], 'level' => 2];
    }

    /** @return list<array<string, mixed>> */
    private function whole(User $reader): array
    {
        return $this->inOffice($this->oursOffice, $reader, fn (): array => app(Proposals::class)->in($this->oursOffice, $reader));
    }

    /** @return array<string, array<string, int>> each proposal with its reasons and their counts */
    private function all(User $reader): array
    {
        return array_map(static fn (array $one): array => array_column($one['reasons'], 'count', 'key'), array_column($this->whole($reader), null, 'key'));
    }

    /** @return array<string, array<string, int>> without those the books alone ask for */
    private function fromTheWork(User $reader): array
    {
        return array_filter($this->all($reader), static fn (array $why): bool => array_diff(array_keys($why), ['books_nobody_reads', 'nobody_reviews', 'fits_what_the_company_does']) !== []);
    }
}
