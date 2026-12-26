<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Events\EventType;
use App\Domain\Workforce\Events\OfficeEvent;
use App\Domain\Workforce\Events\OfficeEvents;
use App\Domain\Workforce\Office\Seats;
use App\Domain\Workforce\Offices\OfficeNotice;
use App\Domain\Workforce\Offices\OfficeTrail;
use App\Domain\Workforce\Staff\Terms;
use App\Domain\Workforce\Work\WorkResult;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceOffice;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Offices whose every table is filled, with the same names, looks, titles and words in each.
 *
 * The records of one office get their numbers from the same place on in every table, as `FillsTheCenter` does it
 * for a company: a number of an address leads to a record of that office whichever table it is looked up in. What
 * a table asks for is read from the catalogue of the database, and `ofItsOwn()` says only what that cannot know. So a
 * table added tomorrow is filled tomorrow, or the filling says which one it could not fill.
 */
trait FillsEveryOffice
{
    use FillsTheCenter;
    use WorkforceWorld;

    /** Of the installation or of the office itself, so no row of them is made for an office here. */
    private const OF_NO_OFFICE = [
        'workforce_offices' => 'the office itself',
        'workforce_office_members' => 'made with the office, and never changed',
        'workforce_skills' => 'the skills of the installation',
        'workforce_public_knowledge' => 'what is known to everybody',
    ];

    /** @var array<int, array<string, int>> the first row of each table, by office */
    private array $rowOf = [];

    /**
     * @param  int  $from  the numbers of its records begin after this one, in every table
     * @param  WorkforceEmployee|null  $shared  somebody who works in other offices as well and does all the work here
     * @param  User|null  $by  whoever asked for all of it; the owner of the installation answered
     */
    private function fillOffice(WorkforceOffice $office, int $from, ?User $by = null, string $word = 'Invented', ?WorkforceEmployee $shared = null): void
    {
        $by ??= $this->insider;

        $numbered = ['tasks', ...array_keys(self::tablesOfOffices())];

        // A sequence keeps its place when the rows of a test are taken back: the next test begins where this one did.
        if ($this->rowOf === []) {
            $before = array_map(static fn (string $table): int => (int) DB::table($table)->max('id'), array_combine($numbered, $numbered));
            array_unshift($this->beforeApplicationDestroyedCallbacks, static function () use ($before): void {
                foreach ($before as $table => $last) {
                    DB::statement("select setval(pg_get_serial_sequence('{$table}', 'id'), ".($last + 1).')');
                }
            });
        }

        foreach ($numbered as $table) {
            DB::statement("select setval(pg_get_serial_sequence('{$table}', 'id'), {$from})");
        }

        $this->rowOf[$office->id] = [];
        // A colleague first, who looks at what the first one makes.
        $worker = $this->employ($office, ['skills' => [], 'permissions' => [], 'instructions' => $word], ['about_en' => $word, 'about_ar' => $word, 'template_key' => 'financial_analyst', 'template_version' => 1], $shared);
        $colleague = $this->employ($office, [], ['name_en' => 'Omar', 'name_ar' => 'عمر', 'title_en' => 'Reviewer', 'title_ar' => 'مراجع']);
        $draft = $this->employ($office, [], ['name_en' => 'Sara', 'name_ar' => 'سارة'], state: WorkforceDeployment::DRAFT);
        $order = $this->order($office, $worker, ['expected_outcome' => $word, 'purpose' => $word, 'stage' => 'in_review'], $by);
        $this->order($office, $worker, ['purpose' => $word, 'stage' => 'needs_answer', 'stage_reason' => 'costs_are_missing', 'stage_note' => $word], $by);
        $this->order($office, $colleague, ['purpose' => $word, 'stage' => 'planned'], $by);
        $this->rowOf[$office->id] = [
            'workforce_employees' => (int) $worker->employee_id, 'workforce_deployments' => (int) $worker->id,
            'workforce_deployment_versions' => (int) $worker->version_id, 'workforce_orders' => (int) $order->id, 'colleague' => (int) $colleague->id, 'draft' => (int) $draft->id,
        ];

        $this->pastTheDoors(function () use ($office, $by, $word, $worker, $order): void {
            app(Seats::class)->settle($office->refresh(), 'a_test');
            app(OfficeTrail::class)->write('workforce.order.given', $office, $order, $by, ['note' => $word]);

            foreach (EventType::cases() as $type) {
                DB::transaction(fn () => app(OfficeEvents::class)->tell($office, new OfficeEvent(
                    $type, Actor::person($by), deployment: (int) $worker->id, order: (int) $order->id, facts: [],
                )));
            }
        });

        $this->rowOf[$office->id]['workforce_events'] = (int) DB::table('workforce_events')->where('office_id', $office->id)->min('id');

        foreach (array_keys(self::tablesOfOffices()) as $table) {
            $this->firstOf($table, $office, $by, $word);
        }

        foreach (array_diff(ApprovalOperation::OF_THE_WORKFORCE, [ApprovalOperation::WORKFORCE_VERSION_APPROVE]) as $operation) {
            $this->write('approvals', ['operation' => $operation] + $this->ofItsOwn('approvals', $office, $by, $word), $office, $by, $word);
        }
    }

