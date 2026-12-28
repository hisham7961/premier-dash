<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Legal\Work\TaskSubjects;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Platform\Upgrade\WordsOfThisRelease;
use App\Domain\Platform\Upgrade\WorkSetAside;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Jobs\Workforce\FollowAProject;
use App\Models\Permission;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceDeployment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkInAnOffice;
use Tests\TestCase;

/**
 * While V5 runs on this schema it finds nothing of the workforce center in a table it reads, and when
 * this one returns everything is there as it was: with its office, its companies and its state, and no right that went.
 */
final class WhatTheOlderReleaseIsNotShownTest extends TestCase
{
    use RefreshDatabase;
    use WorkInAnOffice;

    /** A lane of its own, because Redis is shared by whatever else runs on the machine. */
    private const LANE = 'there-and-back-test';

    /**
     * Where the center stands on, and why it is shown to nobody there: the trail, of which nothing is ever taken away; the
     * money that was spent and its limits, which count and are not listed; the switch; and times that were taken.
     */
    private const STAYS = ['audit_logs', 'ai_spend', 'ai_budgets', 'app_settings', 'work_turns', 'users', 'legal_entities', 'companies'];

    /** Tables no piece of V7 has put a word in. A piece that brings the first takes its own out. The list is empty when the last one is there. */
    private const NOTHING_NEW_YET = [];

    private WorkforceDeployment $layla;

    protected function setUp(): void
    {
        parent::setUp();
        config(['horizon.defaults' => ['one' => ['queue' => [self::LANE]]]]);
        $this->mock(MasterSupervisorRepository::class)->shouldReceive('all')->andReturn([]);
        $this->openTheWork();
        $this->inUse();
    }

    #[Test]
    public function nothing_of_the_center_stands_in_a_table_the_older_release_reads_and_all_of_it_comes_back(): void
    {
        // Once before, so that what an upgrade works out by itself stands already.
        $this->artisan('premier:upgrade')->assertSuccessful();
        $before = $this->records();
        $this->assertNotSame([], $this->saidIn($before));

        $this->artisan('premier:before-older-release --to=v5')->expectsOutputToContain('Nothing was changed')->assertSuccessful();
        $this->assertSame($before, $this->records());

        $this->artisan('premier:before-older-release --to=v5 --write')->assertSuccessful();
        $this->assertSame([], $this->saidIn($this->records()));
        // The release before has a table for its own way back, and empties it into its lists when it is brought up.
        $this->assertSame(0, DB::table('tasks_set_aside')->count());

        $this->artisan('premier:before-older-release --to=v5 --write')->expectsOutputToContain('Set aside: 0')->assertSuccessful();
        $this->artisan('premier:upgrade')->doesntExpectOutputToContain('Permissions added')->assertSuccessful();

        foreach ($this->records() as $table => $rows) {
            $this->assertSame($before[$table] ?? null, $rows, $table);
        }

        // The keys that were lifted hold again.
        $this->assertSame(5, DB::table('pg_constraint')->where('contype', 'f')->whereRaw("confrelid = 'approvals'::regclass and conrelid::regclass::text like 'workforce\\_%'")->count());
        $this->assertSame(0, DB::table(WorkSetAside::TABLE)->count());
        $this->artisan('premier:upgrade')->assertSuccessful();
    }

    #[Test]
    public function older_work_an_employee_closed_is_closed_by_a_person_there_and_by_the_employee_here(): void
    {
        $this->artisan('premier:before-older-release --to=v5 --write')->assertSuccessful();
        $there = DB::table('tasks')->where('title', 'Closed by an employee')->first();
        $this->assertSame([(int) $this->owner->id, null, 'schedule'], [(int) $there->completed_by, $there->completed_by_deployment_id, $there->origin]);
        // Somebody opens the other one again meanwhile, and that holds.
        DB::table('tasks')->where('title', 'Closed as well')->update(['state' => Task::OPEN, 'completed_by' => null, 'completed_at' => null]);

        $this->artisan('premier:upgrade')->assertSuccessful();
        $here = DB::table('tasks')->where('title', 'Closed by an employee')->first();
        $this->assertSame([null, (int) $this->layla->id, 'workforce'], [$here->completed_by, (int) $here->completed_by_deployment_id, $here->origin]);
        $opened = DB::table('tasks')->where('title', 'Closed as well')->first();
        $this->assertSame([Task::OPEN, null, null], [$opened->state, $opened->completed_by, $opened->completed_by_deployment_id]);
    }

