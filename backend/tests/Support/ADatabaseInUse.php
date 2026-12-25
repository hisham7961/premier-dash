<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Work\TaskSubjects;
use App\Domain\Notifications\NotificationTypes;
use App\Models\StrategyParty;
use App\Models\StrategyProfileVersion;
use App\Models\Task;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** A database somebody works with: books, law, the center on, and a record for every word of this release. */
trait ADatabaseInUse
{
    use StrategyWorld;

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
}
