<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Domain\Platform\Upgrade\WorkSetAside;
use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ADatabaseInUse;
use Tests\TestCase;

/** What an older release has no word for waits beside it while it runs, and comes back whole with the upgrade. */
final class ThereAndBackTest extends TestCase
{
    use ADatabaseInUse;
    use RefreshDatabase;

    /** The release before opens the record behind each piece of work it lists, and has none of these. */
    #[Test]
    public function work_an_older_release_cannot_open_waits_beside_it_and_comes_back_whole_with_the_upgrade(): void
    {
        $this->inUse();
        $this->mock(MasterSupervisorRepository::class)->shouldReceive('all')->andReturn([]);
        $before = $this->records()['tasks'];
        $legal = count(array_filter($before, static fn (array $task): bool => ! str_contains((string) $task['kind'], '.')));

        $this->artisan('premier:before-older-release --to=v4')->expectsOutputToContain('Nothing was changed')->assertSuccessful();
        $this->assertSame($before, $this->records()['tasks']);

        $this->artisan('premier:before-older-release --to=v4 --write')->assertSuccessful();
        $this->artisan('premier:before-older-release --to=v4 --write')->expectsOutputToContain('Set aside: 0')->assertSuccessful();
        $this->assertSame($legal, DB::table('tasks')->count());
        $this->assertSame(0, DB::table('tasks')->whereNotNull('subject_type')->where('subject_type', 'like', '%Strategy%')->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'platform_installation.work_set_aside')->count());

        // What the older release gives out meanwhile takes the next number and none of theirs.
        $new = $this->task('general', null);
        $this->artisan('premier:upgrade')->assertSuccessful();

        $this->assertNotContains($new, array_column($before, 'id'));
        DB::table('tasks')->where('id', $new)->delete();
        $this->assertSame($before, $this->records()['tasks']);
        $this->assertSame(0, app(WorkSetAside::class)->waiting());
    }

    /** V6 knows the work of its own center and none about what is connected. V5 has the strategy, and nothing of the workforce. */
    #[Test]
    public function for_v5_the_work_of_the_workforce_waits_and_for_the_release_before_only_what_is_new_since(): void
    {
        $this->inUse();
        $this->mock(MasterSupervisorRepository::class)->shouldReceive('all')->andReturn([]);
        $before = $this->records()['tasks'];
        $theirs = count(array_filter($before, static fn (array $task): bool => str_starts_with((string) $task['kind'], 'workforce.')));
        $this->assertSame(1, $theirs);
        $known = array_values(array_filter($before, static fn (array $task): bool => ! str_starts_with((string) $task['kind'], 'enterprise.')));
        $isNew = count($before) - count($known);
        $this->assertGreaterThan(0, $isNew);

        $this->artisan('premier:before-older-release --to=v3 --write')->assertFailed();
        // The release before is the one meant by itself.
        $this->artisan('premier:before-older-release --write')->expectsOutputToContain("Set aside: {$isNew}.")->assertSuccessful();
        $this->assertSame($known, $this->records()['tasks']);
        $this->artisan('premier:before-older-release --to=v5 --write')->expectsOutputToContain('Set aside: 1.')->assertSuccessful();
        $this->assertSame([0, count($known) - 1], [DB::table('tasks')->where('kind', 'like', 'workforce.%')->count(), DB::table('tasks')->count()]);
        // Whoever goes back further says so, also after the first step.
        $this->artisan('premier:before-older-release --to=v4 --write')->assertSuccessful();
        $this->assertSame(0, DB::table('tasks')->where('kind', 'like', '%.%')->count());

        $this->artisan('premier:upgrade')->assertSuccessful();
        $this->assertSame($before, $this->records()['tasks']);
    }

    #[Test]
    public function work_is_not_set_aside_while_the_workers_run(): void
    {
        $this->inUse();
        $this->mock(MasterSupervisorRepository::class)->shouldReceive('all')->andReturn([(object) ['name' => 'here']]);

        $this->artisan('premier:before-older-release --to=v4 --write')->assertFailed();

        $this->assertSame(0, app(WorkSetAside::class)->waiting());
    }
}