    /** One notice of every kind the workforce gives, to everybody the office is open to. */
    private function tellOf(WorkforceOffice $office, string $word = 'Invented', string $mark = 'one'): void
    {
        $this->pastTheDoors(static function () use ($office, $word, $mark): void {
            foreach (OfficeNotice::whoHolds($office, [Permissions::WORKFORCE_VIEW]) as $person) {
                foreach (self::noticesOfTheWorkforce() as $type) {
                    app(OfficeNotice::class)->tell($office, $person, $type, "filled:{$mark}:{$office->id}:{$type}", ['en' => $word, 'ar' => $word], ['en' => $word, 'ar' => $word], '/workforce/work');
                }
            }
        });
    }

    /** @return list<string> */
    private static function noticesOfTheWorkforce(): array
    {
        return array_keys(array_filter(NotificationTypes::catalogue(), static fn (array $its): bool => str_starts_with((string) $its['permission'], 'workforce.')));
    }

    /** @return list<int> */
    private function companiesOf(WorkforceOffice $office): array
    {
        return DB::table('workforce_office_members')->where('office_id', $office->id)->orderBy('legal_entity_id')->pluck('legal_entity_id')->map(intval(...))->all();
    }

    private function firstOf(string $table, WorkforceOffice $office, User $by, string $word): int
    {
        return $this->rowOf[$office->id][$table] ??= $this->write($table, $this->ofItsOwn($table, $office, $by, $word), $office, $by, $word);
    }

    /** @param  array<string, mixed>  $row */
    private function write(string $table, array $row, WorkforceOffice $office, User $by, string $word): int
    {
        $given = [];

        foreach (self::columnsOf($table) as $name => [$type, $isNeeded, $leadsTo, $long]) {
            if (array_key_exists($name, $row)) {
                $value = $row[$name];
                $given[$name] = is_array($value) || (is_string($value) && in_array($type, ['json', 'jsonb'], true)) ? json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : $value;
            } elseif (in_array($name, ['office_id', 'workforce_office_id'], true)) {
                $given[$name] = $office->id;
            } elseif ($isNeeded) {
                $given[$name] = match (true) {
                    $leadsTo === 'users' => $by->id,
                    $leadsTo !== null => $this->firstOf($leadsTo, $office, $by, $word),
                    str_contains($name, 'digest') => hash('sha256', $word),
                    in_array($type, ['json', 'jsonb'], true) => '{}',
                    $type === 'date' => now()->toDateString(),
                    str_starts_with($type, 'timestamp') => now(),
                    in_array($type, ['int2', 'int4', 'int8', 'numeric'], true) => 1,
                    $type === 'bool' => false,
                    $type === 'bpchar' => 'KWD',
                    default => $word,
                };
            } elseif (in_array($name, ['created_at', 'updated_at'], true)) {
                $given[$name] = now();
            }

            $long !== null && is_string($given[$name] ?? null) && $given[$name] = mb_substr($given[$name], 0, $long);
        }

        try {
            return DB::transaction(static fn (): int => (int) DB::table($table)->insertGetId($given));
        } catch (QueryException $refused) {
            self::fail("{$table} is not filled: ofItsOwn() has to say what its row holds. ".mb_substr((string) ($refused->errorInfo[2] ?? ''), 0, 200));
        }
    }

