<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One row in every table of the connectivity center that a model keeps to its company.
 *
 * Nobody lists them. A model with the trait whose table is one of the center's is found by itself, and its row is written
 * out of what the database says of the table: what it cannot do without, what a column may say, whose number it carries.
 * So a table is read as another company by `LegalEntityIsolationTest` from the day it is there. What no rule can guess,
 * two columns that go together or a row of another part of the application, stands in {@see self::says()}.
 */
final class EnterpriseRecords
{
    private const TABLES = '/^(?:(?:connect|fabric|enterprise)_|budget_(?:version|outlook)(?:s|_periods)$)/';

    /** @var ?array<string, array{columns: array<string, array{type: string, length: ?int, one_of: list<string>, is_list: bool}>, leads: array<string, array{to: string, column: string}>, has_id: bool}> */
    private static ?array $tables = null;

    /** @return array<string, array{0: class-string<Model>, 1: string}> as `LegalEntityIsolationTest::scopedModels()` has them */
    public static function models(): array
    {
        $found = [];

        foreach (glob(dirname(__DIR__, 2).'/app/Models/*.php') ?: [] as $file) {
            $name = basename($file, '.php');
            $source = (string) file_get_contents($file);
            $table = preg_match('/protected \$table = \'(\w+)\'/', $source, $said) === 1 ? $said[1] : Str::snake(Str::pluralStudly($name));

            if (str_contains($source, 'use LegalEntityScoped;') && preg_match(self::TABLES, $table) === 1) {
                $found['a row of '.$table] = ['App\\Models\\'.$name, 'legal_entity_id'];
            }
        }

        return $found;
    }

    /** What nobody says is a word of its own for each company, unless one is given that several are to share. */
    private static ?string $shared = null;

    /** @param  string|null  $shared  the word its codes, names and digests are made of, so that two companies have the same */
    public static function makeFor(LegalEntity $company, User $by, ?string $shared = null): void
    {
        self::$shared = $shared;
        $made = [];

        foreach (array_keys(self::tables()) as $table) {
            self::rowIn($table, $company, $by, $made);
        }

        // Its amounts are written while it is a draft, and asked for they stay.
        DB::table('budget_versions')->where('id', $made['budget_versions']['id'])->update(['state' => 'asked', 'asked_by' => $by->id, 'asked_at' => '2026-12-01 09:00:00+00']);
    }

    /** @param  array<string, array<string, mixed>>  $made  by table */
    private static function rowIn(string $table, LegalEntity $company, User $by, array &$made): void
    {
        if (isset($made[$table])) {
            return;
        }

        $its = self::tables()[$table];

        foreach ($its['leads'] as $column => ['to' => $to]) {
            if ($to !== $table && isset(self::tables()[$to]) && isset($its['columns'][$column])) {
                self::rowIn($to, $company, $by, $made);
            }
        }

        $row = self::says($table, $company, $by, $made);

        foreach ($its['columns'] as $column => $of) {
            $row[$column] ??= match (true) {
                $column === 'legal_entity_id' => $company->id,
                // What leads to a row of the same table says only which rows go together, and this is the first.
                isset($its['leads'][$column]) && $its['leads'][$column]['to'] !== $table => self::ledTo($its['leads'][$column], $company, $by, $made),
                default => self::word($table.$column.(self::$shared ?? $company->id), $column, $of),
            };
        }

        $made[$table] = $row + ($its['has_id'] ? ['id' => DB::table($table)->insertGetId($row)] : ['id' => DB::table($table)->insert($row)]);
    }

