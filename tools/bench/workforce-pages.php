#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * What the pages of the AI Workforce Center cost to open, as `strategy-pages.php` says it of the strategic center:
 * the same switches, the same columns, and two more: how many rows the database read and how large the answers are.
 *
 *   php tools/bench/workforce-pages.php --database=premier_bench_v6                       # in the largest office, as the owner
 *   php tools/bench/workforce-pages.php --database=premier_bench_v6 --reader=one          # as somebody who holds one company
 *   php tools/bench/workforce-pages.php --database=premier_bench_v6 --office=5            # the office of the group
 *   php tools/bench/workforce-pages.php --database=premier_bench_v6 --grows=yes           # how many questions each address asks in each office, or in those named: --grows=4,1
 *   php tools/bench/workforce-pages.php --database=premier_bench_v6 --show=/tower         # what is asked again and what takes long
 *
 * `workforce-pages.json` names what each page asks for; `CENTER=workforce asked-by-pages.mjs` writes it. Beside the
 * pages stand, by a name of their own: the office as it opens and what changed in it since a number, which a window
 * asks every few seconds; the other addresses a page asks again while work goes on; the general search with the center
 * on; what an employee remembers, with the rights of the person and its own; and the files.
 *
 * A list has 700 ms, one record 1000, what asks every register at once 2000, the office as it opens 1000, what
 * changed 150 and a check that is asked again and again 150. It ends with 1 where an address breaks, or where `--grows`
 * finds one that asks more the more employees there are.
 */
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Recall;
use App\Domain\Workforce\Knowledge\RecallLimits;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Staff\Terms;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

require __DIR__.'/pages-asked.php';

$asked = new PagesAsked(['database' => 'premier_bench', 'runs' => 3, 'page' => '', 'json' => '', 'user' => 0, 'show' => '', 'office' => 0, 'reader' => 'owner', 'grows' => ''], ['workforce']);
$options = $asked->options;
// A file is ordered here and built by nobody.
Queue::fake();

const EVERY = 'workforce.(what opening the platform asks)';
/** What asks every register at once, and what shows one record. Everything else is a list. */
const WIDE = ['workforce', 'organisation', 'tower', 'day', 'health', 'governance', 'quality', 'performance', 'costs', 'academy', 'emergency', 'mine', 'models'];
const ONE = ['employee', 'employee.look', 'person', 'skill', 'work.item', 'results.item', 'schedules.item', 'meetings.one', 'messages.one', 'lesson', 'memoryItem', 'projects.item', 'approvals.one', 'performance.item', 'academyEmployee', 'trial', 'material', 'quality.item',
    'studio.version', 'studio.preview', 'studio.compare', 'studio.template', 'studio.new', 'studio', 'office', 'rooms', 'rooms.arrange', 'rooms.versions', 'look', 'assistant', 'settings'];

$one = static fn (string $sql, array $with = []): int|string|null => ($row = DB::selectOne($sql, $with)) === null ? null : $row->id;
/** The largest first, and those of single companies before the group. */
$offices = array_column(DB::select('select id from workforce_offices order by legal_entity_id is null, (select count(*) from workforce_deployments d where d.office_id = workforce_offices.id) desc'), 'id');

if ($offices === []) {
    fwrite(STDERR, "{$options['database']} holds no office: load tools/bench/workforce-records.php first.\n");
    exit(2);
}

// ── The records under test: in each office those with most behind them ───────────────────────