    /**
     * What a row of a table has to say that its columns do not tell.
     *
     * @return array<string, mixed>
     */
    private function ofItsOwn(string $table, WorkforceOffice $office, User $by, string $word): array
    {
        $its = fn (string $other): int => $this->firstOf('workforce_'.$other, $office, $by, $word);
        $owner = (int) $this->owner->id;
        $me = (int) $by->id;
        $both = ['title_en' => $word, 'title_ar' => $word];
        $company = $this->companiesOf($office)[0];
        $result = new WorkResult(
            asked: ['title' => $word, 'purpose' => $word, 'result' => $word, 'form' => 'answer', 'plan' => 1, 'method' => null, 'period' => null, 'companies' => [], 'input' => []],
            answer: [['en' => $word, 'ar' => $word]], sources: [['part' => 'answer', 'kind' => 'report', 'id' => 'sales', 'title' => $word, 'as_of' => now()->toDateString()]],
        );

        return match ($table) {
            'ai_spend' => [
                'state' => 'settled', 'estimated_cost' => '0.400000', 'actual_cost' => '0.300000', 'cost_known' => true, 'reserved_at' => now(), 'settled_at' => now(), 'purpose' => 'workforce', 'provider' => 'invented', 'prompt_tokens' => 900, 'completion_tokens' => 90,
                'user_id' => $me, 'legal_entity_id' => null, 'module' => 'workforce', 'workforce_deployment_id' => $its('deployments'), 'workforce_order_id' => $its('orders'), 'workforce_orders' => [$its('orders')], 'workforce_run_id' => $its('runs'), 'workforce_purse_id' => $its('purses'),
                'workforce_skill' => 'profitability', 'workforce_role' => 'financial_analyst', 'workforce_department_id' => $its('departments'), 'workforce_project_id' => $its('projects'), 'workforce_projects' => [$its('projects')],
            ],
            'approvals' => ($office->isOfAGroup() ? ['scope_kind' => 'office', 'legal_entity_id' => null, 'workforce_office_id' => $office->id] : ['scope_kind' => 'legal_entity', 'legal_entity_id' => $company, 'workforce_office_id' => null]) + [
                'operation' => ApprovalOperation::WORKFORCE_VERSION_APPROVE, 'subject_type' => (new WorkforceDeployment)->getMorphClass(), 'subject_id' => $its('deployments'),
                'payload' => ['note' => $word], 'payload_digest' => str_repeat('a', 64), 'requested_by' => $me, 'request_note' => $word,
            ],
            'workforce_approvers' => ['field' => 'law'],
            'workforce_advice_taken' => ['kind' => 'train', 'did' => 'trial_begun', 'because' => [['key' => 'rework', 'count' => 3, 'of' => 10, 'share' => null, 'issue' => null, 'work' => null]], 'note' => hash('sha256', $word), 'deployment_id' => $its('deployments'), 'done_to_id' => $its('deployments')],
            'workforce_budgets' => ['scope' => 'office', 'currency' => 'USD', 'month_money' => 5, 'month_usd' => 5, 'words' => $word],
            'workforce_checks' => ['gate' => (string) Str::uuid(), 'moment' => 'after', 'state' => 'failed', 'severity' => 'minor', 'key' => 'invented', 'why' => 'figures_differ', 'list_version' => 1, 'deliverable_id' => $its('deliverables')],
            'workforce_cost_shares' => ['how' => 'undivided'],
            'workforce_curricula' => $both + ['deployment_id' => $its('deployments'), 'materials' => [], 'exercises' => []],
            'workforce_deliverables' => ['run_id' => $its('runs'), 'content' => $result->toArray(), 'digest' => $result->digest(), 'form' => 'answer', 'state' => 'in_review', 'deployment_id' => $its('deployments')],
            'workforce_departments' => ['key' => 'finance', 'name_en' => 'Finance', 'name_ar' => 'المالية'],
            'workforce_event_reasons' => ['seq' => (int) DB::table('workforce_events')->where('office_id', $office->id)->max('seq'), 'deployment_id' => $its('deployments')],
            'workforce_exercises' => ['kind' => 'arithmetic', 'expects' => [['at' => 'answer', 'is' => $word]], 'deployment_id' => $its('deployments')],
            'workforce_feedback' => ['verdict' => 'wrong', 'reason' => $word, 'deliverable_id' => $its('deliverables'), 'deployment_id' => $its('deployments')],
            'workforce_grants' => ['permissions' => [Permissions::DASHBOARD_VIEW], 'acts' => [], 'fields' => [], 'ends_at' => now()->addDays(5), 'asked_at' => now()],
            'workforce_heard' => ['trigger' => 'alert', 'facts' => [], 'happened_at' => now()],
            'workforce_holds' => ['scope' => 'employee', 'kind' => 'pause', 'deployment_id' => $this->rowOf[$office->id]['colleague']],
            'workforce_kept_results' => ['skill_key' => 'profitability', 'result' => ['state' => 'done', 'words' => $word], 'good_until' => now()->addDay()],
            'workforce_knowledge' => ['layer' => 'company', 'visibility' => 'office', 'kind' => 'instruction', 'about' => $word, 'text' => $word, 'language' => 'en', 'authority' => 'person', 'said_by_user_id' => $me, 'folded' => mb_strtolower($word), 'digest' => hash('sha256', $word), 'observed_on' => now()->toDateString()],
            'workforce_knowledge_reads' => ['purpose' => 'recall', 'about' => $word, 'items' => [], 'deployment_id' => $its('deployments'), 'order_id' => $its('orders')],
            'workforce_knowledge_terms' => ['kind' => 'draft'],
            'workforce_layouts' => ['state' => 'draft', 'number' => null, 'made_by' => $me, 'from_number' => 1, 'body' => json_decode((string) DB::table('workforce_layouts')->where('office_id', $office->id)->where('state', 'current')->value('body'), true, flags: JSON_THROW_ON_ERROR)],
            'workforce_lessons' => ['order_id' => $its('orders'), 'deliverable_id' => $its('deliverables'), 'deployment_id' => $its('deployments'), 'language' => 'en', 'recommended' => $word, 'written_by' => [$me]],
            'workforce_materials' => ['kind' => 'procedure', 'language' => 'en', 'text' => $word, 'state' => 'read', 'read_by' => $me, 'read_at' => now(), 'digest' => hash('sha256', $word), 'folded' => mb_strtolower($word)],
            'workforce_measures' => ['state' => 'self', 'from_on' => now()->subMonth()->toDateString(), 'measure' => 'accuracy', 'numerator' => 1, 'denominator' => 1],
            'workforce_meeting_items' => ['kind' => 'decision', 'words' => $word, 'belongs_to' => 'here', 'state' => 'proposed', 'by_user_id' => $me],
            'workforce_meeting_people' => ['user_id' => $me, 'joined_at' => now(), 'stays' => []],
            'workforce_meetings' => ['kind' => 'work', 'state' => 'open', 'opened_at' => now(), 'last_did_at' => now(), 'agenda' => [$word], 'evidence' => []],
            'workforce_message_reads' => ['why' => 'to_you'],
            'workforce_messages' => ['kind' => 'note', 'order_id' => $its('orders'), 'from_deployment_id' => $its('deployments'), 'to_user_id' => $me, 'words' => $word, 'refs' => []],
            'workforce_order_needs' => ['needs_order_id' => $its('orders') + 1],
            'workforce_order_notes' => ['kind' => 'question', 'said' => $word, 'by_deployment_id' => $its('deployments'), 'open' => true],
            'workforce_people' => ['part' => 'member', 'title_en' => $word, 'title_ar' => $word, 'department_id' => $its('departments')],
            'workforce_plans' => ['state' => 'proposed', 'made_by' => 'person', 'user_id' => $me, 'content' => ['steps' => []]],
            'workforce_policies' => ['act' => 'notify', 'rule' => 'approve'],
            'workforce_preferences' => ['kind' => 'working_rule', 'text' => $word],
            'workforce_projects' => ['state' => 'proposed', 'priority' => 'normal'],
            'workforce_purses' => ['run_id' => $its('runs'), 'order_id' => $its('orders'), 'deployment_id' => $its('deployments')],
            'workforce_quality_rules' => ['why' => $word],
            'workforce_result_uses' => ['kept_result_id' => $its('kept_results'), 'deployment_id' => $its('deployments'), 'skill_key' => 'profitability'],
            'workforce_reviews' => ['kind' => 'due', 'level' => 'person', 'why' => ['invented'], 'asked_by_user_id' => $me, 'reviewer_user_id' => $owner, 'worker_id' => $its('deployments')],
            'workforce_room_sets' => ['kind' => 'meeting', 'body' => ['w' => 8, 'd' => 6, 'pieces' => []]],
            'workforce_run_steps' => ['kind' => 'words', 'state' => 'done', 'title' => ['en' => $word, 'ar' => $word]],
            'workforce_runs' => ['state' => 'ended', 'outcome' => 'completed', 'began_at' => now(), 'ended_at' => now(), 'method_key' => 'answer', 'version_id' => $its('deployment_versions')],
            'workforce_saved_views' => ['page' => 'orders', 'view' => []],
            'workforce_schedules' => ['does' => 'work', 'deployment_id' => $its('deployments'), 'names' => ['en' => $word, 'ar' => $word], 'purpose' => $word, 'every' => 'day', 'at' => '08:00', 'on_behalf_of' => $me, 'zone' => 'Asia/Kuwait', 'state' => 'on', 'next_at' => now()->addDay(), 'from_on' => now()->toDateString()],
            'workforce_seats' => ['deployment_id' => $this->rowOf[$office->id]['draft'], 'room' => 'finance', 'seat' => 'x-1', 'since' => now()],
            'workforce_skill_uses' => ['skill_key' => 'profitability', 'state' => 'done', 'deployment_id' => $its('deployments'), 'order_id' => $its('orders')],
            'workforce_staffing_proposals' => ['answer' => 'put_aside', 'because' => $word, 'reasons' => [], 'said' => ['kind' => 'appoint', 'role' => 'financial_analyst', 'deployments' => [], 'reasons' => []]],
            'workforce_template_versions' => ['written_by' => [$me], 'terms' => Terms::whole(['instructions' => $word])],
            'workforce_templates' => $both,
            'workforce_trial_answers' => ['exercise' => $word, 'kind' => 'arithmetic', 'state' => 'wrong', 'why' => 'invented', 'points' => []],
            'workforce_trials' => ['state' => 'ended', 'passed' => false, 'ended_at' => now(), 'began_at' => now(), 'wrong_count' => 1, 'covers' => []],
            default => [],
        };
    }