    /**
     * @param  array<string, array<string, mixed>>  $made
     * @return array<string, mixed>
     */
    private static function says(string $table, LegalEntity $company, User $by, array $made): array
    {
        return match ($table) {
            'connect_manifests' => ['key' => "own{$company->id}_invented", 'version' => 1, 'told' => '{}', 'authors' => '[1]', 'state' => 'waiting'] + array_fill_keys(['approval_id', 'decided_by', 'decided_at', 'shared_by', 'shared_at'], null),
            'connect_proposals' => ['key' => "own{$company->id}_invented", 'told' => '{}', 'authors' => '[1]', 'came_from' => 'person', 'state' => 'open'] + array_fill_keys(['follows_id', 'became_id'], null),
            // The name of a door says whose it is, so no two companies have one.
            'connect_hooks' => ['door' => hash('sha256', 'door'.$company->id)],
            'connect_secrets' => ['sealed' => 'invented'],
            'connect_budgets' => ['state' => 'proposed'] + array_fill_keys(['approved_by', 'approved_at', 'approval_id', 'ended_at', 'ended_by'], null),
            'connect_spendings' => ['month' => '2026-12-01'],
            'connect_import_rows' => ['was' => 'fresh', 'key' => 'invented'],
            'connect_streams' => ['state' => 'never', 'covers' => '[]'],
            'connect_runs' => ['state' => 'queued', 'told' => '{}'] + array_fill_keys(['lease', 'lease_until', 'ended_at', 'from_day', 'to_day'], null),
            'connect_run_keys' => ['keys' => '[]'],
            'connect_refused' => ['kind' => 'message', 'state' => 'open', 'ended_at' => null],
            'connect_stops' => ['scope' => 'company'] + array_fill_keys(['connect_account_id', 'provider', 'lifted_at', 'lifted_by'], null),
            'fabric_entities' => ['kind' => 'product'],
            'fabric_entity_links' => ['kind' => 'product', 'origin' => 'odoo:1', 'key' => '1', 'connect_source_id' => null, 'state' => 'linked'],
            'fabric_events' => ['type' => 'order.placed', 'correlation' => 'run:1'],
            'fabric_entity_changes' => ['kind' => 'product'],
            'enterprise_forecasts' => ['figure' => 'orders', 'grain' => 'week', 'currency' => null, 'starts_on' => '2026-12-07', 'ends_on' => '2026-12-13', 'made_at' => '2026-12-07 05:50:00+00'] + array_fill_keys(['lower', 'upper', 'came', 'came_at'], null),
            'enterprise_creative_themes' => ['connect_source_id' => $made['connect_sources']['id'], 'creative_key' => 'invented', 'theme' => 'gift'],
            'enterprise_experiments' => ['language' => 'en', 'control' => 'none', 'measure' => 'bought', 'state' => 'drafted'] + array_fill_keys(['left_out_percent', 'result', 'verdict', 'read_by', 'read_at', 'decision_id'], null),
            // A plan is of a project, and the invented thing everybody else leans on is a product.
            'enterprise_project_plans' => ['fabric_entity_id' => DB::table('fabric_entities')->insertGetId(['kind' => 'project'] + array_diff_key($made['fabric_entities'], ['id' => null])), 'thing' => 'project', 'state' => 'proposed'] + array_fill_keys(['decided_by', 'decided_at', 'approval_id', 'ended_by', 'ended_at'], null),
            'enterprise_project_plan_items' => ['needs' => 'released', 'shown_by' => '[]'] + array_fill_keys(['seen_by', 'seen_at', 'seen_how'], null),
            'budget_versions' => ['series' => str_repeat('a', 64), 'number' => 1, 'measure' => 'ad_spend', 'scope' => 'company', 'member_key' => '', 'covers' => null, 'period_type' => 'month', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'spread' => 'even', 'currency_code' => 'KWD', 'basis' => 'paid', 'with_tax' => null, 'total' => '1200', 'alert_at_percent' => 80, 'counted_by' => null, 'rates' => '{}', 'ground' => '[]', 'writers' => '[]', 'state' => 'draft', 'origin' => 'planned'] + array_fill_keys(['asked_by', 'asked_at', 'approval_id', 'decided_by', 'decided_at', 'last_answer', 'holds_from', 'replaced_at'], null),
            'budget_outlooks' => ['made_on' => '2026-12-01', 'currency_code' => 'KWD', 'why' => null, 'made_by' => null],
            'budget_outlook_periods' => ['period_start' => '2027-01-01', 'period_end' => '2027-01-31', 'kind' => 'by_hand', 'amount' => '100', 'low' => null, 'high' => null, 'missing' => null],
            'budget_version_periods' => ['period_start' => '2027-01-01', 'period_end' => '2027-01-31', 'amount' => '100', 'pieces' => null],
            'enterprise_cost_rules' => ['kind' => 'driver', 'divided_by' => 'revenue', 'state' => 'proposed'] + array_fill_keys(['fabric_entity_id', 'tag', 'value', 'grows', 'measure', 'shares'], null),
            'fabric_authorities' => ['state' => 'proposed'] + array_fill_keys(['to_day', 'decided_by', 'decided_at'], null),
            'fabric_authority_voices' => ['connect_source_id' => $made['connect_sources']['id'], 'believed_account_id' => null],
            'fabric_trust_targets' => ['state' => 'proposed', 'whole_from' => '2027-01-01', 'whole_percent' => 95, 'fresh_minutes' => 60, 'tolerance_percent' => 1] + array_fill_keys(['decided_by', 'decided_at'], null),
            'fabric_conflicts' => ['kind' => 'itself', 'state' => 'open', 'said' => '{}'] + array_fill_keys(['believed', 'why', 'decided_by', 'ended_at', 'amount', 'currency'], null),
            'fabric_drifts' => ['kind' => 'word', 'field' => 'status', 'word' => 'invented', 'state' => 'open'] + array_fill_keys(['looked_by', 'looked_at', 'ended_at', 'why'], null),
            'fabric_ties' => ['from_kind' => 'order', 'from_origin' => 'odoo:1', 'from_source_id' => null, 'to_kind' => 'invoice', 'to_origin' => 'odoo:1', 'to_source_id' => null, 'how' => 'reference', 'state' => 'tied'],
            'enterprise_price_rules' => ['kind' => 'differs', 'thing' => 'product', 'fabric_entity_id' => null, 'connect_source_id' => $made['connect_sources']['id'] ?? DB::table('connect_sources')->where('legal_entity_id', $company->id)->value('id'), 'percent' => '5', 'reason' => 'channel', 'state' => 'proposed'],
            'enterprise_terms' => ['legal_document_id' => ($read = DB::table('legal_document_extractions')->where('legal_entity_id', $company->id)->first(['id', 'legal_document_id']) ?? throw new \LogicException('A term rests on a contract that was read, and none stands here.'))->legal_document_id, 'legal_document_extraction_id' => $read->id, 'kind' => 'rebate', 'thing' => 'supplier', 'body' => '{}', 'state' => 'draft', 'read_how' => 'rules', 'writers' => '[]'],
            'enterprise_term_prices' => ['sku' => 'ABC', 'currency' => 'KWD'],
            'enterprise_term_credits' => ['currency' => 'KWD', 'tax' => 'net', 'number' => 'CN-1'],
            'fabric_case_rules' => ['kind' => 'by_hand', 'state' => 'proposed'],
            'fabric_cases' => ['kind' => 'order_invoice', 'about_kind' => 'order', 'about_origin' => 'odoo:1', 'connect_source_id' => null, 'currency' => 'KWD', 'expected' => '3', 'observed' => '2', 'difference' => '1', 'state' => 'open'] + array_fill_keys(['accepted_by', 'closed_at', 'approval_id', 'why'], null),
            'enterprise_restrictions' => ['reason' => 'guarantee', 'state' => 'stands', 'from_day' => '2027-01-01'] + array_fill_keys(['until_day', 'ended_by', 'ended_at', 'ended_why'], null),
            'enterprise_stock_looks' => ['thing' => 'product', 'found' => 'gone'],
            'enterprise_supply_rules' => ['kind' => 'store', 'about' => 'invented', 'says' => '{}', 'state' => 'proposed'] + array_fill_keys(['decided_by', 'decided_at', 'ended_by', 'ended_at'], null),
            'enterprise_movement_words' => ['is_a' => 'customer'] + array_fill_keys(['other_source_id', 'other_key', 'ended_by', 'valid_to'], null),
            'enterprise_account_journals' => ['journal_number' => $company->id] + array_fill_keys(['ended_by', 'valid_to'], null),
            'fabric_case_steps' => ['what' => 'opened', 'state' => 'open'],
            // One thing hangs on another one, so there are two.
            'enterprise_improvements' => ['kind' => 'saving', 'cause' => 'other', 'about' => 'invented', 'cause_key' => 'other|invented', 'title' => 'Invented', 'stage' => 'discovered', 'areas' => '[]', 'options' => '[]', 'needs' => '[]', 'until_day' => '2026-12-31', 'from_day' => '2026-12-01']
                + array_fill_keys(['titled', 'currency', 'measure', 'asked_by', 'approval_id', 'approved_by', 'approved_at', 'done_on', 'done_by', 'done_note', 'look_on', 'outcome', 'lesson', 'lesson_language', 'lesson_state', 'lesson_by', 'lesson_read_by', 'lesson_read_at', 'joined_to_id', 'ended_at', 'ended_by', 'ended_why'], null),
            'enterprise_improvement_links' => ['kind' => 'project', 'area' => null, 'holds' => false],
            'enterprise_improvement_steps' => ['what' => 'opened', 'stage' => 'discovered', 'with' => '{}'],
            'enterprise_improvement_overlaps' => ['first_id' => $made['enterprise_improvements']['id'], 'second_id' => DB::table('enterprise_improvements')->insertGetId(['about' => 'another', 'cause_key' => 'other|another'] + array_diff_key($made['enterprise_improvements'], ['id' => null])), 'state' => 'asked', 'seen_by' => 'same_thing'] + array_fill_keys(['share', 'why', 'said_by', 'said_at'], null),
            'enterprise_values' => ['kind' => 'estimated', 'version' => 1, 'amount_from' => 1, 'amount_to' => 1, 'currency' => 'KWD', 'cost' => null, 'from_day' => '2026-12-01', 'until_day' => '2026-12-31', 'ground' => '{}'] + array_fill_keys(['moved_at', 'moved_to', 'ended_at'], null),
            'enterprise_leaks' => ['kind' => 'bill_unpaid', 'reason' => 'timing', 'state' => 'explained', 'currency' => 'KWD', 'expected' => 1, 'observed' => 0, 'exposure' => 1, 'evidence' => '{}', 'about_origin' => 'odoo:1'] + array_fill_keys(['connect_source_id', 'suspected_at', 'suspected', 'recovered', 'recovered_at', 'closed_at', 'approval_id', 'accepted_by', 'why'], null),
            'enterprise_dependencies' => ['on_essential_id' => DB::table('enterprise_essentials')->insertGetId(['key' => 'the-other-one'] + array_diff_key($made['enterprise_essentials'], ['id' => null])), 'how' => 'needs'],
            'enterprise_procedures' => ['needs' => '[]'],
            'enterprise_procedure_versions' => ['needs' => '[]', 'text' => 'An invented way of doing it.'],
            'enterprise_processes' => ['process' => 'fulfilment', 'version' => 1, 'state' => 'proposed', 'definition' => '{}'] + array_fill_keys(['approved_by', 'approved_at', 'approval_id', 'ended_by', 'ended_at'], null),
            'enterprise_targets' => ['process' => 'fulfilment', 'measure' => 'hours', 'version' => 1, 'state' => 'proposed', 'value' => 24, 'from_day' => '2027-01-01'] + array_fill_keys(['currency', 'was', 'was_from', 'was_to', 'until_day'], null) + array_fill_keys(['approved_by', 'approved_at', 'approval_id', 'ended_by', 'ended_at'], null),
            'enterprise_target_exceptions' => ['from_day' => '2027-01-01', 'until_day' => '2027-01-31'] + array_fill_keys(['ended_by', 'ended_at'], null),
            'enterprise_hypotheses' => ['process' => 'fulfilment', 'state' => 'open', 'evidence' => '[]'] + array_fill_keys(['seen', 'result', 'tested_on', 'decided_by'], null),
            'enterprise_process_looks' => ['process' => 'fulfilment', 'state' => 'waiting', 'from_day' => '2027-01-01', 'to_day' => '2027-01-31'] + array_fill_keys(['told', 'told_mark', 'told_at'], null),
            default => [],
        };
    }

