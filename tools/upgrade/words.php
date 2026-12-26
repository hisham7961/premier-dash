<?php

declare(strict_types=1);

/**
 * Put one record for every word of this release into the tables an older release has as well.
 *
 *   php tools/upgrade/words.php DATABASE
 *
 * The question behind an approval, the kind of a piece of work, what a notice is about, the name of a report,
 * of a part of a dashboard and of a specialist: the database takes any word there, and an older release meets
 * them once this one has written. The words are read from this release, so one that comes later is among them.
 * The schema has to be this release's, and its new tables have to hold records already.
 */
use App\Domain\Ai\Agents\AgentRegistry;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Dashboards\WidgetKind;
use App\Domain\Legal\Work\TaskSubjects;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Reporting\Definition\ReportCatalogue;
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
        DB::table('tasks')->insert(['kind' => $kind, 'title' => 'Invented', 'subject_type' => $record === null ? null : $named, 'subject_id' => $record, 'state' => 'open', 'origin' => 'person'] + $ofEntity + $times);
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

    $wrote = ['questions' => count(ApprovalOperation::keys()), 'kinds of work' => count($about), 'notices' => count(NotificationTypes::keys()),
        'reports' => count(ReportCatalogue::ids()), 'specialists' => count($agents), 'parts of a dashboard' => count($widgets)];
});

echo '   one record for each of ', implode(', ', array_map(static fn (string $what, int $n): string => "{$n} {$what}", array_keys($wrote), $wrote)), "\n";