$recordsOf = static function (int $office) use ($one): array {
    $most = static fn (string $table, string $child, string $column, string $and = 'true'): int|string|null => $one("select r.id from workforce_{$table} r where r.office_id = ? and {$and} order by (select count(*) from workforce_{$child} c where c.{$column} = r.id) desc, r.id desc limit 1", [$office]);
    $last = static fn (string $table, string $and = 'true'): int|string|null => $one("select id from workforce_{$table} where office_id = ? and {$and} order by id desc limit 1", [$office]);
    $busy = $one("select deployment_id as id from workforce_orders o where office_id = ? and exists (select 1 from workforce_deployments d where d.id = o.deployment_id and d.state = 'active') group by 1 order by count(*) desc, 1 limit 1", [$office]);
    $project = $last('projects', "state = 'completed'");

    return [
        'office' => $office, 'deployment' => $busy, 'version' => $one('select version_id as id from workforce_deployments where id = ?', [$busy]), 'template' => $last('templates'), 'trial' => $last('trials'), 'material' => $last('materials'), 'exercise' => $last('exercises'), 'curriculum' => $last('curricula'),
        'feedback' => $last('feedback'), 'review' => $last('reviews'), 'person' => $last('people'), 'user' => $one('select user_id as id from workforce_people where office_id = ? order by id limit 1', [$office]), 'project' => $project,
        'order' => $one('select whole_id as id from workforce_projects where id = ?', [$project]), 'result' => $one('select result_id as id from workforce_projects where id = ?', [$project]), 'run' => $one('select r.id from workforce_runs r join workforce_projects p on p.whole_id = r.order_id where p.id = ?', [$project]),
        'schedule' => $last('schedules', "state = 'on'"), 'meeting' => $most('meetings', 'meeting_items', 'meeting_id'), 'message' => $last('messages'), 'lesson' => $last('lessons'), 'knowledge' => $last('knowledge', "state = 'approved'"),
        'approval' => $one("select max(a.id) as id from approvals a join workforce_offices f on f.id = ? where a.operation like 'workforce.%' and (a.workforce_office_id = f.id or a.legal_entity_id = f.legal_entity_id)", [$office]),
        'skill' => 'profitability', 'count' => 'work.in_review', 'number' => 1, 'role' => 'cfo', 'draft' => $last('layouts', "state = 'draft'"), 'who' => 'd'.$busy, 'what' => 'deployment', 'advice' => null,
    ];
};

/** The address with the records of this office in it, or the name of what there is none of. */
$filled = static function (string $address, array $records): array {
    $missing = null;
    [$where, $question] = [...explode('?', $address, 2), ''];
    // A new arrangement of the office is only there once somebody began one.
    str_ends_with($where, 'layout/draft') && $records['draft'] === null && $missing = 'draft';
    $put = static function (array $m) use ($records, &$missing): string {
        $missing = isset($records[$m[1]]) ? $missing : $m[1];

        return (string) ($records[$m[1]] ?? 0);
    };
    $question = (string) preg_replace_callback('/\b(office|deployment|person|project)=\d+/', static fn (array $m): string => $m[1].'='.($records[$m[1]] ?? 0), (string) preg_replace_callback('/\{(\w+)\}/', $put, $question));

    return [(string) preg_replace_callback('/\{(\w+)\??\}/', $put, $where).($question === '' ? '' : '?'.$question), $missing];
};

$list = $asked->pages(__DIR__.'/workforce-pages.json');
$times = array_count_values(array_merge(...array_values(json_decode((string) file_get_contents(__DIR__.'/workforce-pages.json'), true))));
// What the application asks once, when it is opened, is a row of its own.
$shell = array_keys(array_filter($times, static fn (int $of): bool => $of > 100));
$list = array_map(static fn (array $asks): array => array_values(array_diff($asks, $shell)), $list);