    /**
     * @param  array{to: string, column: string}  $lead
     * @param  array<string, array<string, mixed>>  $made
     */
    private static function ledTo(array $lead, LegalEntity $company, User $by, array $made): mixed
    {
        return match (true) {
            $lead['to'] === 'users' => $by->id,
            $lead['to'] === 'legal_entities' => $company->id,
            isset($made[$lead['to']]) => $made[$lead['to']][$lead['column']],
            default => DB::table($lead['to'])->value($lead['column']) ?? throw new \LogicException("Nothing stands in {$lead['to']}: say in ".__CLASS__.'::says() what the row leads to.'),
        };
    }

    /** @param  array{type: string, length: ?int, one_of: list<string>, is_list: bool}  $of */
    private static function word(string $seed, string $column, array $of): mixed
    {
        return match (true) {
            $of['one_of'] !== [] => $of['one_of'][0],
            str_contains($column, 'currency') => 'KWD',
            $of['type'] === 'boolean' => false,
            $of['type'] === 'jsonb' => $of['is_list'] ? '[]' : '{}',
            $of['type'] === 'date' => '2027-01-31',
            str_starts_with($of['type'], 'timestamp') => '2027-01-31 09:00:00+00',
            $of['type'] === 'uuid' => (string) Str::uuid(),
            in_array($of['type'], ['bigint', 'integer', 'smallint', 'numeric'], true) => 1,
            default => substr(hash('sha256', $seed), 0, $of['length'] ?? 64),
        };
    }

