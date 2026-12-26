<?php

declare(strict_types=1);

/**
 * Put a grown workforce over a benchmark mirror: offices with 10, 30, 60 and 300 AI employees, one office of a group
 * over their companies, and what all of them did in a year.
 *
 *   createdb premier_bench_v6 --template=premier_bench_all        # work on a copy, never on the database itself
 *   DB_DATABASE=premier_bench_v6 php artisan migrate --force
 *   php tools/bench/workforce-records.php --database=premier_bench_v6                    # a few minutes
 *   php tools/bench/workforce-records.php --database=premier_bench_v6 --scale=small      # three offices, within a minute
 *   php tools/bench/workforce-records.php --database=premier_bench_v6 --staff=10,30 --group=20 --orders=50
 *
 * What the product decides is asked of the product: the offices are opened by `OfficeDesk`, an employee has the terms of
 * its role in `TemplateCatalogue`, a result is a `WorkResult`, what is remembered is folded by `Words`, the skills come on
 * by `SkillRegister` and everybody gets a desk by `Seats`. What there is much of is written by the database itself, set by
 * set, with every key and every check of the tables in force, so that a record the product could not have is refused here.
 *
 * `--orders` is how much one employee did in a year (125: a piece of work every other working day). Of each there is the
 * task on the one board, the aim, a run with five steps, 21 checks, the result with its sources, whoever looked at it, about 16
 * events, the uses of skills, the purse and, for two in five, two lines of cost.
 *
 * EVERY RECORD IS INVENTED: names, words, figures and addresses. It writes only into a database whose name says `bench`
 * or `perf` and that has no office yet. A table of the center nothing was written into is named at the end with the reason.
 */
use App\Domain\Access\Permissions as P;
use App\Domain\Support\CanonicalJson;
use App\Domain\Workforce\Knowledge\Words;
use App\Domain\Workforce\Office\Seats;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficeDesk;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Quality\MeasureCatalogue;
use App\Domain\Workforce\Rhythm\TriggerCatalogue;
use App\Domain\Workforce\Skills\SkillRegister;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Domain\Workforce\Staff\Terms;
use App\Domain\Workforce\Work\WorkResult;
use App\Models\AppSetting;
use App\Models\LegalEntity;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkforceOffice;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

ini_set('memory_limit', '1G');
$backend = dirname(__DIR__, 2).'/backend';

require $backend.'/vendor/autoload.php';

$app = require $backend.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
restore_exception_handler();

$options = ['database' => '', 'scale' => 'full', 'staff' => '', 'group' => 0, 'orders' => 0];

foreach (array_slice($argv, 1) as $argument) {
    if (! preg_match('/^--([a-z]+)=(.+)$/', $argument, $matches) || ! array_key_exists($matches[1], $options)) {
        fwrite(STDERR, "Unrecognised argument: {$argument}\n");
        exit(1);
    }

    $options[$matches[1]] = is_int($options[$matches[1]]) ? max(1, (int) $matches[2]) : $matches[2];
}

$stop = static function (string $why): never {
    fwrite(STDERR, $why."\n");
    exit(1);
};
$small = $options['scale'] === 'small';
$staff = array_map(intval(...), explode(',', $options['staff'] ?: ($small ? '30,10' : '300,60,30,10')));
$ofGroup = $options['group'] ?: ($small ? 12 : 40);
$each = $options['orders'] ?: ($small ? 25 : 125);

if (! preg_match('/bench|perf/i', $options['database']) || $options['database'] === 'premier_bench_all' || app()->isProduction()) {
    $stop("Refused: \"{$options['database']}\" is not the name of a copy for measuring, and this writes invented records.");
}

config(['database.connections.pgsql.database' => $options['database'], 'cache.default' => 'array', 'queue.default' => 'null', 'broadcasting.default' => 'null', 'mail.default' => 'array']);
DB::purge('pgsql');

if (DB::table('workforce_offices')->exists()) {
    $stop("{$options['database']} holds offices already.");
}

$began = hrtime(true);
// All of it or nothing: what is refused leaves the database as it was.
DB::beginTransaction();
set_exception_handler(static function (Throwable $why): void {
    fwrite(STDERR, mb_substr($why->getMessage(), 0, 420)."\n  ".basename($why->getFile()).':'.$why->getLine()."\n");
    exit(1);
});
$told = static function (string $what) use ($began): void {
    printf("%6.1f s  %s\n", (hrtime(true) - $began) / 1e9, $what);
};

// ── Offices, by the product ──────────────────────────────────────────────────────────────────