    #[Test]
    public function a_right_comes_back_only_to_an_account_that_stands_as_it_stood(): void
    {
        $permission = (int) Permission::query()->where('key', P::WORKFORCE_VIEW)->valueOrFail('id');
        $of = static fn (User $person, string $table): array => DB::table($table)->where('user_id', $person->id)->where('permission_id', $permission)->get()->all();
        $people = [$this->insider, $this->half];
        $company = (int) DB::table('legal_entity_companies')->where('legal_entity_id', $this->ours->id)->value('company_id');

        foreach ($people as $person) {
            DB::table('permission_user')->insertOrIgnore(['user_id' => $person->id, 'permission_id' => $permission, 'granted' => true]);
            DB::table('user_company_access')->insertOrIgnore(['user_id' => $person->id, 'company_id' => $company]);
            DB::table('user_company_permissions')->insert(['user_id' => $person->id, 'permission_id' => $permission, 'company_id' => $company, 'granted_by' => $this->owner->id, 'purpose' => 'For the month', 'starts_at' => now()]);
        }

        $this->artisan('premier:before-older-release --to=v5 --write')->assertSuccessful();
        $this->assertSame([], $of($this->insider, 'permission_user'));

        // While the older release runs, one of the two is shut out.
        DB::table('users')->where('id', $this->half->id)->update(['is_active' => false]);
        DB::table('user_company_access')->where('user_id', $this->half->id)->delete();
        $this->artisan('premier:upgrade')->expectsOutputToContain('not given again')->assertSuccessful();

        $this->assertCount(1, $of($this->insider, 'permission_user'));
        $this->assertNull($of($this->insider, 'user_company_permissions')[0]->revoked_at);
        $this->assertSame([], $of($this->half, 'permission_user'));
        $this->assertNotNull($of($this->half, 'user_company_permissions')[0]->revoked_at);
    }

    #[Test]
    public function what_hung_on_a_record_that_went_meanwhile_does_not_come_back(): void
    {
        $mixed = (int) DB::table('ai_conversations')->where('title', 'Both')->value('id');
        $this->artisan('premier:before-older-release --to=v5 --write')->assertSuccessful();
        $this->assertSame(['And our sales?', 'They rose.'], DB::table('ai_messages')->where('ai_conversation_id', $mixed)->orderBy('id')->pluck('content')->all());
        $this->assertSame(0, DB::table('ai_conversations')->where('title', 'With Layla')->count());
        $this->assertNull(DB::table('strategy_decisions')->where('question', 'About the talk')->value('ai_conversation_id'));
        DB::table('ai_conversations')->where('id', $mixed)->delete();

        $this->artisan('premier:upgrade')->assertSuccessful();
        $this->assertSame(0, DB::table('ai_messages')->where('ai_conversation_id', $mixed)->count());
        $talk = DB::table('ai_conversations')->where('title', 'With Layla')->value('id');
        $this->assertSame(2, DB::table('ai_messages')->where('ai_conversation_id', $talk)->count());
        $this->assertSame($talk, DB::table('strategy_decisions')->where('question', 'About the talk')->value('ai_conversation_id'));
    }

