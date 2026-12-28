<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A request that changes a legal record is found in the audit trail afterwards.
 *
 * A list of the routes that ought to write an entry would be true on the day it was written. This asks
 * the question of whatever the suite does instead, by reading what each request really changed in the
 * database, so a new route is held to it by its own first test.
 *
 * Three things are asked of a request that succeeded:
 *
 *  - if it changed a record, something was added to the trail;
 *  - each legal entity whose records it changed is named by an entry, so an owner can ask for one
 *    company's history and not miss it;
 *  - no entry repeats what somebody wrote. The registers keep words from some of their readers, and
 *    the trail has other readers.
 */
trait LegalWritesLeaveATrace
{
    /**
     * What a request may write without having done anything to a record.
     *
     * @var array<string, string> table => why nobody would look for it on the trail
     */
    private static array $housekeeping = [
        'audit_logs' => 'the trail itself',
        'personal_access_tokens' => 'when a session was last used',
        'cache' => 'kept to be thrown away',
        'cache_locks' => 'kept to be thrown away',
        'jobs' => 'work handed on, which leaves its own entry when it is done',
        'legal_guardrail_decisions' => 'what a policy said about an operation, which is a record of its own',
        'what_if_scenario_runs' => 'that somebody asked a scenario, when, and from which rules, kept for them alone; it changes nothing',
        'ai_message_sources' => 'what an answer cited, kept with the question of whoever asked it; it changes no record',
        'enterprise_process_looks' => 'what the steps of a process came to, kept so that they are not read again; it is thrown away and changes no record',
        'strategy_brief_marks' => 'that somebody opened a brief, kept with the brief and shown there; taking it on leaves an entry of its own',
        'legal_monitoring_runs' => 'one pass over a legal entity, with what set it off, who asked and what it moved, which is a record of its own',
        'connect_deliveries' => 'what a provider told us by itself, when and at which door, which is a record of its own; what a person does about one leaves its entry',
    ];

    /**
     * Columns that say when something was last looked at and from what, which looking at it moves.
     *
     * @var array<string, list<string>>
     */
    private static array $bookkeeping = [
        'what_if_scenarios' => ['last_run_at', 'pinned_rule_versions', 'pinned_treaty_versions', 'updated_at'],
        'saved_analyses' => ['last_run_at', 'updated_at'],
    ];

    /**
     * Entries that repeat a sentence somebody wrote because the sentence is the point of them.
     *
     * @var array<string, string> action => why
     */
    private static array $saidOnPurpose = [
        'legal.guardrail.overridden' => 'an override is a person, a reason and an end, and the reason is asked for so that it is read here',
        'legal.guardrail.corrected' => 'as above',
        'legal.guardrail.emergency_release' => 'as above',
        'legal.guardrail.release_revoked' => 'as above',
        'legal.risk_evidence_attached' => 'where the evidence came from, in a word or two that every reader of the risk is shown',
        'legal.document.privilege_lifted' => 'the paper no longer says why it was privileged, and who lifted that and why has to outlive it',
        'legal.obligation_evidence_released' => 'as above, of a hold on evidence',
        'obligation.status_changed' => 'a change of status carries its reason, and every reader of the obligation may see it',
        'legal.obligation_closed' => 'as above',
        'legal.obligation_override_requested' => 'as above',
        'legal.obligation_override_approved' => 'as above',
        'legal.obligation_override_rejected' => 'as above',
        'legal.obligation_override_ended' => 'as above',
        'legal.obligation_assigned' => 'a word said on handing the work over, which is kept nowhere else',
        'legal.obligation_progressed' => 'as above',
        'legal.obligation_escalation_answered' => 'as above',
    ];

    /** @var list<QueryExecuted>|null what the request in hand has changed; null between requests */
    private ?array $changes = null;

    /** @var array<int, int> transaction level => how much had been changed when it began */
    private array $before = [];

    private int $trailBefore = 0;

    /** @var array<string, int> whose a row was before it was deleted, by the statement that deleted it */
    private array $deleted = [];