    /**
     * What every table of the center cannot do without. A column that may stay empty or fills itself is left alone.
     *
     * @return array<string, array{columns: array<string, array{type: string, length: ?int, one_of: list<string>, is_list: bool}>, leads: array<string, array{to: string, column: string}>, has_id: bool}>
     */
    private static function tables(): array
    {
        if (self::$tables !== null) {
            return self::$tables;
        }

        $tables = [];

        foreach (DB::select(<<<'SQL'
            select c.relname as "table", a.attname as "column", format_type(a.atttypid, a.atttypmod) as type, a.attnotnull and d.oid is null and a.attidentity = '' as is_needed
            from pg_attribute a join pg_class c on c.oid = a.attrelid left join pg_attrdef d on d.adrelid = c.oid and d.adnum = a.attnum
            where c.relkind in ('r', 'p') and not c.relispartition and c.relnamespace = current_schema()::regnamespace and a.attnum > 0 and not a.attisdropped order by c.relname, a.attnum
            SQL) as $one) {
            if (preg_match(self::TABLES, $one->table) !== 1) {
                continue;
            }

            $tables[$one->table] ??= ['columns' => [], 'leads' => [], 'has_id' => false];
            $tables[$one->table]['has_id'] = $tables[$one->table]['has_id'] || $one->column === 'id';

            if ($one->is_needed || $one->column === 'legal_entity_id') {
                preg_match('/^(.*?)(?:\((\d+)(?:,\d+)?\))?((?: with(?:out)? time zone)?)$/', $one->type, $type);
                $tables[$one->table]['columns'][$one->column] = ['type' => $type[1].$type[3], 'length' => str_starts_with($one->type, 'char') ? (int) $type[2] : null, 'one_of' => [], 'is_list' => false];
            }
        }

        foreach (DB::select(<<<'SQL'
            select t.relname as "table", k.contype as kind, pg_get_constraintdef(k.oid) as says, f.relname as leads,
                (select string_agg(a.attname, ',' order by at) from unnest(k.conkey) with ordinality as u(num, at) join pg_attribute a on a.attrelid = k.conrelid and a.attnum = u.num) as columns,
                (select string_agg(a.attname, ',' order by at) from unnest(k.confkey) with ordinality as u(num, at) join pg_attribute a on a.attrelid = k.confrelid and a.attnum = u.num) as theirs
            from pg_constraint k join pg_class t on t.oid = k.conrelid left join pg_class f on f.oid = k.confrelid where k.contype in ('c', 'f')
            SQL) as $one) {
            if (! isset($tables[$one->table])) {
                continue;
            }

            $columns = explode(',', (string) $one->columns);

            if ($one->kind === 'f') {
                foreach (array_combine($columns, explode(',', (string) $one->theirs)) as $column => $theirs) {
                    if ($column !== 'legal_entity_id') {
                        $tables[$one->table]['leads'][$column] = ['to' => $one->leads, 'column' => $theirs];
                    }
                }
            } elseif (count($columns) === 1 && isset($tables[$one->table]['columns'][$columns[0]])) {
                $its = &$tables[$one->table]['columns'][$columns[0]];
                $its['one_of'] = preg_match('/= ANY \(+ARRAY\[(.*?)\]/', $one->says, $list) === 1 && preg_match_all("/'([^']*)'/", $list[1], $words) > 0 ? $words[1] : $its['one_of'];
                $its['is_list'] = $its['is_list'] || str_contains($one->says, "'array'");
                unset($its);
            }
        }

        return self::$tables = $tables;
    }
}
