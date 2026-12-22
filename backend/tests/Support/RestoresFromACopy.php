<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Legal\Restore\RestoredCopy;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * A copy of the test database as it stood, and one legal entity losing what it had since.
 *
 * The copy is a second schema of the same database: every table, and the files in a folder of their
 * own. In use it is the database a backup was restored into.
 */
trait RestoresFromACopy
{
    /** @var list<string>|null */
    private ?array $tableNames = null;

    /**
     * @param  array<string, mixed>  $with
     * @return array{0: int, 1: string}
     */
    private function restoreEntity(int $entity, array $with = []): array
    {
        $console = $this->app->make(Kernel::class);
        $code = $console->call('premier:restore-legal-entity', $with + ['entity' => $entity, '--from' => DB::connection()->getDatabaseName(), '--schema' => 'restored']);

        return [$code, $console->output()];
    }

    /** Every table and the files, as they stand. */
    private function takeACopy(): void
    {
        DB::statement('create schema restored');

        // A restored table works out again the columns the database fills in by itself, as ours does.
        foreach (RestoredCopy::columnsIn(DB::connection(), 'public') as $table => $columns) {
            $list = '"'.implode('", "', $columns).'"';
            DB::statement("create table restored.\"{$table}\" (like public.\"{$table}\" including generated)");
            DB::statement("insert into restored.\"{$table}\" ({$list}) select {$list} from public.\"{$table}\"");
        }

        $this->beforeApplicationDestroyed(fn () => exec('rm -rf '.escapeshellarg($this->restoredFiles())));
        exec('rm -rf '.escapeshellarg($this->restoredFiles()));
        exec('cp -r '.escapeshellarg(Storage::disk('local')->path('')).' '.escapeshellarg($this->restoredFiles()));
    }

    /** Where the files of the copy are. */
    private function restoredFiles(): string
    {
        return storage_path('framework/testing/restored-files-'.getmypid());
    }

    /** @param  list<string>  $but */
    private function lose(int $entity, array $but = []): void
    {
        $this->loose(function () use ($entity, $but): void {
            foreach (array_diff(array_reverse(array_keys($this->rowsOf($entity))), $but) as $table) {
                DB::statement("delete from \"{$table}\" t where ".$this->isOf($table, $entity));
            }
        });
        Storage::disk('local')->deleteDirectory("legal-documents/{$entity}");
    }

    /** With the rules of the tables asleep, as damage has them. */
    private function loose(\Closure $act): void
    {
        DB::statement('set local session_replication_role = replica');
        $act();
        DB::statement('set local session_replication_role = origin');
    }

    /** @return array<string, list<string>> every row that is this entity's, by table */
    private function rowsOf(int $entity): array
    {
        $rows = [];

        foreach ($this->tables() as $table) {
            if (($of = $this->isOf($table, $entity)) !== null) {
                $rows[$table] = array_column(DB::select("select t::text as row from \"{$table}\" t where {$of} order by 1"), 'row');
            }
        }

        return $rows;
    }

    /** @return array<string, string> a mark of every row in the database that is not this entity's */
    private function everythingBut(int $entity): array
    {
        $marks = [];

        foreach (array_diff($this->tables(), ['audit_logs', 'audit_seals']) as $table) {
            $of = $this->isOf($table, $entity);
            $marks[$table] = (string) DB::scalar("select count(*)||' '||md5(coalesce(string_agg(t::text, '|' order by t::text), '')) from \"{$table}\" t".($of === null ? '' : " where ({$of}) is not true"));
        }

        foreach (Storage::disk('local')->allFiles() as $file) {
            if (! str_starts_with($file, "legal-documents/{$entity}/")) {
                $marks[$file] = md5((string) Storage::disk('local')->get($file));
            }
        }

        return $marks;
    }

    private function isOf(string $table, int $entity): ?string
    {
        return match (true) {
            $table === 'legal_entities' => "t.id = {$entity}",
            $table === 'approval_events' => "exists (select 1 from approvals a where a.id = t.approval_id and a.legal_entity_id = {$entity})",
            $table === 'legal_guardrail_policy_versions' => "exists (select 1 from legal_guardrail_policies p where p.id = t.legal_guardrail_policy_id and p.legal_entity_id = {$entity})",
            Schema::hasColumn($table, 'legal_entity_id') => "t.legal_entity_id = {$entity}",
            default => null,
        };
    }

    /** @return list<string> */
    private function tables(): array
    {
        return $this->tableNames ??= Schema::getTableListing('public', false);
    }
}