    /** @var list<string> */
    protected array $untraced = [];

    protected function watchTheTrail(): void
    {
        /** @var Dispatcher $events */
        $events = $this->app['events'];

        $events->listen(RouteMatched::class, function (RouteMatched $matched): void {
            // The page itself, and the check that has to answer when the database does not.
            if (! str_starts_with($matched->route->uri(), 'api/')) {
                return;
            }

            $this->trailBefore = (int) DB::table('audit_logs')->max('id');
            $this->changes = [];
            $this->before = [];
            $this->deleted = [];
        });

        DB::connection()->beforeExecuting(function (string $sql, array $bindings): void {
            if ($this->changes !== null && preg_match('/^delete from "(\w+)" where "(?:\w+"\.")?id" = \?/i', $sql, $found) === 1
                && in_array('legal_entity_id', self::columnsOf($found[1]), true)) {
                $this->deleted[self::statement($sql, $bindings)] = (int) DB::table($found[1])->where('id', $bindings[0] ?? 0)->value('legal_entity_id');
            }
        });

        $events->listen(QueryExecuted::class, function (QueryExecuted $query): void {
            if ($this->changes !== null && preg_match('/^(insert|update|delete)/i', $query->sql) === 1) {
                $this->changes[] = $query;
            }
        });

        // What was undone inside the request changed nothing: a file is looked at by writing its rows
        // and putting them all back.
        $events->listen(TransactionBeginning::class, function (TransactionBeginning $began): void {
            $this->before[$began->connection->transactionLevel()] = count($this->changes ?? []);
        });

        $events->listen(TransactionRolledBack::class, function (TransactionRolledBack $undone): void {
            if ($this->changes !== null) {
                $this->changes = array_slice($this->changes, 0, $this->before[$undone->connection->transactionLevel() + 1] ?? 0);
            }
        });

        $events->listen(RequestHandled::class, function (RequestHandled $handled): void {
            [$changes, $this->changes] = [$this->changes ?? [], null];

            if ($changes !== [] && $handled->response->isSuccessful()) {
                $this->lookForItOnTheTrail($handled->request, $changes);
            }
        });
    }

    protected function assertPostConditions(): void
    {
        parent::assertPostConditions();

        if ($this->untraced !== []) {
            self::fail("The audit trail does not show what this test did:\n - ".implode("\n - ", array_unique($this->untraced)));
        }
    }

    /** @param  list<QueryExecuted>  $changes */
    private function lookForItOnTheTrail(Request $request, array $changes): void
    {
        $name = (string) $request->route()?->getName();
        $tables = [];
        $entities = [];

        foreach ($changes as $change) {
            $table = preg_match('/^(?:insert into|update|delete from) "(\w+)"/i', $change->sql, $found) === 1 ? $found[1] : '';

            if ($table === '' || isset(self::$housekeeping[$table]) || self::isBookkeeping($change, $table)) {
                continue;
            }

            // A table that serves the rest of the platform too is a legal one where a row says whose it is.
            $whose = $this->entitiesIn($change, $table);

            if ($whose === [] && ! str_starts_with($table, 'legal_') && ! str_starts_with($name, 'api.v1.legal.')) {
                continue;
            }

            $tables[$table] = true;

            foreach ($whose as $entity) {
                $entities[$entity] = $table;
            }
        }

        if ($tables === []) {
            return;
        }

        $entries = DB::table('audit_logs')->where('id', '>', $this->trailBefore)->get(['action', 'legal_entity_id', 'changes', 'context']);

        if ($entries->isEmpty()) {
            $this->untraced[] = "{$name} changed ".implode(', ', array_keys($tables)).' and nothing says so. Call AuditLogger where it is written.';

            return;
        }

        if (preg_match('/"(\w*(?:digest|sha256|fingerprint))": ?"\[redacted\]"/', $entries->pluck('changes')->concat($entries->pluck('context'))->implode(' '), $masked) === 1) {
            $this->untraced[] = "{$name} wrote {$masked[1]} and the trail masks it, so it cannot say what the act was about. Add its name to Redactor::DIGEST_KEYS.";
        }

        foreach (array_diff_key($entities, $entries->pluck('legal_entity_id', 'legal_entity_id')->all()) as $entity => $table) {
            $this->untraced[] = "{$name} changed {$table} of legal entity {$entity}, and no entry names it. Pass the record as the subject, or legal_entity_id in the context.";
        }

        if ($entities === []) {
            return;
        }

        $written = $entries->whereNotIn('action', array_keys(self::$saidOnPurpose))
            ->map(static fn (object $entry): string => $entry->changes.' '.$entry->context)->implode(' ');

        foreach (self::sentencesIn($request) as $field => $sentence) {
            if (str_contains(self::unescaped($written), $sentence)) {
                $this->untraced[] = "{$name} copied what somebody wrote in \"{$field}\" onto the audit trail, whose readers are not the register's.";
            }
        }
    }

