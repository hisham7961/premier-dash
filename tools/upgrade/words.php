<?php

declare(strict_types=1);

/**
 * Put one record for every word of this release into the tables an older release has as well.
 *
 *   php tools/upgrade/words.php DATABASE
 *
 * The question behind an approval, the kind of a piece of work, what a notice is about, the name of a report,
 * of a part of a dashboard, of a specialist and of a guardian: the database takes any word there, and an older release meets
 * them once this one has written. The words are read from this release, so one that comes later is among them.
 * The schema has to be this release's, and its new tables have to hold records already.
 */
use App\Domain\Ai\Agents\AgentRegistry;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Dashboards\WidgetKind;
use App\Domain\Legal\Work\TaskSubjects;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Strategy\Guard\Guardians;
use App\Models\StrategyRemedy;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;

[, $database] = $argv + [1 => ''];

if (! str_contains($database, 'rehearsal')) {
    fwrite(STDERR, "{$database} is not named as a rehearsal.\n");
    exit(1);
}

$backend = getenv('BACKEND') ?: __DIR__.'/../../backend';
require $backend.'/vendor/autoload.php';
$app = require $backend.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
restore_exception_handler();
config(['database.connections.pgsql.database' => $database, 'logging.default' => 'null']);
DB::purge('pgsql');

$owner = (int) (DB::table('users')->where('is_owner', true)->min('id') ?? DB::table('users')->min('id'));
$entity = (int) DB::table('legal_entities')->min('id');
$times = ['created_at' => now(), 'updated_at' => now()];
$ofEntity = ['scope_kind' => 'legal_entity', 'legal_entity_id' => $entity];
$wrote = [];