/** What an office asks for beside its pages, with what it may take. */
$own = '/api/v1/workforce/offices/{office}/';
$besides = [
    '(the office as it opens)' => [1000, [$own.'now', $own.'layout']],
    '(what changed since a number)' => [150, [$own.'events?after={after}&known={known}']],
    '(what changed, of an hour ago)' => [1000, [$own.'events?after={before}&known={known}']],
    '(asked again while work goes on)' => [150, [$own.'orders/{order}/runs/{run}', $own.'meetings/now', $own.'academy/trials/{trial}']],
    '(general search, center on)' => [700, ['/api/v1/search?q=margin', '/api/v1/search?q=%D9%87%D8%A7%D9%85%D8%B4']],
    '(search of the center)' => [700, [$own.'search?q=margin', $own.'search?q=%D8%A7%D9%84%D9%85%D9%88%D8%B1%D8%AF%D9%8A%D9%86']],
    '(recall, with its rights)' => [700, ['recall:What is known of receivables of the clinics', 'recall:ما نعرفه عن هامش الضمادات']],
    '(all my offices beside each other)' => [2000, ['/api/v1/workforce/mine/tower']],
    '(files)' => [1000, ['POST '.$own.'costs/files', 'POST '.$own.'results/{result}/files']],
    '(figures of cost and of the queue)' => [1000, [$own.'costs', $own.'costs/by/deployment', $own.'costs/entries', $own.'costs/load']],
];
$besides = array_filter($besides, static fn (string $name): bool => $options['page'] === '' || array_filter(explode(',', $options['page']), static fn (string $part): bool => str_contains($name, $part)) !== [], ARRAY_FILTER_USE_KEY);