    /**
     * The legal entities whose rows a statement wrote, read off the statement and the rows.
     *
     * @return list<int>
     */
    private function entitiesIn(QueryExecuted $change, string $table): array
    {
        if (! in_array('legal_entity_id', self::columnsOf($table), true)) {
            return [];
        }

        if (stripos($change->sql, 'delete') === 0) {
            return array_filter([$this->deleted[self::statement($change->sql, $change->bindings)] ?? 0]);
        }

        if (preg_match('/^insert into "\w+" \(([^)]*)\) values/i', $change->sql, $found) === 1) {
            $columns = array_map(static fn (string $column): string => trim($column, ' "'), explode(',', $found[1]));
            $at = array_search('legal_entity_id', $columns, true);
            $rows = count($change->bindings) % count($columns) === 0 ? array_chunk($change->bindings, count($columns)) : [];

            return $at === false ? [] : array_values(array_unique(array_map(intval(...), array_filter(array_column($rows, $at), is_numeric(...)))));
        }

        if (preg_match('/^update .* where .*?"id" = \?/i', $change->sql, $found) === 1) {
            $id = $change->bindings[substr_count($found[0], '?') - 1] ?? null;
            $entity = is_numeric($id) ? DB::table($table)->where('id', (int) $id)->value('legal_entity_id') : null;

            return $entity === null ? [] : [(int) $entity];
        }

        return [];
    }

    /** Whether a statement moved nothing but the columns that say when a row was last looked at. */
    private static function isBookkeeping(QueryExecuted $change, string $table): bool
    {
        return isset(self::$bookkeeping[$table])
            && preg_match('/^update "\w+" set (.*?) where /i', $change->sql, $found) === 1
            && preg_match_all('/"(\w+)" = /', $found[1], $columns) > 0
            && array_diff($columns[1], self::$bookkeeping[$table]) === [];
    }

    /** @param  array<int|string, mixed>  $bindings */
    private static function statement(string $sql, array $bindings): string
    {
        return $sql.' '.json_encode(array_values($bindings));
    }

    /** @return list<string> */
    private static function columnsOf(string $table): array
    {
        static $columns = [];

        return $table === '' ? [] : $columns[$table] ??= Schema::getColumnListing($table);
    }

    /** @return array<string, string> what was typed as words, and not chosen from a list */
    private static function sentencesIn(Request $request): array
    {
        $found = [];
        $sent = $request->all();

        array_walk_recursive($sent, static function (mixed $value, int|string $field) use (&$found): void {
            if (is_string($value) && mb_strlen(trim($value)) > 8 && preg_match('/\s/u', trim($value)) === 1) {
                $found[(string) $field] = trim($value);
            }
        });

        return $found;
    }

    /** JSON as PostgreSQL gives it back, with its letters as letters. */
    private static function unescaped(string $json): string
    {
        return str_replace('\\"', '"', (string) preg_replace_callback(
            '/\\\\u([0-9a-f]{4})/i',
            static fn (array $code): string => mb_chr((int) hexdec($code[1])),
            $json,
        ));
    }
}
