<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Work\TaskSubjects;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Platform\Upgrade\WorkSetAside;
use App\Models\AuditLog;
use App\Models\StrategyParty;
use App\Models\StrategyProfileVersion;
use App\Models\Task;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/**
 * From the release that has the legal center to this one, back, and forward again, on a database in use.
 *
 * Every migration there is after that release is taken, and every table, so one that comes later is held to
 * the same. `tools/upgrade/rehearse.sh` does it with invented records in every table.
 */
final class ThereAndBackTest extends TestCase
{
    use RefreshDatabase;
    use StrategyWorld;

    /** The last migration of the release before this one. */
    private const BEFORE = '2027_04_19_090000_an_entry_may_carry_more_than_one_tax';

    #[Test]
    public function every_record_of_the_release_before_stays_as_it_was_on_the_way_back_and_forward_again(): void
    {
        $this->inUse();
        // What the older release has no word for goes with it, and is no record of its own.
        $gone = DB::table('tasks')->whereRaw("kind like '%.%'")->count();
        $this->assertGreaterThan(8, $gone);
        $before = $this->records();
        $migrations = $this->migrations();
        $this->assertGreaterThan(55, count($migrations));

        foreach (array_reverse($migrations) as $one) {
            $one->down();
        }

        $older = $this->records();
        $this->assertLessThan(count($before) - 100, count($older));
        $lost = $olderColumns = [];

        foreach ($older as $table => $rows) {
            $olderColumns[$table] = $this->columns($table);
            $columns = array_flip($olderColumns[$table]);
            // Permissions that came with this release go with it, and so do grants of them.
            $kept = array_map(static fn (array $row): array => array_intersect_key($row, $columns), $before[$table]);
            $missing = array_diff(array_map(json_encode(...), $rows), array_map(json_encode(...), $kept));
            $missing === [] || $lost[$table] = array_slice($missing, 0, 2);

            if (! in_array($table, ['permissions', 'permission_role', 'permission_user'], true)) {
                $this->assertCount(count($before[$table]) - ($table === 'tasks' ? $gone : 0), $rows, $table);
            }
        }

        $this->assertSame([], $lost);

        foreach ($migrations as $one) {
            $one->up();
        }

        $after = $this->records();
        $this->assertEqualsCanonicalizing(array_keys($before), array_keys($after));

        foreach ($older as $table => $rows) {
            $of = array_flip($olderColumns[$table]);
            $now = array_map(static fn (array $row): string => (string) json_encode(array_intersect_key($row, $of)), $after[$table]);
            $this->assertSame([], array_values(array_diff(array_map(json_encode(...), $rows), $now)), $table);
        }
    }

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

    /** The release before this one has the strategy, and nothing of the workforce. */
    #[Test]
    public function for_the_release_before_only_the_work_of_the_workforce_waits_and_it_is_the_one_meant_by_itself(): void
    {
        $this->inUse();
        $this->mock(MasterSupervisorRepository::class)->shouldReceive('all')->andReturn([]);
        $before = $this->records()['tasks'];
        $theirs = count(array_filter($before, static fn (array $task): bool => str_starts_with((string) $task['kind'], 'workforce.')));
        $this->assertSame(1, $theirs);

        $this->artisan('premier:before-older-release --to=v3 --write')->assertFailed();
        $this->artisan('premier:before-older-release --write')->expectsOutputToContain('Set aside: 1')->assertSuccessful();
        $this->assertSame([0, count($before) - 1], [DB::table('tasks')->where('kind', 'like', 'workforce.%')->count(), DB::table('tasks')->count()]);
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

    /** Two owners' companies with books, law, the center on, and a record for every word of this release. */
    private function inUse(): void
    {
        $this->openTheStrategy([P::STRATEGY_ADMINISTER]);
        $this->mirror('ours')->invoice('INV/1', '2027-01-10');
        $this->mirror('riyadh')->invoice('INV/1', '2027-01-10');
        $times = ['created_at' => now(), 'updated_at' => now()];

        foreach ([$this->ours, $this->theirs] as $company) {
            $this->unattended($company, function () use ($company): void {
                StrategyProfileVersion::make($company, [], $this->owner);
                StrategyParty::query()->create(['legal_entity_id' => $company->id, 'name' => 'Amber House', 'domain' => 'amber.example', 'address' => 'https://amber.example', 'found_by' => 'rivals', 'aliases' => [], 'identifiers' => ['vat' => '1'], 'markets' => [], 'needs' => [], 'confidence' => ['level' => 'low', 'because' => []]]);
            });
        }

        foreach (ApprovalOperation::keys() as $key) {
            DB::table('approvals')->insert(['operation' => $key, 'payload' => '{}', 'payload_digest' => hash('sha256', $key), 'status' => 'pending', 'requested_by' => $this->owner->id,
                'requested_at' => now(), 'scope_kind' => 'legal_entity', 'legal_entity_id' => $this->ours->id] + $times);
        }

        foreach (NotificationTypes::keys() as $type) {
            DB::table('notifications')->insert(['user_id' => $this->owner->id, 'type' => $type, 'title' => 'Invented', 'dedupe_key' => $type, 'legal_entity_id' => $this->ours->id] + $times);
        }

        $this->task('general', null);

        /** @var array<string, class-string<Model>> $about */
        $about = (new \ReflectionProperty(TaskSubjects::class, 'about'))->getValue(app(TaskSubjects::class));
        array_map($this->task(...), array_keys($about), array_values($about));
    }

    private function task(string $kind, ?string $about): int
    {
        return (int) DB::table('tasks')->insertGetId(['kind' => $kind, 'title' => 'Invented', 'subject_type' => $about, 'subject_id' => $about === null ? null : 1, 'scope_kind' => Task::SCOPE_LEGAL_ENTITY,
            'legal_entity_id' => $this->ours->id, 'state' => 'open', 'origin' => 'person', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array<string, list<array<string, mixed>>> every record of every table, as the database writes it */
    private function records(): array
    {
        $tables = DB::select("select table_name from information_schema.tables where table_schema = current_schema() and table_type = 'BASE TABLE' and table_name <> 'migrations' order by 1");
        $records = [];

        foreach (array_column($tables, 'table_name') as $table) {
            $rows = DB::table($table)->selectRaw("to_jsonb({$table}) as said")->pluck('said')->sort()->values();
            $records[$table] = $rows->map(static fn (string $said): array => json_decode($said, true))->all();
        }

        return $records;
    }

    /** @return list<string> */
    private function columns(string $table): array
    {
        return array_column(DB::select('select column_name from information_schema.columns where table_schema = current_schema() and table_name = ?', [$table]), 'column_name');
    }

    /** @return list<Migration> without the one that builds an index beside the running platform, which no transaction can hold */
    private function migrations(): array
    {
        $after = array_filter(glob(database_path('migrations/*.php')) ?: [], static fn (string $file): bool => basename($file, '.php') > self::BEFORE);

        return array_values(array_filter(array_map(static fn (string $file): Migration => require $file, array_values($after)), static fn (Migration $one): bool => $one->withinTransaction));
    }
}