DB::transaction(static function () use ($app, $owner, $entity, $times, $ofEntity, &$wrote): void {
    foreach (ApprovalOperation::keys() as $n => $key) {
        $asked = ['operation' => $key, 'payload' => '{}', 'payload_digest' => hash('sha256', $key), 'requested_by' => $owner, 'requested_at' => now()] + $ofEntity + $times;
        DB::table('approvals')->insert($asked + ['status' => 'pending']);
        DB::table('approvals')->insert(['payload_digest' => hash('sha256', $key.$n)] + $asked + ['status' => 'approved', 'decided_by' => $owner, 'decided_at' => now()]);
    }

    $subjects = $app->make(TaskSubjects::class);
    $about = (new ReflectionProperty($subjects, 'about'))->getValue($subjects);

    foreach ($about as $kind => $named) {
        $class = Relation::getMorphedModel($named) ?? $named;
        $record = DB::table((new $class)->getTable())->min((new $class)->getKeyName());
        // In a database in use there may be such a piece of work already.
        DB::table('tasks')->insertOrIgnore(['kind' => $kind, 'title' => 'Invented', 'subject_type' => $record === null ? null : $named, 'subject_id' => $record, 'state' => 'open', 'origin' => 'person'] + $ofEntity + $times);
    }

    foreach (NotificationTypes::keys() as $type) {
        DB::table('notifications')->insertOrIgnore(['user_id' => $owner, 'type' => $type, 'title' => 'Invented', 'dedupe_key' => 'rehearsal:'.$type, 'legal_entity_id' => $entity] + $times);
        DB::table('notification_rules')->insertOrIgnore(['user_id' => $owner, 'type' => $type] + $times);
    }

    foreach (ReportCatalogue::ids() as $report) {
        DB::table('report_exports')->insertOrIgnore(['user_id' => $owner, 'report_key' => $report, 'format' => 'csv', 'filters' => '{}', 'download_token' => hash('sha256', $report)] + $times);
    }

    $agents = AgentRegistry::keys();
    $conversation = DB::table('ai_conversations')->insertGetId(['user_id' => $owner, 'title' => 'Invented', 'company_ids' => '[]'] + $times);

    foreach ($agents as $agent) {
        DB::table('ai_messages')->insert(['ai_conversation_id' => $conversation, 'role' => 'assistant', 'content' => 'Invented', 'company_ids' => '[]', 'agent_key' => $agent, 'task' => $agent, 'created_at' => now()]);
    }

    $widgets = array_map(static fn (string $kind): array => ['id' => $kind, 'kind' => $kind, 'width' => 1, 'height' => 1], array_keys(WidgetKind::catalogue()));
    DB::table('dashboards')->insert(['user_id' => $owner, 'name' => 'Invented', 'widgets' => json_encode($widgets, JSON_THROW_ON_ERROR)] + $times);

    // One more like a record there is, with other words. What fill.php invented obeys the database already.
    $like = static fn (string $table, array $but, int $of = 0): int => (int) DB::selectOne("insert into {$table} select one.* from {$table} it, jsonb_populate_record(null::{$table}, to_jsonb(it) || ?::jsonb || jsonb_build_object('id', nextval(pg_get_serial_sequence('{$table}', 'id')))) one
        where it.id = coalesce(nullif(?, 0), (select min(id) from {$table})) returning id", [json_encode($but, JSON_THROW_ON_ERROR), $of])->id;
    $matter = DB::table('strategy_incidents')->orderBy('id')->first();

    foreach (Guardians::CONNECTED as $guardian) {
        $watch = ['guardian' => $guardian, 'legal_entity_id' => $matter->legal_entity_id];
        // In a database in use it may stand there already.
        $of = ['guardian_id' => DB::table('strategy_guardians')->where($watch)->value('id') ?? $like('strategy_guardians', $watch)] + $watch;
        $run = $like('strategy_guard_runs', ['slot' => 'words-'.$guardian] + $of);
        $its = $like('strategy_incidents', ['key' => hash('sha256', $guardian), 'verdict' => 'not_worth_it'] + $of, (int) $matter->id);
        $like('strategy_findings', ['incident_id' => $its, 'run_id' => $run, 'legal_entity_id' => $matter->legal_entity_id]);
        $like('strategy_incident_steps', ['incident_id' => $its, 'legal_entity_id' => $matter->legal_entity_id, 'step' => 'part_new']);
        DB::table('tasks')->insert(['kind' => 'strategy.guard.remedy', 'title' => 'Invented', 'subject_type' => StrategyRemedy::class, 'subject_id' => $like('strategy_remedies', ['incident_id' => $its, 'legal_entity_id' => $matter->legal_entity_id, 'approval_id' => null, 'task_id' => null]),
            'state' => 'open', 'origin' => 'person', 'scope_kind' => 'legal_entity', 'legal_entity_id' => $matter->legal_entity_id] + $times);
    }

    // An older guardian's matter that somebody closed with a word that is new.
    $like('strategy_incidents', ['key' => hash('sha256', 'judged'), 'verdict' => 'not_worth_it', 'parts' => null], (int) $matter->id);

    // Figures of this release where people plan, aim and ask. The release before knows none of these names.
    $company = DB::table('companies')->min('id');
    $figure = 'store_sales';
    $period = ['period_type' => 'month', 'period_start' => '2026-12-01', 'period_end' => '2026-12-31'];
    DB::table('budget_plans')->insert(['company_id' => $company, 'name' => 'Invented', 'measure' => $figure, 'scope' => 'company', 'member_key' => '', 'fiscal_year' => 2026, 'cadence' => 'monthly', 'amount' => 1200, 'currency_code' => 'KWD'] + $times);
    DB::table('budgets')->insert(['company_id' => $company, 'measure' => $figure, 'scope' => 'company', 'member_key' => '', 'amount' => 100, 'currency_code' => 'KWD'] + $period + $times);
    DB::table('sales_targets')->insert(['company_id' => $company, 'metric' => $figure, 'target_amount' => 100, 'currency_code' => 'KWD'] + $period + $times);

    foreach (['{"metrics": ["store_sales"], "range": "last_30_days"}' => 'analysis', '{"report": "enterprise_view", "range": "last_30_days"}' => 'report'] as $definition => $kind) {
        $saved = DB::table('saved_analyses')->insertGetId(['user_id' => $owner, 'name' => 'Invented', 'kind' => $kind, 'definition' => $definition, 'definition_version' => 1] + $times);
        DB::table('report_schedules')->insert(['user_id' => $owner, 'name' => 'Invented '.$kind, 'saved_report_id' => $saved, 'definition' => $definition, 'definition_version' => 1, 'format' => 'pdf', 'cadence' => 'daily', 'hour' => 7] + $times);
    }

    $wrote = ['questions' => count(ApprovalOperation::keys()), 'kinds of work' => count($about), 'notices' => count(NotificationTypes::keys()),
        'reports' => count(ReportCatalogue::ids()), 'specialists' => count($agents), 'parts of a dashboard' => count($widgets), 'guardians' => count(Guardians::CONNECTED)];
});

echo '   one record for each of ', implode(', ', array_map(static fn (string $what, int $n): string => "{$n} {$what}", array_keys($wrote), $wrote)), "\n";
