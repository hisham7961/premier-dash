<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Cases;

use App\Domain\Enterprise\Operations\Looks;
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

    /**
     * The steps the log told of in these days, as it spells them.
     *
     * @return list<string>
     */
    public function told(LegalEntity $company, string $from, string $until): array
    {
        return array_column(DB::select('select distinct activity from ('.$this->window((int) $company->id, self::day($from), self::day($until), false, 'activity').') w'), 'activity');
    }

    /**
     * A log is asked for what it told at all: a step it never told of is recorded by nobody only where a case went past it,
     * by a later step or by its end.
     */
    public function ahead(LegalEntity $company, Template $template, string $from, string $until): Ahead
    {
        $id = (int) $company->id;
        $all = 'from fabric_case_events where legal_entity_id = :a and process = :p and gone_at is null';
        $span = '('.$this->window($id, self::day($from), self::day($until), false, 'zone, is_end').') w';
        $told = DB::selectOne("select (select exists (select 1 from {$span} where is_end)) as tells_end,
            (select json_object_agg(connect_source_id, on_day) from (select connect_source_id, min(on_day) as on_day {$all} group by connect_source_id) s) as since,
            (select json_agg(zone) from (select distinct zone from {$span} where zone is not null order by zone limit 6) z) as zones".($template->steps === [] ? '' : ", (select json_agg(activity) from (select distinct activity {$all}) a) as activities, (select exists (select 1 {$all} and is_end)) as has_ended"), ['a' => $id, 'p' => $this->process]);
        $since = array_map(strval(...), (array) json_decode($told->since ?? '{}', true));
        $activities = array_values(array_intersect($template->steps, json_decode($told->activities ?? '[]', true)));
        $furthest = max([-1, ...array_map(static fn (string $one): int => $template->places[$one], array_diff($activities, $template->loose, $template->exits, $template->fails))]);
        $isAhead = fn (string $one): bool => ! ($told->has_ended ?? false) && $template->places[$one] > $furthest;

        return new Ahead(array_values(array_filter($template->steps, static fn (string $one): bool => in_array($one, $activities, true) || $isAhead($one))), true, true, $told->tells_end, $since, json_decode($told->zones ?? '[]', true),
            // The log holds what came before of a case that moved. One that was silent for so long is not looked for, and that is said.
            array_any($since, static fn (string $day): bool => $day < $from) ? ['silent' => Looks::BACK] : []);
    }

    public function isThere(LegalEntity $company): string
    {
        return 'exists (select 1 from fabric_case_events f where f.legal_entity_id = '.(int) $company->id.' and f.process = '.DB::getPdo()->quote($this->process).')';
    }

    protected function its(int $company): string
    {
        return "select f.id from fabric_case_events f where f.legal_entity_id = {$company} and f.gone_at is null and f.process = ".DB::getPdo()->quote($this->process);
    }

    protected function began(): string
    {
        return 'f.on_day';
    }

    protected function olderOnes(int $company, string $from): array
    {
        return ['moved' => 'false', 'open' => 'false'];
    }

    protected function tells(int $company): array
    {
        return [];
    }

    /** The lines that moved in these days, and not the cases: a log is long. */
    protected function window(int $company, string $from, string $until, bool $readsOlder, string $columns = 'connect_source_id, case_key'): string
    {
        return "select {$columns} from fabric_case_events where legal_entity_id = {$company} and process = ".DB::getPdo()->quote($this->process)." and on_day >= {$from} and on_day < {$until} and gone_at is null";
    }

    /** With what came before these days of the same cases: a case that began earlier is not fast. */
    protected function lines(int $company, string $its): string
    {
        $process = DB::getPdo()->quote($this->process);

        return "select e.connect_source_id || ':' || e.case_key as c, e.activity as a, e.at, null::date as d, e.cost, e.currency, e.team, e.is_end, ".self::traits(['source' => 'e.connect_source_id', 'outcome' => 'e.outcome'])." as traits, e.id as told
            from fabric_case_events e join (select distinct connect_source_id, case_key from ({$its}) w) its on its.connect_source_id = e.connect_source_id and its.case_key = e.case_key
            where e.legal_entity_id = {$company} and e.process = {$process} and e.gone_at is null";
    }

    protected function inOrder(): string
    {
        return 'c, told';
    }
}
