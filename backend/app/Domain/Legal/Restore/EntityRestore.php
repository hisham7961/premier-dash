<?php

declare(strict_types=1);

namespace App\Domain\Legal\Restore;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Documents\DocumentRegister;
use App\Domain\Support\Redactor;
use App\Models\AiAttachment;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Puts back what one legal entity has lost, from a backup restored beside the database in use.
 *
 * A database is backed up whole and belongs to every company in it, so restoring one company's
 * records by restoring the database would take everybody else back with them. This reads one
 * entity's rows out of the copy and adds the ones that are missing. It changes no row that is there
 * and removes none, so nothing anybody has done since is undone.
 *
 * A row that names something no longer here is treated as the database would have treated it, had it
 * been here when that thing went: it goes too, or the name in it is emptied. Where the database
 * would have refused to let the thing go, the whole restore is refused.
 */
final class EntityRestore
{
    /** What is never taken from a copy, and why. */
    public const LEFT_ALONE = [
        'user_legal_entity_access' => 'who may open it is decided now, and not by an old copy. An adviser\'s engagement comes back as a record, already ended',
        'legal_entity_companies' => 'a person matches a company to it again, because that is what opens it to the company',
        'audit_logs' => 'the audit log is only ever added to',
        'notifications' => 'an old notice would be sent a second time',
    ];

    /** Said in the place of a reason wherever something is closed by coming back. */
    private const AS_A_RECORD = 'Put back from a copy, as a record. أُعيد من نسخة محفوظة، كسجلّ فقط.';