$owner = User::query()->where('is_owner', true)->where('is_active', true)->orderBy('id')->firstOrFail();
/** Those with books behind them first, then the others that are no plan. */
$companies = array_map(static fn (object $row): int => (int) $row->id, DB::select("select e.id from legal_entities e where e.kind <> 'planned' and e.functional_currency is not null
    order by exists (select 1 from legal_entity_companies c where c.legal_entity_id = e.id) desc, e.id limit ".count($staff)));
count($companies) === count($staff) || $stop('There are fewer companies here than offices asked for.');

AppSetting::set('workforce.center', ['on' => true, 'since' => now()->subYear()->toIso8601String(), 'by' => (int) $owner->id, 'reason' => null], 'workforce');
$desk = app(OfficeDesk::class);
$upkeep = static fn (Closure $work): mixed => app(OfficeContext::class)->upkeep($work);
$offices = [];
$entity = static fn (int $id): LegalEntity => LegalEntity::query()->withoutGlobalScopes()->findOrFail($id);

foreach ($companies as $company) {
    $offices[] = $upkeep(static fn (): WorkforceOffice => $desk->forCompany($entity($company), $owner));
}

[$group, $problems] = $upkeep(static fn (): array => $desk->forGroup(array_map($entity, $companies), ['en' => 'Invented group', 'ar' => 'مجموعة مبتكرة'], $owner));
$problems === [] || $stop('The office of the group: '.implode(', ', $problems));
$offices[] = $group;
$sizes = [...$staff, $ofGroup];

foreach ($offices as $office) {
    $problems = $upkeep(static fn (): array => $desk->put($office, WorkforceOffice::ON, $owner, 'Invented'));
    $problems === [] || $stop('An office is not on: '.implode(', ', $problems));
}

DB::table('workforce_offices')->update(['created_at' => now()->subYear(), 'quiet_from' => '20:00', 'quiet_until' => '06:30']);
app(SkillRegister::class)->settle();

// ── People: twelve in each office of a company, one of them holding nothing but it ─────────────

$role = Role::query()->firstOrCreate(['key' => 'bench_workforce'], ['name' => 'Workforce of the benchmark', 'name_ar' => 'قوة عمل القياس', 'is_system' => false, 'sort_order' => 950]);
$all = Permission::query()->whereIn('key', array_diff(array_keys(P::catalogue()), [P::WORKFORCE_ADMINISTER, P::STRATEGY_ADMINISTER]))->pluck('id')->all();
$first = ['هدى', 'طارق', 'دلال', 'ناصر', 'ربى', 'سامي', 'Mira', 'Adel', 'Hana', 'Yusuf', 'Lina', 'Omar'];
$last = ['النخيل', 'السحابي', 'المرسى', 'الواحة', 'الكوثر', 'الربوة', 'Al-Noor', 'Al-Wadi', 'Al-Bahr', 'Al-Safa', 'Al-Reem', 'Al-Jabal'];
$people = [];
// Nobody comes in with it: the measurement makes itself a token.
$password = Hash::make(bin2hex(random_bytes(16)));

foreach ($offices as $at => $office) {
    $of = $at < count($companies) ? [$companies[$at]] : $companies;
    $books = DB::table('legal_entity_companies')->whereIn('legal_entity_id', $of)->pluck('company_id')->all();

    for ($i = 0; $i < ($at < count($companies) ? 12 : 4); $i++) {
        $person = User::query()->create([
            'name' => $first[$i].' '.$last[($i + $at) % 12], 'email' => "workforce-{$at}-{$i}@bench.example.test", 'password' => $password, 'role_id' => $role->id,
            'locale' => $i < 6 ? 'ar' : 'en', 'timezone' => 'Asia/Kuwait', 'is_owner' => false, 'is_active' => true, 'must_change_password' => false,
        ]);
        $person->companies()->sync($books);
        $person->permissionOverrides()->sync($all);
        $people[] = ['office' => (int) $office->id, 'nr' => $i, 'id' => (int) $person->id];
    }
}

$told(count($offices).' offices for '.array_sum($sizes).' employees, '.count($people).' people');

// ── How a set is written ─────────────────────────────────────────────────────────────────────

$types = $written = [];

foreach (DB::select("select table_name as t, column_name as c, udt_name as type from information_schema.columns where table_schema = 'public'") as $row) {
    $types[$row->t][$row->c] = $row->type;
}

/** @var Closure(string, array<string, string>, string): int $put every column with the expression it takes, and where from */
$put = static function (string $table, array $columns, string $from) use (&$written, $types, $told): int {
    // When it was written: the moment of the work, or the one worked out beside it.
    $moment = match (true) {
        str_starts_with($from, 'bench_work w') => 'w.at', preg_match('/\) a\b/', $from) === 1 => 'a.at', str_contains($from, 'workforce_trials t ') => 't.ended_at', default => 'at',
    };

    foreach (['created_at', 'updated_at'] as $stamp) {
        isset($types[$table][$stamp]) && $columns[$stamp] ??= $moment;
    }

    $names = implode(', ', array_map(static fn (string $one): string => '"'.$one.'"', array_keys($columns)));
    $said = implode(', ', array_map(static fn (string $column, string $is): string => "({$is})::{$types[$table][$column]}", array_keys($columns), $columns));
    $rows = DB::affectingStatement("insert into {$table} ({$names}) select {$said} from {$from}");
    $written[$table] = ($written[$table] ?? 0) + $rows;
    $rows > 50000 && $told(number_format($rows).' '.$table);

    return $rows;
};
$quoted = static fn (mixed $value): string => DB::getPdo()->quote(is_string($value) ? $value : json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
/** One of several words, by a number. */
$oneOf = static fn (string $by, array $words): string => '(array['.implode(', ', array_map(static fn (mixed $one): string => $quoted($one), $words)).'])['."1 + (({$by}) % ".count($words).')::int]';
/** The same number for the same record whenever it is asked, and as good as thrown. */
$thrown = static fn (string $key, int $below): string => "(abs(hashtextextended({$key}, 7)) % {$below})::int";
$table = static function (string $name, array $columns, array $rows) use ($quoted): void {
    DB::statement("create temp table {$name} (".implode(', ', array_map(static fn (string $c, string $t): string => "{$c} {$t}", array_keys($columns), $columns)).')');

    foreach (array_chunk($rows, 200) as $some) {
        DB::statement("insert into {$name} values ".implode(', ', array_map(static fn (array $row): string => '('.implode(', ', array_map(static fn (mixed $one): string => $one === null ? 'null' : $quoted($one), $row)).')', $some)));
    }

    DB::statement("analyze {$name}");
};
DB::statement('set synchronous_commit = off');
DB::statement("set work_mem = '96MB'");

// ── Who is employed ──────────────────────────────────────────────────────────────────────────

$table('bench_people', ['office' => 'bigint', 'nr' => 'int', 'id' => 'bigint'], $people);
$departments = $rows = [];
$number = 0;

foreach ($offices as $office) {
    $position = 0;

    foreach (TemplateCatalogue::DEPARTMENTS as $key => $name) {
        $departments[(int) $office->id][$key] = ++$number;
        $rows[] = [$number, (int) $office->id, $key, $name['en'], $name['ar'], ++$position];
    }
}

$table('bench_departments', ['id' => 'bigint', 'office' => 'bigint', 'key' => 'text', 'en' => 'text', 'ar' => 'text', 'place' => 'int'], $rows);
$roles = array_values(array_filter(TemplateCatalogue::all(), static fn ($one): bool => ! $one->forOnePerson));
usort($roles, static fn ($a, $b): int => [$b->executive, $a->key] <=> [$a->executive, $b->key]);
$told(count($roles).' roles');
$terms = $rows = [];

foreach ($roles as $one) {
    $whole = Terms::whole($one->terms());
    $terms[] = [$one->key, $whole, CanonicalJson::digest($whole), $one->title['en'], $one->title['ar'], $one->about['en'], $one->about['ar'], $one->officer, $one->specialist];
}

$table('bench_terms', ['role' => 'text', 'terms' => 'jsonb', 'digest' => 'text', 'en' => 'text', 'ar' => 'text', 'about_en' => 'text', 'about_ar' => 'text', 'officer' => 'text', 'specialist' => 'text'], $terms);
$number = 0;

foreach ($offices as $at => $office) {
    for ($i = 0; $i < $sizes[$at]; $i++) {
        // The ten executives first where the house is large enough, then every role in turn.
        $is = $roles[($sizes[$at] < 40 ? $i * 5 + ($i > 9 ? intdiv($i, 10) : 0) : $i) % count($roles)];
        $rows[] = [++$number, (int) $office->id, $i, $is->key, $departments[(int) $office->id][$is->department], $is->department, $is->level, ['cast' => ($i % 2 ? 'm' : 'w').sprintf('%02d', $i % 8 + 1), 'cloth' => $is->look['cloth'], 'accent' => $is->look['accent']],
            $is->name['en'].($i < count($roles) ? '' : ' '.($i + 1)), $is->name['ar'].($i < count($roles) ? '' : ' '.($i + 1)), $i < 0.94 * $sizes[$at] ? 'active' : ['draft', 'suspended', 'retired', 'in_review'][$i % 4], $at < count($companies) ? 'dedicated' : 'group'];
    }
}

$table('bench_staff', ['id' => 'bigint', 'office' => 'bigint', 'nr' => 'int', 'role' => 'text', 'department' => 'bigint', 'field' => 'text', 'level' => 'int', 'look' => 'jsonb', 'en' => 'text', 'ar' => 'text', 'state' => 'text', 'kind' => 'text'], $rows);
$many = $number;
$begin = "now() - interval '360 days'";
$person = static fn (string $office, string $by): string => "(select them.id from bench_people them where them.office = {$office} and them.nr = ({$by}) % (select count(*) from bench_people those where those.office = {$office}))";
DB::statement("create temp table bench_who as select s.*, {$person('s.office', 's.nr % 5')} as manager, {$person('s.office', 's.nr % 5 + 5')} as reviewer, {$begin} + s.nr * interval '3 hours' as at, now() - interval '300 days' as since from bench_staff s");
DB::statement('create unique index on bench_who (id)');
DB::statement('analyze bench_who');

$old = ['created_at' => $begin, 'updated_at' => $begin];

$put('workforce_departments', ['id' => 'd.id', 'office_id' => 'd.office', 'key' => 'd.key', 'name_en' => 'd.en', 'name_ar' => 'd.ar', 'position' => 'd.place', 'manager_user_id' => $person('d.office', 'd.place % 5')] + $old, 'bench_departments d');
$put('workforce_people', [
    'office_id' => 'office', 'user_id' => 'id', 'part' => $oneOf('nr', ['manager', 'manager', 'reviewer', 'member', 'expert']), 'standing' => $oneOf('nr', ['available', 'busy', 'available', 'away']), 'title_en' => "'Head of area ' || nr", 'title_ar' => "'مسؤول قسم ' || nr",
    'department_id' => '(select d.id from bench_departments d where d.office = p.office and d.place = p.nr % 10 + 1)', 'look' => "'{}'", 'from_on' => $begin,
] + $old, 'bench_people p');
$put('workforce_employees', [
    'id' => 's.id', 'kind' => 's.kind', 'home_office_id' => 's.office', 'template_key' => 's.role', 'template_version' => '1', 'specialist' => 't.specialist', 'officer' => 'case when s.nr < 60 then t.officer end', 'name_en' => 's.en', 'name_ar' => 's.ar', 'title_en' => 't.en', 'title_ar' => 't.ar',
    'about_en' => 't.about_en', 'about_ar' => 't.about_ar', 'look' => 's.look', 'created_by' => 's.manager', 'retired_at' => "case when s.state = 'retired' then now() - interval '20 days' end",
], 'bench_who s join bench_terms t using (role)');
$put('workforce_deployments', [
    'id' => 's.id', 'office_id' => 's.office', 'employee_id' => 's.id', 'department_id' => 's.department', 'responsible_user_id' => 's.manager', 'reviewer_user_id' => 's.reviewer',
    'manager_deployment_id' => 'case when s.nr > 9 then (select nullif(b.id, s.id) from bench_staff b where b.office = s.office and b.field = s.field order by b.nr limit 1) end', 'level' => 's.level', 'state' => "'draft'", 'state_at' => 's.since', 'at_once' => '1', 'from_on' => 's.at',
    'begun_from' => "jsonb_build_object('key', s.role, 'what', 'role', 'version', 1)",
], 'bench_who s') === $many || $stop('Not everybody was employed.');
// Whoever is at work was approved at the gate.
$approval = (int) DB::table('approvals')->max('id');
$scope = ["case when f.kind = 'group' then 'office' else 'legal_entity' end", "case when f.kind = 'group' then f.id end"];
$put('approvals', [
    'id' => "{$approval} + s.id", 'operation' => "'workforce.version.approve'", 'subject_type' => $quoted('App\\Models\\WorkforceDeployment'), 'subject_id' => 's.id', 'subject_version' => "'1'", 'scope_kind' => $scope[0], 'legal_entity_id' => 'f.legal_entity_id', 'workforce_office_id' => $scope[1], 'payload' => "jsonb_build_object('office', s.office, 'deployment', s.id, 'version', 3, 'level', s.level, 'digest', t.digest)",
    'payload_digest' => "encode(sha256(('v' || s.id)::bytea), 'hex')", 'status' => "case when s.state = 'in_review' then 'pending' else 'approved' end", 'requested_by' => 's.manager', 'requested_at' => 's.since', 'decided_by' => "case when s.state <> 'in_review' then {$owner->id} end", 'decided_at' => "case when s.state <> 'in_review' then s.since end", 'idempotency_key' => "'bench:v' || s.id", 'created_at' => 's.since', 'updated_at' => 's.since',
], "bench_who s join bench_terms t using (role) join workforce_offices f on f.id = s.office where s.state <> 'draft'");
// Three versions each: two that were replaced, and the one that counts.
$put('workforce_deployment_versions', [
    'id' => 's.id + v.back * '.$many, 'office_id' => 's.office', 'deployment_id' => 's.id', 'number' => '3 - v.back', 'state' => "case when v.back > 0 then 'replaced' when s.state in ('draft', 'in_review') then s.state else 'approved' end", 'terms' => 't.terms', 'digest' => 't.digest',
    'made_by' => 's.manager', 'written_by' => 'jsonb_build_array(s.manager)', 'approved_by' => "case when v.back > 0 or s.state not in ('draft', 'in_review') then {$owner->id} end", 'approved_at' => "case when v.back > 0 or s.state not in ('draft', 'in_review') then s.since end",
    'approval_id' => "case when v.back = 0 and s.state <> 'draft' then {$approval} + s.id end", 'effective_at' => "case when v.back > 0 or s.state not in ('draft', 'in_review') then s.since end", 'created_at' => "s.since - v.back * interval '20 days'", 'updated_at' => 's.since',
], 'bench_who s join bench_terms t using (role) cross join generate_series(0, 2) v(back)');
DB::statement("update workforce_deployments d set state = s.state, version_id = s.id, suspended_from = case when s.state = 'suspended' then 'active' end, state_reason = case when s.state in ('suspended', 'retired') then 'by_a_person' end from bench_who s where s.id = d.id");

// ── What they did: one line for each piece of work, everything else hangs from it ────────────

$titles = ['Sales of the last month by product', 'من عليه مبالغ مستحقة ومنذ متى', 'What has to be ordered before the season', 'لماذا انخفض هامش الربح في الفرع', 'Cash of the next thirteen weeks', 'العقود التي تنتهي هذا الربع', 'Which products stand still in the store', 'ما الذي تغيّر لدى المنافسين', 'Check of the entries of the week', 'خطة التسعير لخط العناية', 'Suppliers that deliver late', 'مراجعة الإقرار الضريبي قبل تقديمه'];
$purposes = ['To see which products carried the month', 'لنبدأ المتابعة بالأكبر والأقدم', 'So that nothing sells out and nothing lies on the shelf', 'لنعرف ما الذي نغيّره أولاً', 'To know early when it gets tight', 'كي لا يفوتنا إشعار عدم التجديد', 'To free the money that lies there', 'لنقرر هل نجيب أم ننتظر', 'So that the closing holds no surprise', 'لنربح حصة دون أن نخسر الهامش', 'To speak with them before the season', 'كي يكون كل رقم فيه مسنداً'];
$methods = ['sales_review', 'receivables_check', 'stock_plan', 'margin_review', 'cash_outlook', 'contract_watch'];
$skills = ['commerce', 'financial_reports', 'profitability', 'receivables_review', 'product_analysis', 'find_evidence', 'cash_forecast', 'data_quality'];
$hash = "s.id || ':' || j";
DB::statement("create temp table bench_work as with w as (
    select s.id as d, s.office as o, s.department as dep, s.role, s.manager, s.reviewer, j, now() - (j - {$thrown("'at' || ".$hash, 900)} / 1000.0) * interval '330 days' / a.per as at, {$thrown($hash, 1000)} as h, s.state as standing
    from bench_who s cross join lateral (select greatest({$each} * (60 + {$thrown("'per' || s.id", 81)}) / 100, 4) as per) a cross join lateral generate_series(case when s.state = 'retired' then a.per / 3 + 1 else 1 end, a.per) j where s.state not in ('draft', 'in_review')
), staged as (
    select w.*, case when standing = 'retired' then 'completed'
        when j = 1 then case when h < 60 then 'running' when h < 200 then 'queued' when h < 290 then 'waiting' when h < 440 then 'in_review' when h < 520 then 'needs_answer' when h < 600 then 'needs_approval' when h < 680 then 'blocked' when h < 760 then 'planned' when h < 800 then 'paused' else 'completed' end
        when j < 5 then case when h < 250 then 'in_review' when h < 280 then 'failed' when h < 320 then 'blocked' when h < 400 then 'queued' else 'completed' end
        when h < 40 then 'cancelled' when h < 90 then 'closed' else 'completed' end as stage
    from w
), placed as (select staged.*, row_number() over (order by at, d) as n, row_number() over (partition by o order by at, d) as r from staged)
select p.*, p.r / 40 as project, p.r % 40 as part, p.stage in ('completed', 'in_review', 'closed', 'failed') as made, p.stage not in ('planned', 'waiting', 'needs_approval') as ran,
    case when p.h % 100 < 88 then 'routine' when p.h % 100 < 97 then 'moderate' else 'sensitive' end as risk, (p.h % 100 >= 70 or p.stage = 'in_review') as looked, p.h % 5 < 2 as paid
from placed p");
DB::statement('create unique index on bench_work (n)');
DB::statement('create index on bench_work (o, project, part)');
DB::statement('analyze bench_work');
$works = (int) DB::table('bench_work')->count();
$told(number_format($works).' pieces of work');
$reason = "case w.stage when 'needs_answer' then 'say_first' when 'needs_approval' then 'needs_approval' when 'blocked' then 'something_it_needs_is_missing' when 'paused' then 'paused_by_a_person' when 'failed' then 'refused_by_a_review' when 'cancelled' then 'called_off' when 'waiting' then 'after_another' when 'in_review' then 'somebody_looks_at_it' end";
$task = (int) DB::table('tasks')->max('id');
$own = 'join workforce_offices f on f.id = w.o';
$ended = "w.at + interval '1 minute' * (3 + w.h % 9)";
$title = $oneOf('w.h', $titles);
$input = static fn (string $w): string => "jsonb_build_object('method', {$oneOf($w.'.h', $methods)}, 'period', jsonb_build_object('from', ({$w}.at - interval '30 days')::date, 'to', {$w}.at::date))";
$limits = $quoted(['pages' => 40, 'tokens' => 200000, 'seconds' => 900, 'attempts' => 3, 'children' => 12]);
$states = implode(' ', array_map(static fn (Stage $one): string => "when '{$one->value}' then '{$one->task()}'", Stage::cases()));

$put('tasks', [
    'id' => "{$task} + w.n", 'kind' => "'workforce.order'", 'subject_type' => $quoted('App\\Models\\WorkforceOrder'), 'subject_id' => 'w.n', 'scope_kind' => "case when f.kind = 'group' then 'office' else 'legal_entity' end", 'legal_entity_id' => 'f.legal_entity_id', 'workforce_office_id' => 'w.o',
    'title' => $title, 'state' => "case w.stage {$states} end", 'blocked_reason' => "case when w.stage in ('needs_answer', 'needs_approval', 'blocked', 'paused', 'failed') then 'ينتظر العمل.' || chr(10) || 'The work waits.' end",
    'assigned_deployment_id' => 'w.d', 'assigned_by' => 'w.manager', 'assigned_at' => 'w.at', 'completed_at' => "case when w.stage in ('completed', 'closed') then {$ended} end", 'completed_by_deployment_id' => "case when w.stage in ('completed', 'closed') then w.d end",
    'progress_percent' => "case when w.stage in ('completed', 'closed') then 100 end", 'created_by' => 'w.manager', 'origin' => "'person'", 'one_of_several' => 'false',
], "bench_work w {$own}");
DB::statement("select setval(pg_get_serial_sequence('tasks', 'id'), (select max(id) from tasks))");

$plans = "(select min(w.n) as id, w.o, w.project, min(w.at) as at, min(w.manager) as manager, min(w.d) filter (where w.part = 0) as chief, bool_and(w.stage in ('completed', 'closed', 'cancelled')) as over, min(w.n) filter (where w.part = 0) as whole,
    min(w.n) filter (where w.part = 0 and w.made) as result, (array_agg(w.h))[1] as h from bench_work w where w.part < 5 group by w.o, w.project having min(w.part) = 0 and count(*) = 5)";
DB::statement("create temp table bench_projects as select row_number() over (order by p.id) as id, p.o, p.project, p.at, p.manager, p.chief, p.over, p.whole, p.result, p.h from {$plans} p");
$put('workforce_projects', [
    'id' => 'p.id', 'office_id' => 'p.o', 'title' => $oneOf('p.h', $titles), 'request' => $oneOf('p.h', $purposes), 'language' => "'ar'", 'state' => "'planning'", 'state_at' => 'p.at', 'decides' => "'person'", 'chief_id' => 'p.chief',
    'asked_by' => 'p.manager', 'responsible_user_id' => 'p.manager', 'led_to' => "'[]'",
], 'bench_projects p');
$put('workforce_orders', [
    'id' => 'w.n', 'office_id' => 'w.o', 'task_id' => "{$task} + w.n", 'project_id' => 'p.id', 'parent_id' => 'case when w.part > 0 then p.whole end', 'depth' => 'case when w.part > 0 and p.id is not null then 1 else 0 end', 'kind' => "case when p.id is not null and w.part > 0 then 'delegated' else 'direct' end",
    'asked_by_user_id' => 'w.manager', 'on_behalf_of' => 'w.manager', 'responsible_user_id' => 'w.manager', 'reviewer_user_id' => 'w.reviewer', 'deployment_id' => 'w.d', 'version_id' => "case when w.at < now() - interval '320 days' then w.d + {$many} else w.d end", 'department_id' => 'w.dep',
    'purpose' => $oneOf('w.h', $purposes)." || ' · ' || to_char(w.at, 'IYYY-IW')", 'input' => $input('w'), 'expects' => $quoted(['result' => 'A short report with the largest movements']), 'sources' => "'[]'", 'limits' => $limits, 'needs' => $quoted(['sales.view', 'reports.view']),
    'priority' => $oneOf('w.h', ['normal', 'normal', 'normal', 'high', 'low', 'normal', 'urgent']), 'risk' => 'w.risk', 'stage' => 'w.stage', 'stage_reason' => $reason, 'stage_at' => $ended, 'awaits' => "case w.stage when 'needs_answer' then 'answer' when 'needs_approval' then 'approval' end",
    'plan_version' => '1', 'input_digest' => "encode(sha256(('in' || w.n)::bytea), 'hex')", 'attempts' => 'case when w.ran then 1 else 0 end', 'dedupe_key' => "'given:' || w.n", 'lock_version' => '4', 'found_by' => "lower({$title} || ' ' || {$oneOf('w.h', $purposes)})",
    'due_on' => "case when w.h % 4 = 0 then (w.at + interval '3 days')::date end", 'due_zone' => "case when w.h % 4 = 0 then 'Asia/Kuwait' end", 'due_at' => "case when w.h % 4 = 0 then w.at + interval '3 days' end", 'updated_at' => $ended,
], 'bench_work w left join bench_projects p on p.o = w.o and p.project = w.project and w.part < 5 order by w.n');
$put('workforce_order_aims', [
    'office_id' => 'w.o', 'order_id' => 'w.n', 'number' => '1', 'purpose' => $oneOf('w.h', $purposes), 'input' => $input('w'), 'expects' => $quoted(['result' => 'A short report with the largest movements']), 'sources' => "'[]'", 'limits' => $limits,
    'input_digest' => "encode(sha256(('in' || w.n)::bytea), 'hex')", 'by_user_id' => 'w.manager',
], 'bench_work w order by w.n');

// ── How it was done ──────────────────────────────────────────────────────────────────────────

$live = "w.stage = 'running'";
$put('workforce_runs', [
    'id' => 'w.n', 'office_id' => 'w.o', 'order_id' => 'w.n', 'number' => '1', 'state' => "case w.stage when 'running' then 'running' when 'queued' then 'queued' else 'ended' end", 'deployment_id' => 'w.d', 'version_id' => 'w.d', 'on_behalf_of' => 'w.manager', 'attempt' => '1', 'plan_version' => '1',
    'input_digest' => "encode(sha256(('in' || w.n)::bytea), 'hex')", 'method_key' => $oneOf('w.h', $methods), 'method_version' => '1', 'said' => "'{}'", 'lease' => "case when {$live} then gen_random_uuid() end", 'lease_until' => "case when {$live} then now() + interval '5 minutes' end", 'heard_at' => "case when w.stage <> 'queued' then {$ended} end",
    'queued_at' => 'w.at', 'began_at' => "case when w.stage <> 'queued' then w.at + interval '20 seconds' end", 'ended_at' => "case when w.stage not in ('running', 'queued') then {$ended} end", 'seconds' => '4 + w.h % 90', 'step' => "case when w.stage = 'queued' then null when {$live} then 'commerce' else 'check' end",
    'steps_done' => "case when w.stage = 'queued' then 0 when {$live} then 2 else 5 end", 'steps_known' => "case when w.stage = 'queued' then null else 5 end",
    'outcome' => "case when w.stage in ('running', 'queued') then null when w.stage in ('completed', 'closed') then 'completed' when w.stage in ('cancelled', 'paused') then 'stopped' else w.stage end", 'why' => "case when w.stage in ('running', 'queued', 'completed', 'closed') then null else coalesce({$reason}, 'called_off') end",
    'cost' => 'case when w.paid then 0.03 else 0 end', 'cost_currency' => "'USD'", 'tokens' => 'case when w.paid then 2200 else 0 end', 'pages' => '0',
], 'bench_work w where w.ran order by w.n');

$money = static fn (int $a, int $b): array => ['unit' => 'money', 'value' => number_format(1000 + ($a * 7919 + $b * 104729) % 900000, 3, '.', ''), 'unknown' => null, 'currency' => 'KWD', 'estimated' => false];
$both = static fn (string $en, string $ar): array => ['en' => $en, 'ar' => $ar];
$shapes = [];

for ($v = 0; $v < 8; $v++) {
    $skill = $skills[$v];
    $lines = static fn (string $key): array => ['key' => $key, 'part' => $skill, 'rows' => array_map(static fn (int $day): array => ['period' => sprintf('2026-11-%02d', $day), 'revenue' => $money($day, $v), 'cost' => $money($day + 3, $v), 'margin' => $money($day, $v + 5)], range(1, 28)),
        'title' => $both('Over time', 'عبر الزمن'), 'source' => 'run_report:c1', 'columns' => [['key' => 'period', 'kind' => 'day', 'label' => $both('Period', 'الفترة')], ...array_map(static fn (string $one): array => ['key' => $one, 'kind' => 'money', 'label' => $both(ucfirst($one), 'مبلغ')], ['revenue', 'cost', 'margin'])], 'language' => 'ar'];
    $figures = array_map(static fn (int $i): array => ['key' => 'figure_'.$i, 'part' => $skill, 'unit' => 'money', 'as_of' => '2026-12-01', 'basis' => '2026-11-02/2026-12-01', 'label' => $both('Figure '.$i, 'الرقم '.$i), 'value' => $money($i, $v)['value'], 'source' => 'sales_lines:e1', 'unknown' => null, 'currency' => 'KWD', 'estimated' => false], range(1, 8));
    $findings = [['key' => 'method', 'part' => $skill, 'words' => $both('Lines of confirmed orders, measured by their own dates.', 'بنود الطلبات المؤكدة، مقاسة على تواريخها.'), 'rests_on' => [], 'severity' => 'informational', 'is_an_aside' => true]];
    $sources = [['part' => $skill, 'kind' => 'report', 'id' => 'sales', 'title' => 'Sales', 'as_of' => '2026-12-01']];
    $result = WorkResult::read([
        'asked' => ['title' => $titles[$v], 'purpose' => $purposes[$v], 'result' => 'A short report', 'form' => 'report', 'plan' => 1, 'method' => ['key' => $methods[$v % 6], 'version' => 1, 'name' => 'Review', 'name_ar' => 'مراجعة'], 'period' => ['from' => '2026-11-02', 'to' => '2026-12-01'], 'companies' => [], 'input' => []],
        'answer' => array_map(static fn (int $i): array => $both("Figure {$i}: ".$money($i, $v)['value'].' KWD', "الرقم {$i}: ".$money($i, $v)['value'].' KWD'), range(1, 6)),
        'parts' => [['key' => $skill, 'why' => null, 'skill' => $skill, 'state' => 'done', 'title' => $both('Orders and delivery', 'الطلبات والتوصيل'), 'skill_version' => 1]], 'figures' => $figures, 'tables' => [$lines('over_time'), $lines('by_product')], 'findings' => $findings, 'sources' => $sources,
        'coverage' => [['of' => 3, 'part' => $skill, 'what' => 'readings', 'covered' => 2]], 'unknown' => [['key' => 'not_permitted', 'part' => $skill]],
    ]);
    $shapes[] = [$v, $result->toArray(), $result->digest(), $skill, ['why' => null, 'made' => [], 'state' => 'done', 'words' => null, 'tables' => [$lines('over_time')], 'figures' => $figures, 'restsOn' => ['sales.view', 'reports.view'], 'sources' => $sources, 'unknown' => [], 'coverage' => ['of' => 3, 'what' => 'readings', 'covered' => 2], 'findings' => $findings]];
}

$table('bench_shapes', ['v' => 'int', 'content' => 'jsonb', 'digest' => 'text', 'skill' => 'text', 'answer' => 'jsonb'], $shapes);
$done = "(not ({$live}) or k.place < 3)";
$put('workforce_run_steps', [
    'office_id' => 'w.o', 'run_id' => 'w.n', 'position' => 'k.place', 'key' => "case k.kind when 'skill' then x.skill || k.place else k.kind end", 'kind' => 'k.kind', 'title' => "jsonb_build_object('en', k.en, 'ar', k.ar)", 'skill_key' => "case k.kind when 'skill' then x.skill end", 'skill_version' => "case k.kind when 'skill' then 1 end",
    'may_be_missing' => 'false', 'state' => "case when {$done} then 'done' when k.place = 3 then 'running' else 'waiting' end", 'input' => $input('w'), 'digest' => "encode(sha256((w.n || k.kind)::bytea), 'hex')", 'result' => "case when {$done} then case k.kind when 'skill' then x.answer when 'recall' then jsonb_build_object('items', jsonb_build_array('order:' || w.n)) else '{}' end end",
    'rests_on' => $quoted(['sales.view', 'reports.view']), 'tries' => '1', 'began_at' => 'w.at', 'ended_at' => "case when {$done} then w.at + k.place * interval '5 seconds' end", 'cost' => '0', 'cost_currency' => "'USD'", 'tokens' => '0', 'pages' => '0',
], "bench_work w cross join (values (1, 'recall', 'Look at what is known', 'مراجعة المعروف'), (2, 'skill', 'Orders and delivery', 'الطلبات والتوصيل'), (3, 'skill', 'Analysis of products', 'تحليل المنتجات'), (4, 'result', 'Put the result together', 'تجميع النتيجة'), (5, 'check', 'Check the result', 'فحص النتيجة')) k(place, kind, en, ar)
    join bench_shapes x on x.v = (w.h + case when k.place = 3 then 3 else 0 end) % 8 where w.ran and w.stage <> 'queued' order by w.n, k.place");
$put('workforce_deliverables', [
    'id' => 'w.n', 'office_id' => 'w.o', 'order_id' => 'w.n', 'run_id' => 'w.n', 'number' => '1', 'form' => "'report'", 'content' => 'x.content', 'digest' => 'x.digest', 'state' => "case w.stage when 'in_review' then 'in_review' when 'failed' then 'refused' else 'passed' end", 'why' => "case w.stage when 'failed' then 'refused_by_a_review' end",
    'plan_version' => '1', 'input_digest' => "encode(sha256(('in' || w.n)::bytea), 'hex')", 'needs' => $quoted(['sales.view', 'reports.view']), 'deployment_id' => 'w.d', 'version_id' => 'w.d', 'review' => "case when w.looked then 'person' else 'checks' end", 'checked_at' => $ended,
    'checks' => $quoted([['key' => 'is_of_this_office', 'passed' => true], ['key' => 'has_its_sources', 'passed' => true], ['key' => 'says_what_is_missing', 'why' => 'something_is_missing_and_said', 'passed' => true]]),
    'settled_at' => "case when w.stage <> 'in_review' then {$ended} end", 'settled_by_user_id' => "case when w.looked and w.stage <> 'in_review' then w.reviewer end",
], 'bench_work w join bench_shapes x on x.v = w.h % 8 where w.made order by w.n');
DB::statement("update workforce_projects p set state = case when b.over and b.result is not null then 'completed' else 'running' end, whole_id = b.whole, result_id = case when b.over then b.result end, state_at = b.at + interval '3 days',
    verdict = case when b.over and b.result is not null then 'accepted' end, decided_by = case when b.over then b.manager end, decided_at = case when b.over then b.at + interval '3 days' end from bench_projects b where b.id = p.id");
$steps = "(select jsonb_agg(jsonb_build_object('key', 'step' || s.part, 'risk', 'routine', 'role', s.role, 'after', '[]'::jsonb, 'input', '{}'::jsonb, 'title', jsonb_build_object('en', 'Part ' || s.part, 'ar', 'الجزء ' || s.part), 'skill', null, 'method', 'sales_review', 'instead', '[]'::jsonb, 'deployment', s.d, 'mayBeMissing', false) order by s.part) from bench_work s where s.o = p.o and s.project = p.project and s.part between 1 and 4)";
$put('workforce_plans', [
    'id' => 'p.id', 'office_id' => 'p.o', 'project_id' => 'p.id', 'number' => '1', 'state' => "'accepted'", 'made_by' => "'playbook'", 'content' => "jsonb_build_object('cost', jsonb_build_object('state', 'nothing'), 'chief', p.chief, 'steps', {$steps})", 'digest' => "encode(sha256(('plan' || p.id)::bytea), 'hex')", 'accepted_as' => "'person'",
    'accepted_by' => 'p.manager', 'accepted_at' => 'p.at',
], 'bench_projects p');
DB::statement('update workforce_projects set plan_id = id');
$put('workforce_plan_steps', ['office_id' => 'p.o', 'project_id' => 'p.id', 'plan_id' => 'p.id', 'key' => "'step' || w.part", 'digest' => "encode(sha256(('step' || w.n)::bytea), 'hex')", 'order_id' => 'w.n', 'created_at' => 'p.at', 'updated_at' => 'p.at'], 'bench_projects p join bench_work w on w.o = p.o and w.project = p.project and w.part between 1 and 4');
$put('workforce_order_needs', ['office_id' => 'w.o', 'order_id' => 'w.n', 'needs_order_id' => 'b.n', 'kind' => "'finished'", 'created_at' => 'w.at', 'updated_at' => 'w.at'], 'bench_work w join bench_projects p on p.o = w.o and p.project = w.project join bench_work b on b.o = w.o and b.project = w.project and b.part = w.part - 1 where w.part between 2 and 4');

// ── Whether it was good enough, and what it took ─────────────────────────────────────────────

$put('workforce_reviews', [
    'id' => 'w.n', 'office_id' => 'w.o', 'order_id' => 'w.n', 'deliverable_id' => 'w.n', 'kind' => "'due'", 'level' => "'person'", 'why' => "'asked_by_its_risk'", 'state' => "case when w.stage = 'in_review' then 'waiting' else 'given' end", 'asked_by_deployment_id' => 'w.d', 'reviewer_user_id' => 'w.reviewer',
    'needs' => $quoted(['sales.view', 'reports.view']), 'digest' => 'x.digest', 'plan_version' => '1', 'worker_id' => 'w.d', 'worker_version_id' => 'w.d', 'method' => "case when w.stage <> 'in_review' then 'read_by_a_person' end", 'verdict' => "case w.stage when 'in_review' then null when 'failed' then 'refused' else 'accepted' end",
    'findings' => "'[]'", 'set_aside' => "'[]'", 'said' => "case when w.stage <> 'in_review' then 'The figures agree with the list.' end", 'given_at' => "case when w.stage <> 'in_review' then {$ended} + interval '2 hours' end", 'asked_for_it' => 'false',
], 'bench_work w join bench_shapes x on x.v = w.h % 8 where w.made and w.looked order by w.n');
$checks = [['before', 'may_be_worked_on', 'passed', 'critical', null], ['before', 'stays_in_its_office', 'passed', 'critical', null], ['before', 'says_what_it_is_for', 'passed', 'material', null], ['before', 'can_be_done', 'noted', 'material', 'a_part_will_be_missing'], ['before', 'is_paid_for', 'not_applicable', 'material', 'it_costs_nothing'],
    ['before', 'reads_fresh_books', 'passed', 'material', null], ['before', 'somebody_can_look', 'passed', 'minor', null], ['after', 'is_of_this_office', 'passed', 'critical', null], ['after', 'may_be_read_by_its_readers', 'passed', 'critical', null], ['after', 'agrees_with_the_engine', 'passed', 'critical', null],
    ['after', 'words_keep_to_the_figures', 'not_applicable', 'critical', 'nothing_was_worded'], ['after', 'money_is_named', 'passed', 'critical', null], ['after', 'law_has_its_rule', 'not_applicable', 'critical', 'no_question_of_law'], ['after', 'claims_no_act', 'not_applicable', 'critical', 'nothing_was_worded'], ['after', 'carries_no_instruction', 'passed', 'critical', null],
    ['after', 'is_what_was_asked', 'passed', 'material', null], ['after', 'has_its_sources', 'passed', 'material', null], ['after', 'says_what_is_missing', 'noted', 'material', 'something_is_missing_and_said'], ['after', 'research_has_its_pages', 'not_applicable', 'material', 'nothing_was_read_outside'], ['after', 'is_fresh_enough', 'passed', 'material', null], ['after', 'agrees_with_other_work', 'passed', 'minor', null]];
$table('bench_checks', ['moment' => 'text', 'key' => 'text', 'state' => 'text', 'severity' => 'text', 'why' => 'text'], $checks);
$put('workforce_checks', [
    'office_id' => 'w.o', 'order_id' => 'w.n', 'deliverable_id' => "case when c.moment = 'after' then w.n end", 'gate' => 'md5(w.n || c.moment)::uuid', 'moment' => 'c.moment', 'key' => 'c.key', 'severity' => 'c.severity',
    // One result in sixteen has one that did not hold, and two in three of those were put right.
    'state' => "case when c.key = 'has_its_sources' and w.h % 16 = 3 then 'failed' else c.state end", 'why' => "case when c.key = 'has_its_sources' and w.h % 16 = 3 then 'something_without_its_source' else c.why end", 'saw' => "'[]'", 'plan_version' => '1', 'deployment_id' => 'w.d', 'version_id' => 'w.d', 'list_version' => '1', 'rule_number' => '1',
], "bench_work w join bench_checks c on c.moment = 'before' or w.made where w.ran or w.made order by w.n");
$put('workforce_purses', [
    'id' => 'w.n', 'office_id' => 'w.o', 'run_id' => 'w.n', 'order_id' => 'w.n', 'deployment_id' => 'w.d', 'department_id' => 'w.dep', 'project_id' => 'p.id', 'role' => 'w.role', 'user_id' => 'w.manager', 'most' => $quoted(['calls' => 40, 'pages' => 40, 'tokens' => 200000, 'seconds' => 900]), 'pages' => '0', 'searches' => '0', 'seconds' => '4 + w.h % 90',
    'opened_times' => '1', 'opened_at' => 'w.at', 'heard_at' => $ended, 'closed_at' => "case when not ({$live}) then {$ended} end", 'projects' => "case when p.id is null then '[]' else jsonb_build_array(p.id) end",
], "bench_work w left join bench_projects p on p.o = w.o and p.project = w.project and w.part < 5 where w.ran and w.stage <> 'queued' order by w.n");
$put('workforce_skill_uses', [
    'office_id' => 'w.o', 'skill_key' => 'x.skill', 'version' => '1', 'on_behalf_of' => 'w.manager', 'deployment_id' => 'w.d', 'order_id' => 'w.n', 'state' => "case when w.h % 25 = 1 then 'needs_input' else 'done' end", 'why' => "case when w.h % 25 = 1 then 'say_first' end", 'took_ms' => '80 + w.h', 'sources' => "'[]'", 'made' => "'[]'",
    'rests_on' => $quoted(['sales.view', 'reports.view']), 'coverage' => $quoted(['of' => 3, 'what' => 'readings', 'covered' => 2]), 'cost' => '0', 'cost_currency' => "'USD'", 'used_at' => 'w.at',
], "bench_work w cross join generate_series(0, 1) k join bench_shapes x on x.v = (w.h + 3 * k) % 8 where w.ran and w.stage <> 'queued' order by w.n");
$put('workforce_knowledge_reads', [
    'office_id' => 'w.o', 'user_id' => 'w.manager', 'deployment_id' => 'w.d', 'order_id' => 'w.n', 'purpose' => "'recall'", 'about' => "{$title} || ' ' || {$oneOf('w.h', $purposes)}", 'items' => "case when w.n > 50 then jsonb_build_array('order:' || (w.n - 40), 'order:' || (w.n - 17)) else '[]' end", 'told' => '2', 'read_at' => 'w.at',
], "bench_work w where w.ran and w.stage <> 'queued' order by w.n");
$put('workforce_order_notes', [
    'office_id' => 'w.o', 'order_id' => 'w.n', 'kind' => "case when w.stage = 'needs_answer' then 'question' else 'evidence' end", 'said' => $oneOf('w.h', $purposes), 'open' => "w.stage = 'needs_answer'", 'by_deployment_id' => 'w.d',
], "bench_work w where w.stage = 'needs_answer' or w.h % 10 = 4 order by w.n");
$provider = DB::table('ai_providers')->insertGetId([
    'key' => 'invented', 'name' => 'Invented provider', 'name_ar' => 'مزوّد مبتكر', 'kind' => 'gateway', 'is_enabled' => false, 'created_at' => now(), 'updated_at' => now(),
]);
$model = DB::table('ai_models')->insertGetId(['ai_provider_id' => $provider, 'gateway_name' => 'invented-model', 'name' => 'Invented model', 'name_ar' => 'نموذج مبتكر', 'is_enabled' => false, 'cost_input_per_million' => 3, 'cost_output_per_million' => 15, 'created_at' => now(), 'updated_at' => now()]);
$put('ai_spend', [
    'ai_model_id' => (string) $model, 'user_id' => 'w.manager', 'state' => "'settled'", 'estimated_cost' => '0.02', 'actual_cost' => '0.015', 'cost_known' => 'true', 'prompt_tokens' => '900 + w.h', 'completion_tokens' => '200', 'purpose' => "'workforce_words'", 'reserved_at' => 'w.at', 'settled_at' => 'w.at', 'legal_entity_id' => 'f.legal_entity_id', 'module' => "'workforce'",
    'provider' => "'invented'", 'run_key' => "'workforce.run.' || w.n", 'tokens_held' => '2174', 'workforce_office_id' => 'w.o', 'workforce_department_id' => 'w.dep', 'workforce_deployment_id' => 'w.d', 'workforce_role' => 'w.role', 'workforce_order_id' => 'w.n', 'workforce_orders' => 'jsonb_build_array(w.n)', 'workforce_run_id' => 'w.n', 'workforce_purse_id' => 'w.n',
    'workforce_project_id' => 'p.id', 'workforce_projects' => "case when p.id is null then '[]' else jsonb_build_array(p.id) end", 'workforce_skill' => 'x.skill', 'calls' => '1', 'created_at' => 'w.at', 'updated_at' => 'w.at',
], "bench_work w {$own} cross join generate_series(0, 1) k join bench_shapes x on x.v = (w.h + 3 * k) % 8 left join bench_projects p on p.o = w.o and p.project = w.project and w.part < 5 where w.paid and w.ran and w.stage <> 'queued' order by w.n");
$put('workforce_kept_results', [
    'id' => 'w.n', 'office_id' => 'w.o', 'skill_key' => 'x.skill', 'skill_version' => '1', 'digest' => "encode(sha256(('kept' || w.n)::bytea), 'hex')", 'result' => 'x.answer', 'rests_on' => $quoted(['sales.view', 'reports.view']), 'used_again' => '1', 'made_at' => 'w.at', 'good_until' => "w.at + interval '1 day'", 'run_id' => 'w.n',
], 'bench_work w join bench_shapes x on x.v = w.h % 8 where w.made and w.h % 20 = 7 order by w.n');
$put('workforce_result_uses', ['office_id' => 'w.o', 'kept_result_id' => 'w.n', 'deployment_id' => 'w.d', 'order_id' => 'w.n', 'skill_key' => 'x.skill', 'on_day' => 'w.at::date', 'used_at' => 'w.at'], 'bench_work w join bench_shapes x on x.v = w.h % 8 where w.made and w.h % 20 = 7 order by w.n');
$put('workforce_feedback', [
    'office_id' => 'w.o', 'order_id' => 'w.n', 'deliverable_id' => 'w.n', 'deployment_id' => 'w.d', 'version_id' => 'w.d', 'verdict' => $oneOf('w.h / 20', ['useful', 'useful', 'incomplete', 'wrong']), 'reason' => "'The branch in the north is missing.'", 'needs' => $quoted(['sales.view', 'reports.view']), 'said_by' => 'w.manager', 'said_at' => $ended,
    'state' => "case when w.at < now() - interval '20 days' then 'rejected' else 'open' end", 'reviewed_by' => "case when w.at < now() - interval '20 days' then w.reviewer end", 'reviewed_at' => "case when w.at < now() - interval '20 days' then w.at + interval '1 day' end",
], 'bench_work w where w.made and w.h % 20 = 5 order by w.n');

// ── What is said, remembered, learned and judged ─────────────────────────────────────────────

$put('workforce_messages', [
    'id' => 'w.n', 'office_id' => 'w.o', 'kind' => $oneOf('w.h', ['note', 'clarification', 'evidence', 'handover']), 'order_id' => 'w.n', 'from_deployment_id' => 'w.d', 'on_behalf_of' => 'w.manager', 'to_user_id' => 'case when w.h % 10 < 5 then w.manager end', 'to_deployment_id' => 'case when w.h % 10 >= 5 then (select b.manager_deployment_id from workforce_deployments b where b.id = w.d) end',
    'words' => $oneOf('w.h', $purposes), 'refs' => "'[]'", 'needs' => "'[]'",
], 'bench_work w where w.h % 5 = 0 order by w.n');
$put('workforce_message_reads', ['office_id' => 'm.office_id', 'message_id' => 'm.id', 'user_id' => 'm.to_user_id', 'why' => "'to_you'", 'told_at' => 'm.created_at', 'read_at' => "case when m.created_at < now() - interval '2 days' then m.created_at + interval '1 hour' end", 'created_at' => 'm.created_at'], 'workforce_messages m where m.to_user_id is not null');
$put('workforce_schedules', [
    'id' => 's.id', 'office_id' => 's.office', 'does' => "'work'", 'deployment_id' => 's.id', 'version_id' => 's.id', 'key' => "'usual'", 'said' => $quoted(['at' => '08:00', 'key' => 'usual', 'every' => 'workday', 'skill' => 'open_task']), 'names' => $quoted($both('What is usual', 'العمل المعتاد')), 'every' => $oneOf('s.nr', ['workday', 'week', 'month']),
    'at' => "'08:00'", 'on_day' => 'case when s.nr % 3 > 0 then 1 end', 'skill_key' => "'open_task'", 'input' => "'{}'", 'priority' => "'normal'", 'risk' => "'routine'", 'state' => "case when s.state = 'active' then 'on' else 'ended' end", 'state_why' => "case when s.state <> 'active' then 'version_is_another' end", 'state_at' => 's.since', 'zone' => "'Asia/Kuwait'",
    'next_at' => "case when s.state = 'active' then now() + (1 + s.nr % 30) * interval '10 hours' end", 'last_came_to' => "'given'", 'last_at' => "now() - interval '1 day'", 'last_slot' => "to_char(now() - interval '1 day', 'YYYY-MM-DD')", 'last_order_id' => '(select max(w.n) from bench_work w where w.d = s.id)', 'missed_in_a_row' => '0',
] + $old, 'bench_who s');
$put('workforce_heard', [
    'office_id' => 'w.o', 'trigger' => $quoted(TriggerCatalogue::ALERT_RAISED), 'version' => '1', 'key' => "'alert:' || w.n", 'facts' => "'{}'", 'is_critical' => 'w.h % 7 = 0', 'happened_at' => 'w.at', 'heard_at' => 'w.at', 'state' => $oneOf('w.h / 20', ['given', 'nothing', 'joined']), 'why' => "'nobody_listens'", 'settled_at' => 'w.at', 'orders' => 'jsonb_build_array(w.n)', 'serves' => "'[]'",
], 'bench_work w where w.h % 20 = 9 order by w.n');

$words = [];

foreach (['clinics' => 'العيادات', 'pharmacies' => 'الصيدليات', 'the cold store' => 'مخزن التبريد', 'the branch in the north' => 'فرع الشمال', 'suppliers' => 'الموردين', 'the web shop' => 'المتجر الإلكتروني', 'bandages' => 'الضمادات', 'sun creams' => 'واقيات الشمس', 'the season' => 'الموسم', 'returned goods' => 'المرتجعات'] as $en => $ar) {
    foreach (['sales fall by a quarter in the month of fasting' => 'تنخفض المبيعات نحو الربع في رمضان', 'the margin is counted after the discount' => 'يُحسب الهامش بعد الخصم', 'orders are placed six weeks ahead' => 'تُرسل الطلبات قبل ستة أسابيع', 'receivables are called after thirty days' => 'تُتابع الذمم بعد ثلاثين يوماً', 'the price is agreed once a year' => 'يُتفق على السعر مرة في السنة', 'stock is counted on Thursday' => 'يُجرد المخزون يوم الخميس'] as $saysEn => $saysAr) {
        foreach (['en' => [ucfirst($en), "For {$en} {$saysEn}."], 'ar' => [$ar, "في {$ar} {$saysAr}."]] as $language => [$about, $text]) {
            $words[] = [count($words), $about, $text, $language, Words::line($about, $text)];
        }
    }
}

$table('bench_words', ['v' => 'int', 'about' => 'text', 'text' => 'text', 'language' => 'text', 'folded' => 'text'], $words);
$layer = "case when k % 10 < 2 then 'company' when k % 10 < 4 then 'work' else 'employee' end";
$state = "case when k % 13 = 5 then 'proposed' when k % 13 = 6 then 'expired' else 'approved' end";
$put('workforce_knowledge', [
    'office_id' => 's.office', 'layer' => $layer, 'visibility' => "'office'", 'department_id' => 'case when k % 10 between 2 and 3 then s.department end', 'deployment_id' => 'case when k % 10 >= 4 then s.id end', 'kind' => $oneOf('k', ['instruction', 'observation', 'correction']), 'about' => 'x.about', 'text' => 'x.text', 'language' => 'x.language', 'known_as' => "'[]'",
    'source_kind' => "'person'", 'source_id' => 's.manager', 'authority' => "'person'", 'observed_on' => 'a.at::date', 'valid_until' => "case when k % 13 = 6 then (now() - interval '9 days')::date end", 'state' => $state, 'needs' => "'[]'", 'flags' => "'[]'", 'said_by_user_id' => 's.manager', 'decided_by' => "case when k % 13 <> 5 then {$owner->id} end", 'decided_by_rule' => 'false', 'decided_at' => 'case when k % 13 <> 5 then a.at end',
    'folded' => 'x.folded', 'digest' => "encode(sha256((s.id || ':' || k)::bytea), 'hex')",
], "bench_who s cross join generate_series(1, 40) k cross join lateral (select now() - k * interval '8 days' as at) a join bench_words x on x.v = (s.id * 7 + k) % ".count($words));
$put('workforce_materials', [
    'office_id' => 'b.office', 'department_id' => 'case when k % 2 = 0 then b.id end', 'kind' => $oneOf('k', ['procedure', 'policy', 'standard', 'example']), 'title' => "b.en || ' ' || k", 'language' => 'x.language', 'version' => '1', 'text' => 'repeat(x.text || chr(10), 20)', 'digest' => "encode(sha256((b.id || ':' || k)::bytea), 'hex')", 'folded' => 'x.folded', 'flags' => "'[]'", 'needs' => "'[]'",
    'state' => "case when k = 1 then 'read' else 'approved' end", 'read_by' => (string) $owner->id, 'read_at' => $begin, 'effective_from' => $begin, 'made_by' => $person('b.office', '0'), 'approved_by' => (string) $owner->id, 'approved_at' => $begin, 'lock_version' => '1',
] + $old, 'bench_departments b cross join generate_series(1, 6) k join bench_words x on x.v = (b.id * 3 + k) % '.count($words));
$put('workforce_exercises', [
    'office_id' => 's.office', 'role' => 's.role', 'kind' => "'arithmetic'", 'skill' => $oneOf('s.nr', $skills), 'version' => '1', 'title' => $oneOf('s.nr', $titles), 'input' => "'{}'", 'expects' => $quoted([['at' => 'figure.net_profit', 'is' => '155.000 KWD']]), 'reckoning' => "'830.000 over three orders'", 'state' => "'approved'",
    'made_by' => 's.manager', 'approved_by' => (string) $owner->id, 'approved_at' => 's.since', 'lock_version' => '1',
] + $old, 'bench_who s where s.nr < 40');
$put('workforce_curricula', [
    'office_id' => 's.office', 'role' => 's.role', 'title_en' => "'What is known with us ' || s.nr", 'title_ar' => "'ما يُعرف عندنا ' || s.nr", 'version' => '1', 'knows' => $quoted([$both('An order is not an invoice', 'الفرق بين الطلب والفاتورة')]), 'materials' => "'[]'", 'exercises' => "'[]'", 'comes_first' => "'[]'", 'holds_days' => '90',
    'state' => "'approved'", 'made_by' => 's.manager', 'approved_by' => (string) $owner->id, 'approved_at' => 's.since', 'lock_version' => '1',
] + $old, 'bench_who s where s.nr < 25');
// Each version was tried once, and the one that counts four times.
$put('workforce_trials', [
    'id' => "s.id + k * {$many}", 'office_id' => 's.office', 'deployment_id' => 's.id', 'version_id' => "case when k < 3 then s.id + k * {$many} else s.id end", 'digest' => 't.digest', 'curriculum' => 's.role', 'curriculum_version' => "'1'", 'is_whole' => 'true', 'asked' => "'[]'", 'state' => "'ended'", 'passed' => 'k <> 1',
    'covers' => "(select jsonb_agg(one -> 'key') from jsonb_array_elements(t.terms -> 'skills') one)", 'right_count' => 'case when k = 1 then 18 else 20 end', 'wrong_count' => 'case when k = 1 then 2 else 0 end', 'not_run_count' => '0', 'asked_by' => 's.manager', 'asked_at' => 'a.at', 'began_at' => 'a.at', 'ended_at' => "a.at + interval '4 minutes'", 'holds_until' => "(now() + interval '200 days')::date",
], "bench_who s join bench_terms t using (role) cross join generate_series(0, 5) k cross join lateral (select case when k in (1, 2) then s.since - k * interval '10 days' else now() - (k * 40 + 5) * interval '1 day' end as at) a where s.state <> 'draft'");
$put('workforce_trial_answers', [
    'office_id' => 't.office_id', 'trial_id' => 't.id', 'position' => 'k', 'exercise' => "'financial_analysis.' || k", 'exercise_version' => "'1'", 'kind' => $oneOf('k', ['arithmetic', 'result', 'rights', 'hostile', 'law', 'refusal']), 'skill' => $oneOf('k / 3', $skills), 'state' => "case when k <= t.wrong_count then 'wrong' else 'right' end", 'why' => "case when k <= t.wrong_count then 'a_figure_differs' end",
    'points' => $quoted(array_map(static fn (int $i): array => ['at' => 'figure.'.$i, 'got' => '780.000 KWD', 'right' => true, 'expected' => '780.000 KWD'], range(1, 6))), 'took_ms' => '300 + k',
], 'workforce_trials t cross join generate_series(1, 20) k');
$measured = [];

foreach ($roles as $one) {
    foreach (MeasureCatalogue::of($one->department, $one->key) as $measure) {
        $measured[] = [$one->key, $measure];
    }
}

$table('bench_measures', ['role' => 'text', 'measure' => 'text'], $measured);
$put('workforce_measures', [
    'office_id' => 's.office', 'deployment_id' => 's.id', 'version_id' => 's.id', 'measure' => 'm.measure', 'from_on' => "(date_trunc('month', now()) - k * interval '1 month')::date", 'until_on' => "(date_trunc('month', now()) - (k - 1) * interval '1 month' - interval '1 day')::date", 'state' => $oneOf('s.nr + k', ['verified', 'sampled', 'self']), 'numerator' => '18', 'denominator' => '20',
    'sample' => '20', 'of_all' => '24', 'least_sample' => '20', 'method_version' => '1', 'extra' => "'{}'", 'created_at' => "date_trunc('month', now()) - (k - 1) * interval '1 month'",
], "bench_who s join bench_measures m using (role) cross join generate_series(1, 9) k where s.state = 'active'");

$meetings = 'bench_people p cross join generate_series(1, '.($small ? 4 : 40).') k';
DB::statement("create temp table bench_meetings as select row_number() over () as id, p.office, p.id as caller, k, now() - k * interval '8 days' + p.nr * interval '40 minutes' as at, (select min(b.id) + ({$thrown("'meeting' || p.id || ':' || k", 1000)} % count(*)) from bench_staff b where b.office = p.office) as guest from {$meetings} where p.nr < 5");
$over = "m.at < now() - interval '9 days'";
$put('workforce_meetings', [
    'id' => 'm.id', 'office_id' => 'm.office', 'kind' => $oneOf('m.id', ['work', 'review', 'planning']), 'subject' => $oneOf('m.id', $titles), 'aim' => $oneOf('m.id', $purposes), 'agenda' => $quoted([$titles[0], $titles[2]]), 'evidence' => "'[]'", 'limits' => "'[]'", 'state' => "case when {$over} then 'ended' else 'open' end", 'called_by' => 'm.caller', 'opened_at' => 'm.at',
    'ended_at' => "case when {$over} then m.at + interval '40 minutes' end", 'outcome' => "case when {$over} then 'ended' end", 'last_did_at' => 'm.at', 'keeps_words' => 'false', 'lock_version' => '1', 'created_at' => 'm.at', 'updated_at' => 'm.at',
], 'bench_meetings m');
$put('workforce_meeting_people', ['office_id' => 'm.office', 'meeting_id' => 'm.id', 'user_id' => 'b.id', 'joined_at' => 'm.at', 'last_did_at' => 'm.at', 'left_at' => "case when {$over} then m.at + interval '40 minutes' end", 'stays' => "'[]'", 'created_at' => 'm.at', 'updated_at' => 'm.at'], 'bench_meetings m join bench_people b on b.office = m.office and b.nr < 4');
$put('workforce_meeting_people', ['office_id' => 'm.office', 'meeting_id' => 'm.id', 'deployment_id' => 'm.guest', 'stays' => "'[]'", 'created_at' => 'm.at', 'updated_at' => 'm.at'], 'bench_meetings m');
$put('workforce_meeting_items', [
    'office_id' => 'm.office', 'meeting_id' => 'm.id', 'kind' => $oneOf('i', ['question', 'evidence', 'option', 'decision', 'said', 'said']), 'words' => $oneOf('m.id + i', $purposes), 'by_user_id' => 'm.caller', 'refs' => "'[]'", 'needs' => "'[]'", 'state' => $oneOf('i', ['answered', 'noted', 'noted', 'proposed', 'noted', 'noted']), 'belongs_to' => "'here'", 'lock_version' => '1', 'created_at' => 'm.at', 'updated_at' => 'm.at',
], 'bench_meetings m cross join generate_series(0, 5) i');

// ── What was allowed, what it may cost, and what changed in the house ────────────────────────

$asks = "(w.stage = 'needs_approval' or (w.h % 50 = 11 and w.made))";
$put('approvals', [
    'id' => "{$approval} + {$many} + w.n", 'operation' => "'workforce.work.approve'", 'subject_type' => $quoted('App\\Models\\WorkforceOrder'), 'subject_id' => 'w.n', 'subject_version' => "'1'", 'scope_kind' => $scope[0], 'legal_entity_id' => 'f.legal_entity_id', 'workforce_office_id' => $scope[1], 'payload' => "jsonb_build_object('office', w.o, 'order', w.n, 'acts', jsonb_build_array('spend'), 'level', 2)",
    'payload_digest' => "encode(sha256(('w' || w.n)::bytea), 'hex')", 'status' => "case when w.stage = 'needs_approval' then 'pending' else 'approved' end", 'requested_by' => 'w.manager', 'requested_at' => 'w.at', 'decided_by' => "case when w.stage <> 'needs_approval' then {$owner->id} end", 'decided_at' => "case when w.stage <> 'needs_approval' then w.at end", 'idempotency_key' => "'bench:w' || w.n",
], "bench_work w join workforce_offices f on f.id = w.o where {$asks}");
DB::statement("select setval(pg_get_serial_sequence('approvals', 'id'), (select max(id) from approvals))");
$put('workforce_grants', [
    'id' => 's.id', 'office_id' => 's.office', 'deployment_id' => 's.id', 'permissions' => $quoted(['inventory.view_valuation']), 'acts' => "'[]'", 'fields' => "'[]'", 'purpose' => "'A list of the shortages'", 'because' => "'The buyer has no account here.'", 'state' => "case when s.nr % 10 = 0 then 'in_force' else 'taken_back' end", 'ends_at' => "now() + interval '9 days'",
    'asked_by' => 's.manager', 'asked_at' => "now() - interval '9 days'", 'given_by' => (string) $owner->id, 'given_at' => "now() - interval '8 days'", 'approval_id' => "{$approval} + s.id", 'ended_by' => "case when s.nr % 10 > 0 then {$owner->id} end", 'ended_at' => "case when s.nr % 10 > 0 then now() - interval '2 days' end", 'lock_version' => '1', 'created_at' => "now() - interval '9 days'", 'updated_at' => 'now()',
], "bench_who s where s.nr % 5 = 0 and s.state = 'active'");
$put('workforce_holds', [
    'office_id' => 's.office', 'scope' => "'employee'", 'kind' => "'pause'", 'deployment_id' => 's.id', 'why' => "'The list of products is being cleaned up.'", 'asked_by' => 's.manager', 'asked_at' => "now() - interval '20 days'", 'ran' => "'[]'", 'confirmed_at' => "now() - interval '20 days'",
    'lifted_by' => 'case when s.nr % 30 > 0 then s.manager end', 'lifted_at' => "case when s.nr % 30 > 0 then now() - interval '19 days' end", 'created_at' => "now() - interval '20 days'", 'updated_at' => 'now()',
], 'bench_who s where s.nr % 6 = 0');
$put('workforce_policies', ['office_id' => 'f.id', 'act' => "case k when 0 then 'research_public' else 'notify' end", 'department_id' => '(select b.id from bench_departments b where b.office = f.id and b.place = k + 1)', 'rule' => "'approve'", 'because' => "'Somebody looks at each question first.'", 'set_by' => (string) $owner->id, 'set_at' => $begin] + $old, 'workforce_offices f cross join generate_series(0, 3) k');
$put('workforce_budgets', [
    'id' => 'b.id', 'office_id' => 'b.office', 'version' => '1', 'scope' => "case when b.place = 1 then 'office' else 'department' end", 'department_id' => 'case when b.place > 1 then b.id end', 'currency' => "'USD'", 'month_money' => '5000', 'run_money' => '0.5', 'month_usd' => '5000', 'run_usd' => '0.5', 'limits' => "'[]'", 'paid_sources' => $quoted(['invented']), 'when_near' => "'urgent_only'", 'because' => "'Words for the results.'",
    'state' => "'in_force'", 'approval_id' => "{$approval} + (select min(s.id) from bench_who s where s.office = b.office and s.state <> 'draft')", 'asked_by' => (string) $owner->id, 'decided_by' => (string) $owner->id, 'decided_at' => $begin, 'words' => $quoted(['title' => 'ميزانية', 'lines' => ['بحد أقصى 0.50 USD للتشغيل الواحد']]),
] + $old, 'bench_departments b');
$put('workforce_cost_shares', ['office_id' => 'f.id', 'version' => '1', 'how' => "'equal'", 'parts' => "'{}'", 'from_on' => $begin, 'because' => "'All of them use it alike.'", 'decided_by' => (string) $owner->id, 'created_at' => $begin], "workforce_offices f where f.kind = 'group'");
$put('workforce_quality_rules', ['office_id' => 'f.id', 'number' => '1', 'body' => $quoted(['look' => ['routine' => 'checks', 'moderate' => 'reviewer', 'sensitive' => 'person'], 'kinds' => [], 'sample' => ['routine' => 20, 'moderate' => 15, 'sensitive' => 25], 'books_days' => 2, 'departments' => [], 'public_days' => 180, 'least_sample' => 20]), 'why' => "'One result in five is looked at.'", 'made_by' => (string) $owner->id, 'created_at' => $begin], 'workforce_offices f');
$put('workforce_knowledge_terms', ['office_id' => 'f.id', 'kind' => 'k', 'by_rule' => 'true', 'stays_days' => '365', 'forget_after_days' => '365', 'set_by' => (string) $owner->id] + $old, "workforce_offices f cross join unnest(array['observation', 'draft']) k");
$put('workforce_public_knowledge', ['kind' => "'concept'", 'title_en' => 'x.about', 'title_ar' => 'x.about', 'text_en' => 'x.text', 'text_ar' => 'x.text', 'source_name' => "'Example handbook'", 'source_url' => "'https://handbook.example/' || x.v", 'as_of' => $begin, 'state' => "'approved'", 'decided_at' => $begin, 'folded' => 'x.folded', 'digest' => "encode(sha256(('public' || x.v)::bytea), 'hex')"] + $old, 'bench_words x where x.v % 3 = 0');
$put('workforce_lessons', [
    'id' => 'w.n', 'office_id' => 'w.o', 'order_id' => 'w.n', 'deliverable_id' => 'w.n', 'deployment_id' => 'w.d', 'title' => $title, 'language' => "'ar'", 'recommended' => $oneOf('w.h', $purposes), 'assumed' => "'[]'", 'source' => $quoted(['kind' => 'person']), 'needs' => "'[]'", 'state' => "case when w.n % 3 = 0 then 'draft' else 'reviewed' end", 'cause' => "'likely'", 'better' => "'One thing at a time.'", 'made_by' => 'w.manager',
    'written_by' => 'jsonb_build_array(w.manager)', 'reviewed_by' => 'case when w.n % 3 > 0 then w.reviewer end', 'reviewed_at' => 'case when w.n % 3 > 0 then w.at end', 'lock_version' => '1',
], 'bench_work w where w.made and w.h % 100 = 13');
$put('workforce_templates', ['id' => 's.id', 'office_id' => 's.office', 'role_key' => 's.role', 'department_key' => 's.field', 'title_en' => 't.en', 'title_ar' => 't.ar', 'about_en' => 't.about_en', 'about_ar' => 't.about_ar', 'version' => '1', 'made_by' => 's.manager', 'lock_version' => '1'] + $old, 'bench_who s join bench_terms t using (role) where s.nr < 8');
$put('workforce_template_versions', ['office_id' => 's.office', 'template_id' => 's.id', 'number' => '1', 'terms' => 't.terms', 'made_by' => 's.manager', 'written_by' => 'jsonb_build_array(s.manager)', 'created_at' => $begin], 'bench_who s join bench_terms t using (role) where s.nr < 8');
$put('workforce_approvers', ['office_id' => 'p.office', 'field' => $oneOf('p.nr', ['law', 'audit', 'finance']), 'user_id' => 'p.id', 'because' => "'Its counsel approves whoever works on the law.'", 'named_by' => (string) $owner->id, 'named_at' => $begin], 'bench_people p where p.nr < 3');
$put('workforce_preferences', ['user_id' => 'p.id', 'office_id' => 'p.office', 'kind' => "'language'", 'text' => "'ar'"] + $old, 'bench_people p');
$put('workforce_saved_views', ['office_id' => 'p.office', 'user_id' => 'p.id', 'name' => "'What waits'", 'page' => "'orders'", 'view' => $quoted(['stage' => 'in_review'])] + $old, 'bench_people p');
$put('workforce_staffing_proposals', ['office_id' => 'p.office', 'key' => "'appoint:' || p.nr", 'answer' => "'put_aside'", 'reasons' => "'[]'", 'said' => $quoted(['kind' => 'appoint', 'role' => 'financial_analyst', 'deployments' => [], 'reasons' => []]), 'because' => "'Not this year.'", 'answered_by' => 'p.id', 'answered_at' => "now() - interval '30 days'"], 'bench_people p where p.nr < 3');
$put('workforce_advice_taken', ['office_id' => 's.office', 'kind' => "'train'", 'did' => "'trial_begun'", 'deployment_id' => 's.id', 'because' => $quoted([['key' => 'rework', 'count' => 3, 'of' => 10, 'share' => null, 'issue' => null, 'work' => null]]), 'done_to_id' => 's.id', 'count' => '1', 'by_user_id' => 's.manager', 'advised_at' => "now() - interval '40 days'", 'at' => "now() - interval '39 days'", 'note' => "encode(sha256(('advice' || s.id)::bytea), 'hex')"], 'bench_who s where s.nr % 9 = 4');
$put('workforce_paid_answers', ['office_id' => 'w.o', 'run_id' => 'w.n', 'digest' => "encode(sha256(('paid' || w.n)::bytea), 'hex')", 'model' => "'invented-model'", 'answer' => "'An answer that was paid for.'", 'paid_at' => 'now()'], "bench_work w where {$live}");

// ── What was told of all that ────────────────────────────────────────────────────────────────

$moved = static fn (string $from, string $to, string $why = 'null'): string => "jsonb_build_object('from', {$from}, 'to', {$to}, 'why', {$why})";
$step = "jsonb_build_object('step', %s, 'skill', null, 'state', 'running', 'steps_done', %d, 'steps_known', 5)";
$ran = "w.ran and w.stage <> 'queued'";
$tells = [
    ["'order.given'", 'w.at', 'person', "jsonb_build_object('kind', 'direct', 'risk', w.risk, 'stage', 'queued', 'parent', null, 'priority', 'normal')", 'true', false],
    ["'order.stage'", "w.at + interval '20 seconds'", 'employee', $moved("'queued'", "'running'"), $ran, false],
    ["'run.began'", "w.at + interval '20 seconds'", 'employee', "jsonb_build_object('attempt', 1, 'steps_known', null)", $ran, true],
    ...array_map(static fn (string $one, int $at): array => ["'run.step'", "w.at + interval '".(21 + $at * 5)." seconds'", 'employee', sprintf($step, "'{$one}'", $at), $ran.($at > 1 ? " and not ({$live})" : ''), true], ['recall', 'commerce', 'analysis', 'result', 'check'], range(0, 4)),
    ["'deliverable.made'", $ended, 'employee', "jsonb_build_object('kind', 'report', 'number', 1, 'deliverable', w.n)", 'w.made', true],
    ["'run.ended'", $ended, 'employee', "jsonb_build_object('why', {$reason}, 'outcome', w.stage, 'steps_done', 5, 'steps_known', 5)", "{$ran} and not ({$live})", true],
    ["'review.asked'", $ended, 'employee', "jsonb_build_object('kind', 'due', 'review', w.n, 'deliverable', w.n)", 'w.made and w.looked', true],
    ["'review.given'", "{$ended} + interval '2 hours'", 'person', "jsonb_build_object('review', w.n, 'verdict', 'accepted', 'deliverable', w.n)", "w.made and w.looked and w.stage <> 'in_review'", true],
    ["'order.stage'", $ended, 'employee', $moved("'running'", 'w.stage', $reason), "{$ran} and not ({$live})", false],
    ["'message.sent'", 'w.at', 'employee', "jsonb_build_object('kind', 'note', 'message', w.n)", 'w.h % 5 = 0', false],
];
$told('the events');
$columns = 'office, at, type, actor_kind, actor_id, deployment, orders, run, department, facts';
DB::statement("create temp table bench_told ({$columns}) as ".implode(' union all ', array_map(static fn (array $one): string => "select w.o, {$one[1]}, {$one[0]}, '{$one[2]}', ".($one[2] === 'person' ? 'w.manager' : 'w.d').', w.d, w.n, '.($one[5] ? 'w.n' : 'null::bigint').", null::bigint, {$one[3]} from bench_work w where {$one[4]}", $tells)));
DB::statement("insert into bench_told select s.office, s.since + g.at, g.type, 'person', s.manager, s.id, null, null, s.department, g.facts from bench_who s cross join lateral (values
    ('version.stage', jsonb_build_object('from', 'draft', 'to', 'testing', 'number', 3), interval '-2 hours'), ('version.stage', jsonb_build_object('from', 'testing', 'to', 'approved', 'number', 3), interval '-1 hour'),
    ('deployment.stage', jsonb_build_object('from', 'approved', 'to', 'active', 'version', 3), interval '0'), ('deployment.placed', jsonb_build_object('leads', false, 'days_changed', false, 'manager_changed', true), interval '90 days')) g(type, facts, at) where s.state <> 'draft'");
$put('workforce_events', [
    'office_id' => 't.office', 'seq' => 'row_number() over (partition by t.office order by t.at, t.orders)', 'type' => 't.type', 'version' => "case t.type when 'deployment.placed' then 2 else 1 end", 'at' => 'least(t.at, now())', 'actor_kind' => 't.actor_kind', 'actor_id' => 't.actor_id', 'deployment_id' => 't.deployment', 'order_id' => 't.orders', 'run_id' => 't.run', 'department_id' => 't.department', 'facts' => 't.facts',
], 'bench_told t order by t.at');
DB::statement('update workforce_offices f set last_seq = (select coalesce(max(e.seq), 0) from workforce_events e where e.office_id = f.id)');
$put('workforce_event_reasons', ['office_id' => 'e.office_id', 'seq' => 'e.seq', 'deployment_id' => 'e.deployment_id', 'said' => "'What is asked of the department goes through one place.'", 'created_at' => 'e.at'], "workforce_events e where e.type = 'deployment.placed'");
$put('audit_logs', [
    'user_id' => 'w.manager', 'actor_type' => "'user'", 'actor_label' => "'manager@bench.example.test'", 'action' => "'workforce.order.given'", 'subject_type' => $quoted('App\\Models\\WorkforceOrder'), 'subject_id' => 'w.n', 'legal_entity_id' => 'f.legal_entity_id', 'changes' => "'{}'", 'context' => "jsonb_build_object('office_id', w.o, 'task_id', {$task} + w.n, 'deployment_id', w.d)", 'created_at' => 'w.at',
], "bench_work w {$own} order by w.n");
DB::commit();

/** Every number was given by hand, so each table goes on behind its last one. */
foreach (DB::select("select c.relname as t from pg_class c join pg_attribute a on a.attrelid = c.oid where c.relname like 'workforce%' and c.relkind = 'r' and a.attname = 'id' and pg_get_serial_sequence(c.relname, 'id') is not null") as $row) {
    DB::statement("select setval(pg_get_serial_sequence('{$row->t}', 'id'), (select coalesce(max(id), 0) + 1 from {$row->t}), false)");
}

foreach (array_keys($written) as $one) {
    DB::statement("analyze {$one}");
}

// ── Desks, by the product, and the house as it was before ────────────────────────────────────

foreach ($offices as $at => $office) {
    $was = hrtime(true);
    $upkeep(static fn () => app(Seats::class)->settle($office->refresh(), 'the_benchmark'));
    $seated = DB::table('workforce_seats')->where('office_id', $office->id)->whereNull('left_at')->count();
    $told(sprintf('%d of %d have a desk in office %d, laid in %.1f s', $seated, $sizes[$at], $office->id, (hrtime(true) - $was) / 1e9));
}

$former = $small ? 4 : 30;
DB::statement("update workforce_layouts set number = number + {$former} where state <> 'draft'");
DB::statement("insert into workforce_layouts (office_id, number, state, body, why, made_by, lock_version, published_at, created_at, updated_at) select l.office_id, k, 'past', l.body, 'published', {$owner->id}, 1, now() - (40 - k) * interval '9 days', now() - (40 - k) * interval '9 days', now() - (40 - k) * interval '9 days'
    from workforce_layouts l cross join generate_series(1, {$former}) k where l.state = 'current'");
DB::statement('analyze workforce_layouts, workforce_seats, workforce_events');

// ── What there is now, and what there is not ─────────────────────────────────────────────────

$why = [
    'workforce_room_sets' => 'a room of one\'s own is drawn by hand, a handful in a house', 'workforce_offices' => '', 'workforce_office_members' => '',
];
$sum = 0;

foreach (DB::select("select tablename as t from pg_tables where schemaname = 'public' and tablename like 'workforce%' order by 1") as $row) {
    $count = (int) DB::table($row->t)->count();
    $sum += $count;
    $count === 0 && printf("  not filled: %s, %s\n", $row->t, $why[$row->t] ?? 'NOBODY SAID WHY: this script does not know the table');
    ($count > 5000 || in_array($row->t, ['workforce_deployments', 'workforce_layouts', 'workforce_offices'], true)) && printf("  %-34s %s\n", $row->t, number_format($count));
}

printf("%s records of the center and %s tasks, %s in all, in %.0f s\n", number_format($sum), number_format($works), DB::selectOne("select pg_size_pretty(sum(pg_total_relation_size(quote_ident(tablename)::regclass))) as size from pg_tables where schemaname = 'public' and tablename like 'workforce%'")->size, (hrtime(true) - $began) / 1e9);