    /** @return array<string, true> every table with a number of its own whose rows are of one office */
    private static function tablesOfOffices(): array
    {
        static $tables = null;

        return $tables ??= array_fill_keys(array_values(array_filter(
            Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false),
            static fn (string $table): bool => in_array($table, ['approvals', 'ai_spend'], true) || (str_starts_with($table, 'workforce_') && ! isset(self::OF_NO_OFFICE[$table])),
        )), true);
    }

    /** @return array<string, array{0: string, 1: bool, 2: string|null}> type, whether nothing stands in for it, and the table it leads to */
    private static function columnsOf(string $table): array
    {
        static $known = [];

        if (! isset($known[$table])) {
            $leads = [];

            foreach (Schema::getForeignKeys($table) as $key) {
                foreach ($key['columns'] as $at => $column) {
                    // Of a pair the other half only says that both are of one office, or of one meeting.
                    $key['foreign_columns'][$at] === 'id' && $leads[$column] ??= $key['foreign_table'];
                }
            }

            foreach (Schema::getColumns($table) as $column) {
                if (! $column['auto_increment']) {
                    $known[$table][$column['name']] = [$column['type_name'], ! $column['nullable'] && $column['default'] === null, $leads[$column['name']] ?? null, preg_match('/varying\((\d+)\)/', $column['type'], $of) === 1 ? (int) $of[1] : null];
                }
            }
        }

        return $known[$table];
    }

    /** @return array<string, string> what stands in every table about an office, as one word each */
    private static function rowsOfOffice(WorkforceOffice $office): array
    {
        static $tables = null;
        $tables ??= array_filter(array_map(static fn (string $table): ?array => match (true) {
            Schema::hasColumn($table, 'workforce_office_id') => [$table, 'workforce_office_id'],
            str_starts_with($table, 'workforce_') && Schema::hasColumn($table, 'office_id') => [$table, 'office_id'],
            default => null,
        }, Schema::getTableListing(Schema::getCurrentSchemaName(), schemaQualified: false)));
        $id = (int) $office->id;

        return collect(DB::select(implode(' union all ', array_map(static fn (array $one): string => "select '{$one[0]}' as name, "
            ."md5(coalesce(string_agg(t::text, '|' order by t::text), '')) as rows from \"{$one[0]}\" t where {$one[1]} = {$id}", $tables))))->pluck('rows', 'name')->sortKeys()->all();
    }

    /** Every round over the offices that the clock calls. A command that a person starts is none of them. @return list<string> */
    private static function roundsOfTheClock(): array
    {
        preg_match_all('/premier:workforce-[a-z-]+/', implode(' ', array_map(static fn (Event $one): string => (string) $one->command, app(Schedule::class)->events())), $found);
        $rounds = array_values(array_unique($found[0]));
        // The cases an employee is judged by are done in a place that is put away again, and whoever keeps the machine may stop everything from it.
        self::assertEqualsCanonicalizing(['premier:workforce-cases', 'premier:workforce-stop'], array_values(array_diff(array_filter(array_keys(Artisan::all()), static fn (string $one): bool => str_starts_with($one, 'premier:workforce-')), $rounds)));

        return $rounds;
    }

    /** Whoever holds every permission there is and both, so that nothing but the address keeps two offices apart. */
    private function holds(string ...$books): User
    {
        return $this->userWithEverything(array_map(fn (string $one): int => (int) $this->books[$one]->id, $books));
    }
}