/** @return Closure(): array<string, mixed>|null how this is asked, or null for a plain address */
$asking = static function (string $address, string $where, array $records) use ($asked): ?Closure {
    if (str_starts_with($address, 'recall:')) {
        return static fn (): array => $asked->during(static function () use ($address, $records): array {
            $employee = null;
            $found = app(OfficeContext::class)->within((int) $records['office'], (int) $records['user'], static function (WorkforceOffice $office, User $person) use ($address, $records, &$employee): mixed {
                $employee = WorkforceDeployment::query()->findOrFail($records['deployment']);
                $acting = ActingFor::employee($employee, $person, $office, Terms::read($employee->version->terms)->permissions);

                return app(OfficeContext::class)->as($acting, static fn (): mixed => app(Recall::class)->for($acting, substr($address, 7), new RecallLimits));
            });

            return [200, json_encode($found, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '', null];
        });
    }

    if (str_contains($address, 'known={known}')) {
        // The window has looked at the office before, and that look is kept for it: it is taken again and not counted.
        return static function () use ($asked, $where): array {
            $now = json_decode($asked->ask(explode('/events?', $where)[0].'/now?companies[]=1')['said'], true)['data'] ?? [];

            return $asked->ask((string) preg_replace('/known=[^&]*/', 'known='.($now['known'] ?? ''), $where));
        };
    }

    return str_starts_with($address, 'POST ') ? static fn (): array => $asked->ask(substr($where, 5), ['format' => 'xlsx']) : null;
};

/** What the window knows of the office when it asks what changed. */
$withNumbers = static function (array $records) use ($asked, $filled): array {
    $now = json_decode($asked->ask($filled('/api/v1/workforce/offices/{office}/now', $records)[0])['said'], true)['data'] ?? [];
    $last = (int) DB::table('workforce_offices')->where('id', $records['office'])->value('last_seq');

    return $records + ['after' => $last, 'before' => max(0, $last - 400), 'known' => $now['known'] ?? $now['mark'] ?? ''];
};

$addresses = array_values(array_unique([...$shell, ...array_merge(...array_values($list), ...array_column($besides, 1))]));
$addresses = array_values(array_filter($addresses, static fn (string $one): bool => $options['show'] === '' || str_contains($one, $options['show'])));
$short = static fn (string $address): string => str_replace(['/api/v1/workforce/offices/{office}/', '/api/v1/workforce/', '/api/v1/', 'companies[]=1'], ['', '', '/', ''], $address);

// ── Who asks ─────────────────────────────────────────────────────────────────────────────────

if ($options['reader'] === 'one') {
    // Holds the first company with everything in it, and no other.
    $entity = $one('select legal_entity_id as id from workforce_offices where id = ?', [$offices[0]]);
    $asked->as(User::query()->findOrFail($one('select u.id from users u join workforce_people p on p.user_id = u.id where p.office_id = ? order by u.id limit 1', [$offices[0]])));
    printf("as somebody who holds company %d alone\n", $entity);
}

// ── How many questions, in each office ───────────────────────────────────────────────────────

if ($options['grows'] !== '') {
    $sizes = $counts = [];

    foreach ($options['grows'] === 'yes' ? $offices : array_map(intval(...), explode(',', $options['grows'])) as $office) {
        $records = $withNumbers($recordsOf((int) $office));
        $sizes[$office] = (int) DB::table('workforce_deployments')->where('office_id', $office)->count();

        foreach ($addresses as $address) {
            [$where, $missing] = $filled($address, $records);

            if ($missing === null) {
                Cache::flush();
                $asks = $asking($address, $where, $records);
                $answer = $asks === null ? $asked->ask($where) : $asks();
                $counts[$address][$office] = in_array($answer['status'], [200, 201, 202], true) ? [$answer['statements'], $answer['again'], (int) $answer['kb']] : [-$answer['status'], 0, 0];
            }
        }
    }

    asort($sizes);
    printf("\n%-58s%s  %s\n", 'questions in an office with … employees', implode('', array_map(static fn (int $of): string => sprintf('%6d', $of), $sizes)), 'grows, asked again, KB of the largest');
    uasort($counts, static fn (array $a, array $b): int => max(array_column($b, 0)) <=> max(array_column($a, 0)));
    $grown = 0;

    foreach ($counts as $address => $of) {
        $asks = array_map(static fn (int $office): ?int => $of[$office][0] ?? null, array_keys($sizes));
        $known = array_values(array_filter($asks, static fn (?int $n): bool => $n !== null && $n > 0));
        // The two largest are compared: a small office has nothing yet of some kind of record, and is asked less for that.
        $grows = count($known) > 1 && end($known) > $known[count($known) - 2] + 6;
        $grown += (int) $grows;
        printf("%-58s%s  %5s %5d %6d\n", mb_substr($short($address), 0, 57), implode('', array_map(static fn (?int $n): string => sprintf('%6s', $n ?? '-'), $asks)), $grows ? 'YES' : '', max(array_column($of, 1)), max(array_column($of, 2)));
    }

    printf("\n%d addresses, %d ask more in a larger office\n", count($counts), $grown);

    if ($options['json'] !== '') {
        file_put_contents($options['json'], json_encode(['sizes' => $sizes, 'questions' => $counts], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
    }

    exit($grown === 0 ? 0 : 1);
}

// ── Page by page ─────────────────────────────────────────────────────────────────────────────

$office = $options['office'] ?: (int) $offices[0];
$isOfAGroup = DB::table('workforce_offices')->where('id', $office)->value('legal_entity_id') === null;
$records = $withNumbers($recordsOf($office));
$list = array_filter($list, static fn (string $page): bool => str_ends_with($page, ' (group)') === $isOfAGroup, ARRAY_FILTER_USE_KEY);
$asks = array_unique(array_merge($shell, ...array_values($list), ...array_column($besides, 1)));

foreach (array_intersect($addresses, $asks) as $address) {
    [$where, $missing] = $filled($address, $records);

    if ($missing !== null) {
        $asked->without[$address] = $missing;

        continue;
    }

    $how = $asking($address, $where, $records);
    $asked->measure($address, $where, $how);
    isset($asked->told[$address]) && $asked->told[$address]['rows'] = $asked->rows($how ?? static fn (): array => $asked->ask($where));
}

$budget = static function (string $page) use ($besides): int {
    $name = str_replace(['workforce.', ' (group)'], '', $page);

    return $besides[$page][0] ?? match (true) {
        in_array($name, WIDE, true) => 2000, $page === EVERY || in_array($name, ONE, true) => 1000, default => 700,
    };
};
printf("office %d with %d employees\n", $office, DB::table('workforce_deployments')->where('office_id', $office)->count());
$asked->keep($asked->table([EVERY => $shell, ...$list, ...array_map(static fn (array $one): array => $one[1], $besides)], $budget, $short, withRows: true), ['office' => $office]);

exit($asked->broken === [] ? 0 : 1);