    #[Test]
    public function a_job_of_the_center_waits_out_of_its_lane_and_every_other_stays_in_it(): void
    {
        $queue = Queue::connection('redis');
        $queue->clear(self::LANE);

        try {
            $queue->pushOn(self::LANE, new FollowAProject(7));
            $queue->laterOn(self::LANE, 600, new FollowAProject(8));
            $queue->pushRaw('{"uuid":"a","id":"a","displayName":"App\\\\Jobs\\\\RunReportExport","data":{"commandName":"App\\\\Jobs\\\\RunReportExport"}}', self::LANE);

            $this->artisan('premier:before-older-release --to=v5 --write')->assertSuccessful();
            $this->assertSame(1, $queue->size(self::LANE));

            $this->artisan('premier:upgrade')->assertSuccessful();
            $this->assertSame(3, $queue->size(self::LANE));
        } finally {
            $queue->clear(self::LANE);
        }
    }

    /** @return array<string, array{string, list<string>}> an older release, and where nothing new has a word yet */
    public static function olderReleases(): array
    {
        return ['V6' => [WorkSetAside::TO_V6, self::NOTHING_NEW_YET], 'V5' => [WorkSetAside::TO_V5, []]];
    }

    /**
     * What this release calls by a word an older one did not know, whatever the word is.
     *
     * @param  list<string>  $nothingNew
     */
    #[Test]
    #[DataProvider('olderReleases')]
    public function every_word_that_is_new_is_among_those_that_wait(string $to, array $nothingNew): void
    {
        $read = static fn (string $file): array => json_decode((string) file_get_contents(base_path("tests/Fixtures/{$file}.json")), true, flags: JSON_THROW_ON_ERROR);
        $before = $to === WorkSetAside::TO_V6 ? array_map(array_keys(...), array_intersect_key($read('release_before')['server'], ['permissions' => 1, 'approvals' => 1, 'notices' => 1, 'reports' => 1])) : $read('words_of_v5');
        $older = $to === WorkSetAside::TO_V6 ? ['strategy.', 'workforce.'] : ['strategy.'];
        $rules = WordsOfThisRelease::in($to);
        $subjects = app(TaskSubjects::class);
        $kinds = array_keys((new \ReflectionProperty(TaskSubjects::class, 'about'))->getValue($subjects));
        $figures = array_values(array_diff(array_keys(MetricRegistry::all()), array_keys($read('release_before')['server']['metrics'])));
        // A figure that comes later is among them only once it is named there.
        $this->assertEqualsCanonicalizing($figures, WordsOfThisRelease::figures());
        $this->assertFalse(DB::selectOne("select ({$rules['saved_analyses']}) as yes from (select '{\"metrics\": [\"net_sales\"], \"names\": {\"received\": 1}}'::jsonb as definition) saved_analyses")->yes);
        $new = [
            'permissions' => ['key', array_diff(array_keys(P::catalogue()), $before['permissions'])],
            'approvals' => ['operation', array_diff(ApprovalOperation::keys(), $before['approvals'])],
            'notifications' => ['type', array_diff(NotificationTypes::keys(), $before['notices'])],
            'report_exports' => ['report_key', [...array_diff(ReportCatalogue::ids(), $before['reports']), 'enterprise_view', ...($to === WorkSetAside::TO_V6 ? [] : ['workforce_result', 'workforce_costs'])]],
            'report_schedules' => ['definition', ['{"report": "enterprise_view"}']],
            'budget_plans' => ['measure', $figures], 'budgets' => ['measure', $figures], 'sales_targets' => ['metric', $figures],
            'saved_analyses' => ['definition', ['{"report": "enterprise_view"}', ...array_map(static fn (string $figure): string => json_encode(['metrics' => ['net_sales', $figure]], JSON_THROW_ON_ERROR), $figures)]],
            'tasks' => ['kind', array_filter($kinds, static fn (string $kind): bool => str_contains($kind, '.') && ! Str::startsWith($kind, $older))],
        ];

        foreach ($new as $table => [$column, $words]) {
            $this->assertSame(in_array($table, $nothingNew, true), $words === [], $table);
            // Asked of the condition itself, over a row that says nothing but that word.
            $names = ['key' => null, 'measure' => null, 'metric' => null, 'definition' => null, 'saved_report_id' => null, 'operation' => null, 'type' => null, 'report_key' => null, 'kind' => null, 'scope_kind' => 'legal_entity', 'deep_link' => null, 'subject_type' => null, 'subject_id' => null, 'also_requires' => '[]'];

            foreach ($words as $word) {
                $row = [$column => $word] + $names;
                $found = DB::selectOne("select ({$rules[$table]}) as yes from (select ".implode(', ', array_map(static fn (string $name): string => '?::'.(['definition' => 'jsonb', 'subject_id' => 'bigint'][$name] ?? 'text')." as \"{$name}\"", array_keys($row))).") {$table}", array_values($row));
                $this->assertTrue($found->yes, "{$table}: {$word}");
            }
        }
    }

