<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Cases;

use App\Domain\Intelligence\Process\Template;
use App\Models\LegalEntity;
use Illuminate\Support\Facades\DB;

/**
 * A process a source tells step by step, under the name the source gives it. A case belongs to its source: the same number
 * in another one is another case. How the process is meant to go nobody knows before a person says so.
 */
final class EventsTold extends FromRecords
{
    public function __construct(private readonly string $process) {}

    /** @return list<string> the processes the sources of a company tell of, without reading the log */
    public static function among(int $company): array
    {
        return array_column(DB::select('with recursive p as (
            (select process from fabric_case_events where legal_entity_id = :a order by process limit 1)
            union all select (select e.process from fabric_case_events e where e.legal_entity_id = :b and e.process > p.process order by e.process limit 1) from p where p.process is not null
        ) select process from p where process is not null limit 100', ['a' => $company, 'b' => $company]), 'process');
    }

    public function key(): string
    {
        return $this->process;
    }

    public function template(): Template
    {
        return new Template($this->process);
    }

    public function needs(): array
    {
        return [];
    }

    public function datasets(): array
    {
        return ['case_events'];
    }

    /** The first day the log tells of: what a case did before it nobody can know. */
    public function since(LegalEntity $company): ?string
    {
        return DB::scalar('select min(on_day)::text from fabric_case_events where legal_entity_id = ? and process = ?', [(int) $company->id, $this->process]);
    }

    /** Whether the log says of steps that they were the last: then a case without such a one is open, and else nobody knows. */
    public function tellsEnd(LegalEntity $company, string $from, string $until): bool
    {
        return (bool) DB::scalar('select exists (select 1 from fabric_case_events where legal_entity_id = ? and process = ? and on_day >= ? and on_day < ? and is_end and gone_at is null)', [(int) $company->id, $this->process, $from, $until]);
    }

    /** @return list<string> the zones the moments were told in, as the source wrote them */
    public function zones(LegalEntity $company, string $from, string $until): array
    {
        return array_column(DB::select('select distinct zone from ('.$this->window((int) $company->id, self::day($from), self::day($until), 'zone').') z where zone is not null order by zone limit 6'), 'zone');
    }

    protected function its(int $company, string $from, string $until): string
    {
        return $this->window($company, $from, $until, 'id');
    }

    /** With what came before these days of the same cases: a case that began earlier is not fast. */
    protected function lines(int $company, string $from, string $until): string
    {
        $process = DB::getPdo()->quote($this->process);

        return "select e.connect_source_id || ':' || e.case_key as c, e.activity as a, e.at, null::date as d, e.cost, e.currency, e.team, e.is_end, ".self::traits(['source' => 'e.connect_source_id', 'outcome' => 'e.outcome'])." as traits, e.id as told
            from fabric_case_events e join (select distinct connect_source_id, case_key from ({$this->window($company, $from, $until, 'connect_source_id, case_key')}) w) its on its.connect_source_id = e.connect_source_id and its.case_key = e.case_key
            where e.legal_entity_id = {$company} and e.process = {$process} and e.gone_at is null and e.on_day < {$until}";
    }

    protected function inOrder(): string
    {
        return 'c, told';
    }

    private function window(int $company, string $from, string $until, string $columns): string
    {
        return "select {$columns} from fabric_case_events where legal_entity_id = {$company} and process = ".DB::getPdo()->quote($this->process)." and on_day >= {$from} and on_day < {$until} and gone_at is null";
    }
}