    /**
     * What would let somebody do something today comes back closed, because an old copy is no authority.
     * It does come back: a signature under a year that was closed is part of that year, and a record
     * that names its request could not come back without it.
     *
     * An agreement keeps who gave it and when. Only its time is over, so nothing more is done on it.
     *
     * A record of the strategic center whose request comes back withdrawn stands as it does after somebody took the
     * request back, or it would wait for an answer nobody can give: `notAskedAnyMore` of each of them says how.
     */
    public const COMES_BACK_CLOSED = [
        'approvals: a request nobody had answered comes back withdrawn' => "update restoring_approvals set status = 'withdrawn', decided_at = :now, decision_note = :why where status = 'pending'",
        'approvals: an agreement nobody had used comes back with its time over' => "update restoring_approvals set expires_at = least(expires_at, :now::timestamptz) where status = 'approved' and consumed_at is null",
        'legal_data_room_links: a link that still opened a room comes back taken back' => 'update restoring_legal_data_room_links set revoked_at = :now where revoked_at is null and expires_at > :now::timestamptz',
        // A link is given for as long as the room stands and was let out, and whoever gives one is asked for no second approval.
        'legal_data_rooms: a room that had been let out comes back ended' => 'update restoring_legal_data_rooms set ended_at = :now, ended_by = null, ended_reason = :why where ended_at is null and released_at is not null and closes_at > :now::timestamptz',
        'legal_guardrail_releases: a release that still stood comes back taken back' => 'update restoring_legal_guardrail_releases set revoked_at = :now, revoked_reason = :why where revoked_at is null and expires_at > :now::timestamptz',
        'legal_officer_mandates: leave for the legal officer that stood comes back taken back' => 'update restoring_legal_officer_mandates set enabled = false, ended_at = :now, ended_by = null where enabled',
        'legal_standing_tasks: work that came round again comes back switched off' => 'update restoring_legal_standing_tasks set enabled = false where enabled',
        'user_entity_permissions: a permission on the books that still stood comes back taken back' => 'update restoring_user_entity_permissions set revoked_at = :now, revoked_by = null, revoked_reason = :why where revoked_at is null and (expires_at is null or expires_at > :now::timestamptz)',
        'intercompany_relationships: leave to read two companies side by side comes back taken back' => "update restoring_intercompany_relationships set state = 'revoked', revoked_at = :now, revoked_by = null, revoked_because = :why where state <> 'revoked'",
        // One a closed period rests on is part of that close.
        'legal_closing_exceptions: what was accepted as missing from a period still open comes back taken back' => <<<'SQL'
            update restoring_legal_closing_exceptions e set ended_at = :now, ended_by = null, ended_because = case when e.accepted_at is null then 'withdrawn' else 'taken_back' end
            where e.ended_at is null and not exists (
                select 1 from restoring_legal_closing_periods p where p.id = e.closing_period_id and p.status = 'approved'
                union all select 1 from legal_closing_periods p where p.id = e.closing_period_id and p.status = 'approved')
            SQL,
        // What the platform worked out stands beside it all the while, and is what remains.
        'legal_obligations: a duty somebody judged otherwise comes back with the status that was worked out' => <<<'SQL'
            update restoring_legal_obligations d set compliance_status = d.computed_status
            where d.computed_status is not null and exists (select 1 from restoring_legal_obligation_overrides o where o.legal_obligation_id = d.id and o.state = 'in_force')
            SQL,
        'legal_obligation_overrides: a judgement in the place of the one worked out comes back ended' => "update restoring_legal_obligation_overrides set state = 'ended', ended_at = :now, ended_because = 'taken_back' where state in ('awaiting', 'in_force')",
        'strategy_companies: a company whose strategic center was on comes back with it off' => 'update restoring_strategy_companies set is_on = false, turned_at = :now, turned_by = null, turned_because = :why where is_on',
        'enterprise_switches: a company whose connectivity center was on comes back with it off' => 'update restoring_enterprise_switches set is_on = false, turned_at = :now, turned_by = null, turned_because = :why where is_on',
        'enterprise_project_plans: a plan of a project that waited for its approval comes back withdrawn' => "update restoring_enterprise_project_plans set state = 'withdrawn', ended_at = :now where state = 'proposed'",
        // Nobody is asked about it any more: whoever keeps budgets reads it and asks again. What was approved stands as it was.
        'budget_versions: a version of a budget that waited for its approval comes back as a draft' => "update restoring_budget_versions set state = 'draft', last_answer = 'withdrawn', approval_id = null where state = 'asked'",
        'enterprise_cost_rules: a rule about whose a cost is that waited for its approval comes back withdrawn' => "update restoring_enterprise_cost_rules set state = 'withdrawn', ended_at = :now where state = 'proposed'",
        'enterprise_price_rules: a word about a price that waited for its approval comes back withdrawn' => "update restoring_enterprise_price_rules set state = 'withdrawn', decided_at = :now where state = 'proposed'",
        'enterprise_supply_rules: a rule of supply that waited for its approval comes back withdrawn' => "update restoring_enterprise_supply_rules set state = 'withdrawn', decided_at = :now where state = 'proposed'",
        'fabric_authorities: who is believed, where it waited for its approval, comes back withdrawn' => "update restoring_fabric_authorities set state = 'withdrawn', decided_at = :now where state = 'proposed'",
        'fabric_trust_targets: a target of trust that waited for its approval comes back withdrawn' => "update restoring_fabric_trust_targets set state = 'withdrawn', decided_at = :now where state = 'proposed'",
        'enterprise_procedure_versions: a version of a procedure that waited for its approval comes back withdrawn' => "update restoring_enterprise_procedure_versions set state = 'withdrawn', decided_at = :now where state = 'waiting'",
        'enterprise_recovery_plan_versions: a version of a plan for a bad day that waited for its approval comes back withdrawn' => "update restoring_enterprise_recovery_plan_versions set state = 'withdrawn', decided_at = :now where state = 'waiting'",
        'connect_manifests: a description of a system that waited for its approval comes back withdrawn' => "update restoring_connect_manifests set state = 'withdrawn', decided_at = :now where state = 'waiting'",
        // These know no withdrawal: whatever ends a request without a yes leaves them refused, and whoever wants one proposes it again.
        'connect_budgets: a budget of asking that waited for its approval comes back refused' => "update restoring_connect_budgets set state = 'refused' where state = 'proposed'",
        'enterprise_processes: a way of working that waited for its approval comes back refused' => "update restoring_enterprise_processes set state = 'refused' where state = 'proposed'",
        'enterprise_targets: a target that waited for its approval comes back refused' => "update restoring_enterprise_targets set state = 'refused' where state = 'proposed'",
        'fabric_case_rules: a tolerance that waited for its approval comes back refused' => "update restoring_fabric_case_rules set state = 'refused' where state = 'proposed'",
        // The thing itself stands as it did, and the question to a second person is asked again by whoever still wants it.
        'enterprise_improvements: an improvement that waited for its approval comes back as it was recommended' => "update restoring_enterprise_improvements set asked_by = null, approval_id = null, asked_digest = null where stage = 'recommended' and approval_id is not null",
        'enterprise_leaks: missing money that somebody wanted to let go comes back as missing' => "update restoring_enterprise_leaks set approval_id = null where state <> 'accepted' and approval_id is not null",
        'fabric_cases: a difference that somebody wanted to accept comes back open to it' => "update restoring_fabric_cases set approval_id = null where state <> 'accepted' and approval_id is not null",
        'enterprise_terms: a clause that waited to be verified comes back as a draft' => "update restoring_enterprise_terms set approval_id = null where state = 'draft' and approval_id is not null",
        'research_budgets: a budget in force comes back ended' => "update restoring_research_budgets set state = 'ended', ended_at = :now where state = 'in_force'",
        'research_budgets: a budget nobody had approved comes back withdrawn' => "update restoring_research_budgets set state = 'withdrawn', ended_at = :now where state = 'waiting'",
        'ai_budgets: what a budget of research let be spent comes back closed' => 'update restoring_ai_budgets set is_enabled = false where research_budget_id is not null and is_enabled',
        // Without a mandate the adviser does what is usual, which may be more than the one in force had let it do. Stopped, it begins with a new one.
        'strategy_companies: a company whose mandate comes back laid down has its adviser stopped' => <<<'SQL'
            update restoring_strategy_companies c set is_stopped = true, is_paused = true, paused_at = :now, paused_by = null, paused_because = :why, paused_until = null,
                pause_before_the_stop = case when c.is_paused and (c.paused_until is null or c.paused_until > :now::timestamptz)
                    then jsonb_build_object('at', c.paused_at, 'by', c.paused_by, 'because', c.paused_because, 'until', c.paused_until) end
            where not c.is_stopped and exists (select 1 from restoring_strategy_officer_mandates m where m.legal_entity_id = c.legal_entity_id and m.state = 'in_force')
            SQL,
        'strategy_officer_runs: a day of the adviser that was open comes back stopped' => "update restoring_strategy_officer_runs set state = 'stopped', ended_at = :now where state = 'open'",
        // Neither owed again nor allowed by a yes of then.
        'strategy_officer_steps: work of the adviser that was not done comes back left out' => "update restoring_strategy_officer_steps set state = 'left_out', why = 'it_was_stopped', ended_at = :now, answered_by = null, answered_at = null where state in ('waiting', 'waits_for_a_yes', 'at_work')",
        'strategy_research_runs: a search that was not finished comes back stopped' => "update restoring_strategy_research_runs set state = 'stopped', reason = 'put_back_from_a_copy', ended_at = :now, again_at = null where state in ('waiting', 'running', 'paused')",
        'strategy_board_sessions: a session nobody had heard comes back as one that did not come about' => "update restoring_strategy_board_sessions set state = 'failed', finished_at = :now where state in ('asked', 'sitting')",
        'strategy_officer_mandates: a mandate in force comes back laid down' => "update restoring_strategy_officer_mandates set state = 'laid_down', ended_at = :now, ended_by = null where state = 'in_force'",
        'strategy_officer_mandates: a mandate that waited comes back withdrawn' => "update restoring_strategy_officer_mandates set state = 'withdrawn' where state = 'proposed'",
        'strategy_plan_versions: a plan that waited for its approval comes back as a draft' => "update restoring_strategy_plan_versions set state = 'draft', approval_id = null, submitted_by = null, submitted_at = null, digest = null where state = 'waiting'",
        'strategy_decision_versions: a decision that waited for its approval comes back as a draft' => "update restoring_strategy_decision_versions set state = 'draft', approval_id = null, submitted_by = null, submitted_at = null, digest = null where state = 'waiting'",
        'strategy_decisions: a decision that waited for its approval comes back under review' => "update restoring_strategy_decisions set state = 'under_review' where state = 'awaiting_approval'",
        'strategy_decisions: one put off while it waited for its approval goes back to its review' => "update restoring_strategy_decisions set state_before = 'under_review' where state_before = 'awaiting_approval'",
        'strategy_opportunity_moves: a step that waited for a yes comes back withdrawn' => "update restoring_strategy_opportunity_moves set state = 'withdrawn', decided_by = null, decided_at = :now where state = 'waiting'",
        'strategy_opportunities: an opportunity that waited for a yes comes back as a plan' => "update restoring_strategy_opportunities set stage = 'plan', revision = revision + 1 where stage = 'awaiting_approval'",
        'strategy_guardian_proposals: a change of a guardian that waited comes back withdrawn' => "update restoring_strategy_guardian_proposals set state = 'withdrawn' where state = 'proposed'",
        'strategy_score_proposals: a change of weights that waited comes back withdrawn' => "update restoring_strategy_score_proposals set state = 'withdrawn' where state = 'proposed'",
        'strategy_remedies: a way that waited for a yes comes back as it was offered' => "update restoring_strategy_remedies set state = 'offered', approval_id = null, holder_id = null, due_on = null, because = null, version = version + 1 where state = 'waiting'",
        'user_legal_entity_access: an engagement that still ran comes back ended' => <<<'SQL'
            update restoring_user_legal_entity_access r set revoked_reason = :why, revoked_at = least(:now::timestamp, (
                select min(coalesce(l.starts_at, l.created_at)) from user_legal_entity_access l
                where l.user_id = r.user_id and l.legal_entity_id = r.legal_entity_id and coalesce(l.starts_at, l.created_at) >= coalesce(r.starts_at, r.created_at)))
            where r.revoked_at is null and r.expires_at > :now::timestamp
            SQL,
    ];