    /** Two offices of companies and one of a group, with records in each of the older tables. */
    private function inUse(): void
    {
        $this->layla = $this->employ($this->oursOffice);
        $noor = $this->employ($this->groupOffice);

        foreach (WorkforceDeployment::STATES as $state) {
            $this->employ($this->twoBooksOffice, state: $state);
        }

        $this->given($this->layla);
        $this->given($noor, ['title' => 'For the group'], in: $this->groupOffice);
        $entity = (int) $this->ours->id;
        $times = ['created_at' => now(), 'updated_at' => now()];

        foreach (['Closed by an employee', 'Closed as well'] as $title) {
            DB::table('tasks')->insert(['kind' => 'general', 'title' => $title, 'scope_kind' => Task::SCOPE_LEGAL_ENTITY, 'legal_entity_id' => $entity, 'state' => Task::DONE, 'origin' => 'workforce', 'completed_at' => now(),
                'created_by' => $this->owner->id, 'completed_by_deployment_id' => $this->layla->id, 'workforce_office_id' => $this->oursOffice->id] + $times);
        }

        $asked = ['payload' => '{}', 'requested_by' => $this->insider->id, 'requested_at' => now()] + $times;

        foreach (['pending', 'approved'] as $status) {
            $id = DB::table('approvals')->insertGetId(['operation' => ApprovalOperation::WORKFORCE_VERSION_APPROVE, 'payload_digest' => hash('sha256', $status), 'status' => $status, 'scope_kind' => 'legal_entity', 'legal_entity_id' => $entity]
                + ($status === 'approved' ? ['decided_by' => $this->owner->id, 'decided_at' => now()] : []) + $asked);
            DB::table('approval_events')->insert(['approval_id' => $id, 'action' => 'requested', 'to_status' => $status, 'payload_digest' => hash('sha256', $status), 'occurred_at' => now()]);
            // A table of the center holds its number, and the database would not let it go.
            DB::table('workforce_grants')->insert(['office_id' => $this->oursOffice->id, 'deployment_id' => $this->layla->id, 'permissions' => json_encode([P::REPORTS_VIEW]), 'purpose' => 'Count', 'because' => 'Once', 'state' => 'asked',
                'ends_at' => now()->addDays(3), 'asked_by' => $this->insider->id, 'asked_at' => now(), 'approval_id' => $id] + $times);
        }

        DB::table('approvals')->insert(['operation' => ApprovalOperation::WORKFORCE_GRANT_GIVE, 'payload_digest' => hash('sha256', 'office'), 'status' => 'pending', 'scope_kind' => 'office', 'workforce_office_id' => $this->groupOffice->id] + $asked);

        foreach ([NotificationTypes::WORKFORCE_GIVEN => '/workforce/work/1', NotificationTypes::LEGAL_APPROVAL_PENDING => '/workforce/approvals?office=1'] as $type => $leads) {
            $notice = DB::table('notifications')->insertGetId(['user_id' => $this->insider->id, 'type' => $type, 'title' => 'Work', 'deep_link' => $leads, 'dedupe_key' => $type, 'legal_entity_id' => $entity] + $times);
            DB::table('notification_deliveries')->insert(['notification_id' => $notice, 'channel' => 'push', 'driver' => 'null', 'outcome' => 'accepted', 'attempted_at' => now()]);
        }

        DB::table('notification_rules')->insert(['user_id' => $this->insider->id, 'type' => NotificationTypes::WORKFORCE_DAY] + $times);
        $file = DB::table('report_exports')->insertGetId(['user_id' => $this->insider->id, 'report_key' => 'enterprise_view', 'format' => 'pdf', 'filters' => '{}', 'download_token' => Str::random(40)] + $times);
        DB::table('report_exports')->insert(['user_id' => $this->insider->id, 'report_key' => 'workforce_result', 'format' => 'pdf', 'filters' => '{}', 'download_token' => Str::random(40)] + $times);

        foreach (['enterprise_view', 'executive'] as $report) {
            DB::table('report_schedules')->insert(['user_id' => $this->insider->id, 'name' => $report, 'definition' => json_encode(['report' => $report]), 'definition_version' => 1, 'format' => 'pdf', 'cadence' => 'daily', 'hour' => 7,
                'last_export_id' => $report === 'enterprise_view' ? $file : null] + $times);
        }

        $talk = $this->talk('With Layla', ['workforce_employee' => ['How is the count?', 'It is done.']]);
        $this->talk('Both', ['workforce_employee' => ['Layla, is it done?', 'Yes.'], 'analytics.view' => ['And our sales?', 'They rose.']]);
        DB::table('strategy_decisions')->insert(['legal_entity_id' => $entity, 'kind' => 'other', 'question' => 'About the talk', 'ai_conversation_id' => $talk] + $times);
    }

