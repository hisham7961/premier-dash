<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce;

use App\Models\Task;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** The tables of the workforce are taken away and put back with work on the board. */
final class BackToTheReleaseBeforeTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    #[Test]
    public function the_board_goes_back_and_forward_with_its_tasks_and_only_work_of_the_workforce_is_gone(): void
    {
        $this->openTheOffices();
        $layla = $this->employ($this->oursOffice);
        $own = ['scope_kind' => Task::SCOPE_LEGAL_ENTITY, 'legal_entity_id' => $this->ours->id, 'kind' => Task::GENERAL, 'title' => 'Call the bank', 'created_by' => $this->insider->id, 'updated_at' => now(), 'created_at' => now()];
        $open = DB::table('tasks')->insertGetId($own + ['state' => Task::OPEN, 'origin' => Task::BY_A_PERSON, 'assigned_to' => $this->insider->id, 'assigned_by' => $this->owner->id, 'assigned_at' => now()]);
        $done = DB::table('tasks')->insertGetId($own + ['state' => Task::DONE, 'origin' => Task::BY_A_PERSON, 'completed_by' => $this->insider->id, 'completed_at' => now()]);
        $byLayla = DB::table('tasks')->insertGetId($own + ['state' => Task::DONE, 'origin' => Task::BY_THE_WORKFORCE, 'workforce_office_id' => $this->oursOffice->id,
            'completed_by_deployment_id' => $layla->id, 'completed_at' => now(), 'assigned_by' => $this->owner->id, 'assigned_deployment_id' => $layla->id, 'assigned_at' => now()]);
        $ofTheGroup = (int) $this->order($this->groupOffice)->task_id;
        $before = $this->rows($open, $done);
        $columns = Schema::getColumnListing('tasks');

        // All that came with the workforce, also what a later piece stood on it.
        $files = array_values(array_filter(glob(database_path('migrations/2027_*.php')) ?: [], static fn (string $file): bool => basename($file) >= '2027_07_01_091'));
        $this->assertGreaterThan(7, count($files));
        $steps = array_map(static fn (string $file): Migration => require $file, $files);

        foreach (array_reverse($steps) as $step) {
            $step->down();
        }

        $this->assertSame([], array_values(array_filter(Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false), static fn (string $table): bool => str_starts_with($table, 'workforce_'))));
        $this->assertSame([], array_values(array_filter(Schema::getColumnListing('tasks'), static fn (string $column): bool => str_contains($column, 'workforce') || str_contains($column, 'deployment'))));
        $this->assertEquals($before, array_map(static fn (array $row): array => $row + ['workforce_office_id' => null, 'assigned_deployment_id' => null, 'completed_by_deployment_id' => null], $this->rows($open, $done)));
        $this->assertNull(DB::table('tasks')->find($ofTheGroup));
        // What an employee closed is closed by whoever gave it to them: the older board asks for a person.
        $this->assertSame([Task::DONE, $this->owner->id, 'schedule'], [($task = DB::table('tasks')->find($byLayla))->state, $task->completed_by, $task->origin]);

        foreach ($steps as $step) {
            $step->up();
        }

        $this->assertSame(0, DB::table('workforce_offices')->count());
        $this->assertEqualsCanonicalizing($columns, Schema::getColumnListing('tasks'));
        $this->assertEquals($before, $this->rows($open, $done));
    }

    /** @return list<array<string, mixed>> */
    private function rows(int ...$ids): array
    {
        return DB::table('tasks')->whereIn('id', $ids)->orderBy('id')->get()->map(static fn (object $row): array => (array) $row)->all();
    }
}