    /** What an adviser answered and asked hangs from the engagement it was done under. */
    private const ENGAGEMENTS = ['user_legal_entity_access' => '%1$s.legal_entity_id = :entity and %1$s.discipline is not null'];

    private const AT_A_TIME = 200;

    /** @var list<object{name: string, child: string, parent: string, columns: list<string>, refers: list<string>, then: string, empties: list<string>}> */
    private array $links = [];

    /** @var array<string, list<string>> */
    private array $columns = [];

    /** @var array<string, string> table to the condition that picks this entity's rows out of the copy */
    private array $rowsOf = [];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly DocumentRegister $documents,
        private readonly LegalEntityContext $context,
    ) {}

    /**
     * @param  bool  $write  false does everything and then undoes it, so what it says is what would happen
     */
    public function run(RestoredCopy $copy, int $legalEntityId, bool $write = false, ?User $by = null, ?string $files = null): RestoreReport
    {
        $report = new RestoreReport;
        $brought = [];
        $live = DB::connection();

        try {
            $copy->onlyRead();
        } catch (QueryException) {
            $report->refuse('The database the copy is in could not be opened.');

            return $report;
        }

        $live->beginTransaction();

        try {
            $this->learn($live);

            if ($this->isTheSameEntity($copy, $legalEntityId, $report) && $this->isTheSameVersion($copy, $report)) {
                $this->bring($copy, $legalEntityId, $report);
                $this->setAsideWhatIsHere($report);
                $this->closeWhatCouldStillBeUsed($live, $report);
                $this->followTheLinks($copy, $legalEntityId, $report);

                if ($report->refused === []) {
                    $this->add($live, $report);
                    $brought = $this->bringFiles($legalEntityId, $files, $write, $report);
                    $live->statement('drop table '.self::listed(array_map(static fn (string $table): string => 'restoring_'.$table, array_keys($this->rowsOf))));
                }
            }

            if ($report->refused !== [] || ! $write) {
                $live->rollBack();
                $this->forget($brought);

                return $report;
            }

            $this->audit->log(
                'legal.entity.put_back',
                $this->context->runUnscoped(fn (): ?LegalEntity => LegalEntity::query()->find($legalEntityId)),
                context: ['from' => $copy->database, 'rows' => array_filter(array_map(static fn (array $table): int => $table['put_back'], $report->tables)), 'files' => $report->files['copied']],
                actor: $by,
            );
            $live->commit();
        } catch (QueryException $fault) {
            $live->rollBack();
            $this->forget($brought);
            // Never the message itself: it carries the rows. The name of the constraint is all that is read out of it.
            $named = preg_match('/constraint "([^"]+)"/', Redactor::string($fault->getMessage()), $found) === 1 ? ' over '.$found[1] : '';
            $report->refuse('The database refused it'.$named.' (SQLSTATE '.$fault->getCode().').'
                .(str_starts_with((string) $fault->getCode(), '23') ? ' Something recorded since is in the way.' : ''));

            return $report;
        } catch (\Throwable $fault) {
            $live->rollBack();
            $this->forget($brought);

            throw $fault;
        }

        $this->checkFiles($legalEntityId, $brought, $report);

        return $report;
    }

    /** What the database in use says about itself: columns, keys, and what refers to what. */
    private function learn(Connection $live): void
    {
        $this->columns = RestoredCopy::columnsIn($live, (string) $live->scalar('select current_schema()'));
        $this->links = array_map(static function (object $row): object {
            foreach (['columns', 'refers', 'empties'] as $list) {
                $row->{$list} = json_decode((string) $row->{$list}, true);
            }

            return $row;
        }, $live->select(<<<'SQL'
            select k.conname as name, k.conrelid::regclass::text as child, k.confrelid::regclass::text as parent, k.confdeltype::text as "then",
                (select json_agg(a.attname order by n.i) from unnest(k.conkey) with ordinality n(num, i) join pg_attribute a on a.attrelid = k.conrelid and a.attnum = n.num) as columns,
                (select json_agg(a.attname order by n.i) from unnest(k.confkey) with ordinality n(num, i) join pg_attribute a on a.attrelid = k.confrelid and a.attnum = n.num) as refers,
                (select coalesce(json_agg(a.attname), '[]') from pg_attribute a where a.attrelid = k.conrelid and not a.attnotnull
                    and a.attnum = any(coalesce(k.confdelsetcols, k.conkey))) as empties
            from pg_constraint k join pg_namespace s on s.oid = k.connamespace
            where k.contype = 'f' and s.nspname = current_schema() order by 2, 1
            SQL));

        $this->rowsOf = ['legal_entities' => '%1$s.id = :entity', ...self::ENGAGEMENTS];

        foreach ($this->columns as $table => $columns) {
            if (in_array('legal_entity_id', $columns, true) && ! isset(self::LEFT_ALONE[$table])) {
                $this->rowsOf[$table] = '%1$s.legal_entity_id = :entity';
            }
        }

        // A table that does not name the entity is its own when a row of it goes with a row that does.
        do {
            $before = count($this->rowsOf);

            foreach ($this->links as $link) {
                if ($link->then === 'c' && isset($this->rowsOf[$link->parent]) && ! isset($this->rowsOf[$link->child]) && ! isset(self::LEFT_ALONE[$link->child])
                    && ! in_array('legal_entity_id', $this->columns[$link->child], true)) {
                    $this->rowsOf[$link->child] = $link->name;
                }
            }
        } while (count($this->rowsOf) > $before);
    }

    private function isTheSameEntity(RestoredCopy $copy, int $legalEntityId, RestoreReport $report): bool
    {
        $then = $copy->connection->selectOne('select created_at::text from '.$copy->table('legal_entities').' where id = ?', [$legalEntityId]);
        $now = DB::selectOne('select created_at::text from legal_entities where id = ?', [$legalEntityId]);

        if ($then === null) {
            $report->refuse('The copy holds no legal entity with this number.');
        } elseif ($now !== null && $now->created_at !== $then->created_at) {
            $report->refuse('The legal entity with this number in the copy is not the one that has it now.');
        }

        return $report->refused === [];
    }

    private function isTheSameVersion(RestoredCopy $copy, RestoreReport $report): bool
    {
        $theirs = $copy->columns();
        $differ = array_filter(array_keys($this->rowsOf), fn (string $table): bool => ($theirs[$table] ?? null) !== $this->columns[$table]);

        if ($differ !== []) {
            $report->refuse('The copy was made by another version of this application. Run the migrations on the copy first. Different: '.implode(', ', $differ).'.');
        }

        return $differ === [];
    }

    /** Every row of this entity, from the copy into a table of its own that goes when this ends. */
    private function bring(RestoredCopy $copy, int $legalEntityId, RestoreReport $report): void
    {
        foreach (array_keys($this->rowsOf) as $table) {
            $list = self::listed($this->columns[$table]);
            DB::statement("create temporary table \"restoring_{$table}\" on commit drop as select {$list} from \"{$table}\" with no data");
            $key = self::listed($this->keyOf($table));
            $where = strtr($this->picks($table, $copy), [':entity' => (string) $legalEntityId]);

            for ($from = 0; ; $from += self::AT_A_TIME) {
                $rows = $copy->connection->scalar("select json_agg(r)::text from (select {$list} from {$copy->table($table)} t where {$where} order by {$key} limit ".self::AT_A_TIME." offset {$from}) r");

                if ($rows === null) {
                    break;
                }

                $brought = DB::affectingStatement("insert into \"restoring_{$table}\" ({$list}) select {$list} from json_populate_recordset(null::\"{$table}\", ?::json)", [$rows]);
                $report->count($table, 'in_the_copy', $brought);
            }
        }
    }

    /** The condition that picks this entity's rows of a table out of the copy, on the alias `t`. */
    private function picks(string $table, RestoredCopy $copy, string $as = 't'): string
    {
        if (str_contains($this->rowsOf[$table], '%1$s')) {
            return sprintf($this->rowsOf[$table], $as);
        }

        $ways = [];

        foreach ($this->links as $link) {
            if ($link->child === $table && $link->then === 'c' && isset($this->rowsOf[$link->parent])) {
                $ways[] = "exists (select 1 from {$copy->table($link->parent)} {$as}p where ".self::joined($link, $as, $as.'p').' and '.$this->picks($link->parent, $copy, $as.'p').')';
            }
        }

        return '('.implode(' or ', $ways).')';
    }

    private function setAsideWhatIsHere(RestoreReport $report): void
    {
        foreach (array_keys($this->rowsOf) as $table) {
            $same = implode(' and ', array_map(static fn (string $column): string => "l.\"{$column}\" = r.\"{$column}\"", $this->keyOf($table)));
            // What says whose a row is: the entity it names, or the row it goes with.
            $whose = $table === 'legal_entities' ? ['id'] : (in_array('legal_entity_id', $this->columns[$table], true)
                ? ['legal_entity_id']
                : array_merge(...array_map(static fn (object $link): array => $link->columns, array_values(array_filter($this->links, fn (object $link): bool => $link->child === $table && $link->then === 'c' && isset($this->rowsOf[$link->parent]))))));
            $others = implode(' or ', array_map(static fn (string $column): string => "l.\"{$column}\" is distinct from r.\"{$column}\"", $whose));

            if ((int) DB::scalar("select count(*) from \"restoring_{$table}\" r join \"{$table}\" l on {$same} where {$others}") > 0) {
                $report->refuse("Some numbers in {$table} belong to somebody else now. Nothing of theirs is overwritten, so nothing is put back.");
            }

            $report->count($table, 'here_already', DB::affectingStatement("delete from \"restoring_{$table}\" r using \"{$table}\" l where {$same}"));
        }
    }

    /**
     * An engagement ends on the day another was given to the same adviser since, or now. It says who was
     * asked and by whom, and lets nobody in.
     */
    private function closeWhatCouldStillBeUsed(Connection $live, RestoreReport $report): void
    {
        // With its offset, because some of these columns keep one and some do not.
        $said = [':now' => $live->getPdo()->quote(now()->toIso8601String()), ':why' => $live->getPdo()->quote(self::AS_A_RECORD)];

        // The history of a request says how each of its states came about.
        $this->numberPast($live, 'approval_events', 'restoring_approval_events');
        $live->statement(strtr(<<<'SQL'
            insert into restoring_approval_events (id, approval_id, action, from_status, to_status, payload_digest, note, occurred_at)
            select nextval(pg_get_serial_sequence('approval_events', 'id')), id, 'withdrawn', 'pending', 'withdrawn', payload_digest, :why, :now::timestamptz
            from restoring_approvals where status = 'pending'
            SQL, $said));
        $this->numberPast($live, 'strategy_decision_steps', 'restoring_strategy_decision_steps');
        $live->statement(strtr(<<<'SQL'
            insert into restoring_strategy_decision_steps (id, legal_entity_id, decision_id, version, step, from_state, to_state, "with", note, needs, created_at, updated_at)
            select nextval(pg_get_serial_sequence('strategy_decision_steps', 'id')), d.legal_entity_id, d.id,
                (select max(v.version) from restoring_strategy_decision_versions v where v.decision_id = d.id and v.state = 'waiting'),
                'withdrawn', 'awaiting_approval', 'under_review', '{}'::jsonb, :why, d.needs, :now, :now
            from restoring_strategy_decisions d where d.state = 'awaiting_approval'
            SQL, $said));

        foreach (self::COMES_BACK_CLOSED as $what => $closing) {
            $report->note($what, DB::affectingStatement(strtr($closing, $said)));
        }
    }

    /** Until every row names only what is here or comes back with it. */
    private function followTheLinks(RestoredCopy $copy, int $legalEntityId, RestoreReport $report): void
    {
        $ours = array_values(array_filter($this->links, fn (object $link): bool => isset($this->rowsOf[$link->child])));

        do {
            $changed = 0;

            foreach ($ours as $link) {
                $named = implode(' and ', array_map(static fn (string $column): string => "r.\"{$column}\" is not null", $link->columns));
                $gone = "{$named} and not exists (select 1 from \"{$link->parent}\" p where ".self::joined($link, 'r', 'p').')'
                    .(isset($this->rowsOf[$link->parent]) ? " and not exists (select 1 from \"restoring_{$link->parent}\" p where ".self::joined($link, 'r', 'p').')' : '');
                $alone = array_diff($link->columns, $link->empties) === [] || count($link->empties) === 1;

                if ($link->then === 'c') {
                    $rows = DB::affectingStatement("delete from \"restoring_{$link->child}\" r where {$gone}");
                    $report->count($link->child, 'left_out', $rows);
                    $report->note("{$link->child}: left out, because a row of {$link->parent} it goes with is no longer here", $rows);
                } elseif ($link->then === 'n' && $alone) {
                    $emptied = implode(', ', array_map(static fn (string $column): string => "\"{$column}\" = null", $link->empties));
                    $rows = DB::affectingStatement("update \"restoring_{$link->child}\" r set {$emptied} where {$gone}");
                    $report->note("{$link->child}: comes back without the {$link->parent} it named, which is no longer here", $rows);
                } else {
                    $rows = 0;
                    $stuck = (int) DB::scalar("select count(*) from \"restoring_{$link->child}\" r where {$gone}");

                    if ($stuck > 0) {
                        $why = "Some rows of {$link->child} ({$stuck}) name something in {$link->parent} that is no longer here. Put that back first.";

                        if (! in_array($why, $report->refused, true)) {
                            $report->refuse($why);
                        }
                    }
                }

                $changed += $rows;
            }
        } while ($changed > 0 && $report->refused === []);

        foreach ($ours as $link) {
            $this->refuseWhatNamesSomebodyElsesRow($link, $copy, $legalEntityId, $report);
        }
    }

    /**
     * A number can have been given to another entity's row since the copy was made. A row that points
     * at it would then hang one company's record from another's.
     */
    private function refuseWhatNamesSomebodyElsesRow(object $link, RestoredCopy $copy, int $legalEntityId, RestoreReport $report): void
    {
        if (! in_array('legal_entity_id', $this->columns[$link->parent] ?? [], true) || $link->refers === ['legal_entity_id'] || ! in_array('id', $link->refers, true)) {
            return;
        }

        $now = DB::select("select distinct p.id, p.legal_entity_id from \"restoring_{$link->child}\" r join \"{$link->parent}\" p on ".self::joined($link, 'r', 'p').' where p.legal_entity_id is distinct from ?', [$legalEntityId]);

        foreach (array_chunk($now, self::AT_A_TIME) as $some) {
            $then = $copy->connection->table($copy->schema.'.'.$link->parent)->whereIn('id', array_column($some, 'id'))->pluck('legal_entity_id', 'id');

            foreach ($some as $row) {
                if (! $then->has($row->id) || $then[$row->id] !== $row->legal_entity_id) {
                    $report->refuse("Something in {$link->parent} that rows of {$link->child} name belongs to somebody else now.");

                    return;
                }
            }
        }
    }

    /**
     * All of it in one statement, because rows name each other both ways and are only checked when
     * the statement ends. The rules a table runs on a row as it is written ask for its companions
     * already to be there, and these rows passed them once: they rest until the statement is done.
     */
    private function add(Connection $live, RestoreReport $report): void
    {
        $waiting = [];

        foreach (array_keys($this->rowsOf) as $table) {
            $rows = (int) $live->scalar("select count(*) from \"restoring_{$table}\"");

            if ($rows > 0) {
                $waiting[] = $table;
                $report->count($table, 'put_back', $rows);
            }
        }

        if ($waiting === []) {
            return;
        }

        foreach ($waiting as $table) {
            $live->statement("alter table \"{$table}\" disable trigger user");
        }

        $live->statement('with '.implode(', ', array_map(function (string $table): string {
            $list = self::listed($this->columns[$table]);

            return "\"put_{$table}\" as (insert into \"{$table}\" ({$list}) select {$list} from \"restoring_{$table}\")";
        }, $waiting)).' select 1');

        foreach ($waiting as $table) {
            $live->statement("alter table \"{$table}\" enable trigger user");

            if (in_array('id', $this->columns[$table], true)) {
                $this->numberPast($live, $table, $table);
            }
        }
    }

    /** A number that came back is never handed out again. */
    private function numberPast(Connection $live, string $table, string $in): void
    {
        $live->statement("select setval(s.name::regclass, m.top) from (select pg_get_serial_sequence('\"{$table}\"', 'id') as name) s, (select max(id) as top from \"{$in}\") m
            where s.name is not null and m.top > coalesce((select last_value from pg_sequences where quote_ident(schemaname)||'.'||quote_ident(sequencename) = s.name), 0)");
    }

    /**
     * The files its records name, into the folder of this entity and no other.
     *
     * @return list<string> the ones that were copied
     */
    private function bringFiles(int $legalEntityId, ?string $from, bool $write, RestoreReport $report): array
    {
        $disk = Storage::disk((new AiAttachment)->disk());
        $brought = [];

        // Checked before anything is copied, and only on what came out of the copy.
        $folder = '#^legal-documents/'.$legalEntityId.'/[A-Za-z0-9][A-Za-z0-9._-]*$#D';

        if (DB::table('restoring_ai_attachments')->whereNotNull('path')->pluck('path')->contains(static fn (string $path): bool => preg_match($folder, $path) !== 1)) {
            $report->refuse('A file named in the copy is not in the folder of this legal entity.');

            return [];
        }

        // Of the records as they stand now, so a file whose time has passed since does not come back.
        foreach (DB::table('ai_attachments')->where('legal_entity_id', $legalEntityId)->whereNotNull('path')->orderBy('id')->pluck('path') as $path) {
            if (preg_match($folder, (string) $path) !== 1) {
                continue;
            }

            $report->files['named']++;
            $source = $from === null ? null : rtrim($from, '/').'/'.$path;

            if ($disk->exists($path)) {
                $report->files['here_already']++;
            } elseif ($source !== null && is_file($source) && ! is_link($source)) {
                $report->files['copied']++;

                if ($write) {
                    $stream = fopen($source, 'rb');
                    $disk->put($path, $stream === false ? '' : $stream, 'private');
                    $brought[] = (string) $path;
                }
            } else {
                $report->files['missing']++;
            }
        }

        return $brought;
    }

    /** @param  list<string>  $brought */
    private function forget(array $brought): void
    {
        if ($brought !== []) {
            Storage::disk((new AiAttachment)->disk())->delete($brought);
        }
    }

    /**
     * Read back and held to what was recorded when each arrived. One that differs is taken away
     * again: a paper with another paper's words is worse than one that says its file is missing.
     *
     * @param  list<string>  $brought
     */
    private function checkFiles(int $legalEntityId, array $brought, RestoreReport $report): void
    {
        if ($brought === []) {
            return;
        }

        $this->context->runUnscoped(function () use ($legalEntityId, $brought, $report): void {
            $papers = LegalDocument::query()->with('attachment')->where('legal_entity_id', $legalEntityId)
                ->whereHas('attachment', fn ($query) => $query->whereIn('path', $brought))->get();

            foreach ($papers as $paper) {
                [$sound] = $this->documents->verifyBytes($paper);

                if (! $sound && $paper->attachment?->path !== null) {
                    $report->files['not_the_file_recorded']++;
                    $report->files['copied']--;
                    $this->forget([$paper->attachment->path]);
                }
            }
        });
    }

    /** @return list<string> */
    private function keyOf(string $table): array
    {
        $key = DB::scalar(<<<'SQL'
            select json_agg(a.attname order by n.i) from (
                select i.indkey::int2[] as cols, i.indrelid from pg_index i
                where i.indrelid = ?::regclass and i.indisunique and i.indpred is null and i.indexprs is null
                order by i.indisprimary desc, i.indexrelid limit 1
            ) k, unnest(k.cols) with ordinality n(num, i) join pg_attribute a on a.attrelid = ?::regclass and a.attnum = n.num
            SQL, [$table, $table]);

        return is_string($key) ? json_decode($key, true) : throw new \LogicException("{$table} has nothing that tells its rows apart, so none of it can be put back safely.");
    }

    /** @param  list<string>  $columns */
    private static function listed(array $columns): string
    {
        return implode(', ', array_map(static fn (string $column): string => "\"{$column}\"", $columns));
    }

    private static function joined(object $link, string $child, string $parent): string
    {
        return implode(' and ', array_map(static fn (string $column, string $refers): string => "{$child}.\"{$column}\" = {$parent}.\"{$refers}\"", $link->columns, $link->refers));
    }
}