    /** @param  array<string, array{0: string, 1: string}>  $asked */
    private function talk(string $title, array $asked): int
    {
        $talk = (int) DB::table('ai_conversations')->insertGetId(['user_id' => $this->insider->id, 'title' => $title, 'company_ids' => '[]', 'created_at' => now(), 'updated_at' => now()]);

        foreach ($asked as $about => [$question, $answer]) {
            foreach (['user' => $question, 'assistant' => $answer] as $role => $said) {
                DB::table('ai_messages')->insert(['ai_conversation_id' => $talk, 'role' => $role, 'content' => $said, 'company_ids' => '[]', 'asked_about' => $role === 'user' ? json_encode(['kind' => $about]) : null, 'created_at' => now()]);
            }
        }

        return $talk;
    }

    /** @return array<string, list<string>> every record of every table that is not the center's own, as the database writes it */
    private function records(): array
    {
        $records = [];

        foreach (DB::table('information_schema.tables')->whereRaw("table_schema = current_schema() and table_type = 'BASE TABLE'")->orderBy('table_name')->pluck('table_name') as $table) {
            if (! in_array($table, ['migrations', 'audit_logs', 'audit_seals', WorkSetAside::TABLE, WorkSetAside::OF_V6], true)) {
                $records[$table] = DB::table($table)->selectRaw("to_jsonb(\"{$table}\") as said")->pluck('said')->sort()->values()->all();
            }
        }

        return $records;
    }

    /**
     * @param  array<string, list<string>>  $records
     * @return list<string> the older tables in which a word of the center stands
     */
    private function saidIn(array $records): array
    {
        $said = [];

        foreach ($records as $table => $rows) {
            if (preg_match('/^(workforce|enterprise|connect|fabric)_/', $table) !== 1 && ! in_array($table, self::STAYS, true)
                && array_any($rows, static fn (string $row): bool => preg_match('/workforce|enterprise[._]/i', (string) preg_replace('/"workforce_\w+": (null|\d+)/', '', $row)) === 1)) {
                $said[] = $table;
            }
        }

        return $said;
    }
}
