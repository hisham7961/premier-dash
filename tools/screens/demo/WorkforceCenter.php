<?php

declare(strict_types=1);

/*
 * What the sections `w_*.php` have in common: the offices of the workforce, their people and employees, and the
 * days they have lived through (`InventedDays.php`).
 *
 * A section says on which day somebody does what, at the address where they do it. At the end of each day the
 * commands of the clock run as they would, and work that was given is done by the real runner over the books of
 * the invented mirror. Whatever a model would say was written down here before, and no provider is asked.
 *
 * WHO IS TRIED. The Academy tries an employee on real work, which takes five seconds of the processor for each. So
 * those named in `TRIED` are tried by it. The others are let through, and the pages say that they were never tried.
 */

use App\Domain\Workforce\Academy\Trial;
use App\Domain\Workforce\Academy\TrialDesk;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\SkillDesk;
use App\Domain\Workforce\Contracts\Trials;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Skills\SkillResult;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;

require_once __DIR__.'/InventedDays.php';

final class WorkforceCenter
{
    use InventedDays;

    /** What the clock does with the work of the offices, in the order in which one leads to the other. */
    private const OF_THE_CLOCK = [
        'premier:workforce-staff', 'premier:workforce-governance', 'premier:workforce-projects', 'premier:workforce-orders', 'premier:workforce-turns',
        'premier:workforce-quality', 'premier:workforce-projects', 'premier:workforce-knowledge', 'premier:workforce-talk', 'premier:workforce-desks',
    ];

    /** Who is tried by the Academy before they begin, as `kept` names them: some of each kind of work. */
    private const TRIED = ['trading.cfo', 'trading.sales_analyst', 'trading.legal_analyst', 'trading.demand_analyst', 'small.financial_analyst'];

    private static ?self $one = null;

    /** The offices by the name a section knows them by: `trading`, `group`, `small`, `planned`. @var array<string, int> */
    public array $offices = [];

    /** Who is there, by the name their token has in the file. @var array<string, User> */
    public array $people = [];

    /** Employees and records a section keeps for another: `trading.cfo`, `order.margin`. @var array<string, int> */
    public array $kept = [];

    /** The last trial of each employee who was tried. @var array<int, int> */
    private array $tried = [];

    public static function in(LegalDemoWorld $world): self
    {
        return self::$one ??= new self($world);
    }

    private function __construct(public readonly LegalDemoWorld $world)
    {
        $this->theDaysBeginAt(CarbonImmutable::now('Asia/Kuwait')->startOfDay());
        $this->people['owner'] = $world->owner;
        $world->afterwards[] = fn () => $this->liveTheDays(fn () => $this->testsAreAnswered());
    }

    /**
     * Something a person does or reads at the address they do it at, having just typed their password.
     *
     * @param  string  $where  behind the door of the office, or from the root where it begins with a stroke
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public function say(string $who, string $how, string $office, string $where, array $body = []): array
    {
        $began = microtime(true);
        $said = $this->askAt($this->people[$who], $how, str_starts_with($where, '/') ? $where : '/workforce/offices/'.$this->offices[$office].'/'.$where, $body)['data'] ?? [];
        $this->took("{$how} {$where} ".($body['title'] ?? ''), $began);

        return $said;
    }

    /**
     * Somebody with an account. What they may see of the companies is said with it.
     *
     * @param  list<string>  $permissions
     * @param  list<string>  $companies  names of `$world->entities`
     */
    public function person(string $key, string $name, array $permissions, array $companies): User
    {
        $person = $this->world->person($name, "workforce.{$key}@example.test", $permissions);
        $person->legalEntities()->sync(array_map(fn (string $one): int => (int) $this->world->entities[$one]->id, $companies));
        $this->world->tokens['workforce_'.$key] = $this->world->token($person);

        return $this->people[$key] = $person;
    }

    /** An office opened by the owner and turned on. @param  list<string>  $companies  names of `$world->entities` */
    public function open(string $key, array $companies, ?string $name = null, ?string $nameAr = null): void
    {
        $ids = array_map(fn (string $one): int => (int) $this->world->entities[$one]->id, $companies);
        $all = $this->say('owner', 'POST', '', '/workforce/center/offices', ['legal_entities' => $ids, 'name_en' => $name, 'name_ar' => $nameAr])['offices'];
        // As the answer names them: a group of these companies, or the office of the one.
        $its = array_values(array_filter($all, static fn (array $one): bool => $one['id'] !== null && array_column($one['companies'], 'id') === $ids && ($one['kind'] === 'group') === (count($ids) > 1)));
        $this->offices[$key] = (int) $its[0]['id'];
        $this->world->tokens['offices'] = $this->offices;
        $its[0]['state'] === 'on' || $this->say('owner', 'PUT', $key, 'state', ['state' => 'on', 'reason' => 'The office begins its work.']);
    }

    /** The number of a department by its key or its name. */
    public function department(string $office, string $which): int
    {
        return $this->kept["{$office}.department.{$which}"] ??= (int) collect($this->say('owner', 'GET', $office, 'departments')['departments'])->firstOrFail(static fn (array $one): bool => in_array($which, [$one['key'], $one['name']], true))['id'];
    }

    /** Somebody of the platform who takes a place in an office. */
    public function colleague(string $office, string $who, string $part, string $title, string $titleAr, string $department, ?string $above = null): void
    {
        $this->say('owner', 'POST', $office, 'people', [
            'user_id' => $this->people[$who]->id, 'part' => $part, 'title_en' => $title, 'title_ar' => $titleAr,
            'department_id' => $this->department($office, $department), 'manager_user_id' => $above === null ? null : $this->people[$above]->id,
        ]);
    }

    /** The release brings on what only reads. The owner reads the others and puts them on, but for these, which go on waiting. */
    public function reviewTheSkills(string ...$but): void
    {
        Artisan::call('premier:workforce-skills');
        $waiting = array_filter($this->say('owner', 'GET', '', '/workforce/center/skills/reviews')['skills'], static fn (array $one): bool => ! in_array($one['key'], $but, true));
        $this->say('owner', 'POST', '', '/workforce/center/skills/reviews', [
            'skills' => array_values(array_map(static fn (array $one): array => ['key' => $one['key'], 'version' => $one['version'], 'seen' => $one['seen']], $waiting)),
            'note' => 'Read what each of them reads, writes and costs. They do what they say.',
        ]);
    }

    /**
     * An employee, written by whoever runs the staff and taken as far as is said: `draft`, `testing`, `in_review`,
     * `approved` or `active`.
     *
     * @param  array<string, mixed>  $more  what differs from the role: names, `place`, `terms`
     * @param  string  $by  who approves it: whoever was named for the field where somebody was
     */
    public function employ(string $office, string $key, array $more = [], string $until = 'active', string $by = 'owner'): int
    {
        $made = $this->say('chief', 'POST', $office, 'employees', $more + ['role' => $key]);
        $id = $this->kept["{$office}.{$key}"] = (int) $made['id'];
        $until === 'draft' || $this->bring($office, $id, $until, $by, $made);

        return $id;
    }

    /**
     * From where its open version stands to where it is to stand, step by step and by those who may.
     *
     * @param  array<string, mixed>|null  $made  the employee as it was just answered
     */
    public function bring(string $office, int $employee, string $until = 'active', string $by = 'owner', ?array $made = null): void
    {
        $made ??= $this->say('chief', 'GET', $office, "deployments/{$employee}");
        $now = $made['open_version'] + ['lock_version' => $made['lock_version']];
        $all = ['testing', 'in_review', 'approved'];

        foreach (array_slice($all, (int) array_search($now['state'], ['draft', 'testing', 'in_review'], true)) as $stage) {
            $body = ['lock_version' => $now['lock_version']];
            $now = $stage === 'approved'
                ? $this->say($by, 'POST', $office, "versions/{$now['id']}/approve", $body + ['digest' => $now['digest']])
                : $this->say('chief', 'POST', $office, "versions/{$now['id']}/moves", $body + ['to' => $stage]);

            if ($stage === 'testing' && in_array($employee, array_map(fn (string $one): int => $this->kept[$one] ?? 0, self::TRIED), true)) {
                $this->tried[$employee] = $this->say('owner', 'POST', $office, "academy/employees/{$employee}/trials", ['version_id' => $now['id']])['id'];
            }

            if ($stage === $until) {
                return;
            }
        }

        // One that works already goes on with its new version.
        $made['in_force'] === null && $this->say('owner', 'POST', $office, "deployments/{$employee}/moves", ['lock_version' => $now['lock_version'], 'to' => $this->passedAll($office, $employee) ? 'active' : 'limited']);
    }

    /** @param  array<string, mixed>  $more */
    public function move(string $office, int $employee, string $to, ?string $reason = null, array $more = [], string $by = 'owner'): void
    {
        $this->say($by, 'POST', $office, "deployments/{$employee}/moves", ['lock_version' => $this->lock($office, $employee), 'to' => $to, 'reason' => $reason, ...$more]);
    }

    public function lock(string $office, int $employee): int
    {
        return (int) $this->say('owner', 'GET', $office, "deployments/{$employee}")['lock_version'];
    }

    /** Whether it may do all of its work, or only what it passed. */
    private function passedAll(string $office, int $employee): bool
    {
        return ! array_key_exists($employee, $this->tried) || $this->say('owner', 'GET', $office, "academy/trials/{$this->tried[$employee]}")['passed'];
    }

    /**
     * Work given to somebody, as a person gives it.
     *
     * @param  string|null  $to  `trading.cfo` of what was kept, `u:manager` for a person, null for nobody yet
     * @param  array<string, mixed>  $more
     */
    public function give(string $office, string $by, string $key, ?string $to, string $title, string $purpose, string $result, array $more = []): int
    {
        $whom = match (true) {
            $to === null => null,
            str_starts_with($to, 'u:') => 'u'.$this->people[substr($to, 2)]->id,
            default => 'd'.$this->kept["{$office}.{$to}"],
        };
        $given = $this->say($by, 'POST', $office, 'orders', array_replace_recursive(['title' => $title, 'purpose' => $purpose, 'to' => $whom, 'expects' => ['result' => $result]], $more));

        return $this->kept['order.'.$key] = (int) $given['id'];
    }

    /** What somebody does with a piece of work, having just looked at it. @param  array<string, mixed>  $body */
    public function onOrder(string $office, string $by, string $key, string $act, array $body = []): array
    {
        $order = $this->kept['order.'.$key];

        return $this->say($by, 'POST', $office, "orders/{$order}/{$act}", ['seen' => (int) $this->say($by, 'GET', $office, "orders/{$order}")['seen']] + $body);
    }

    /**
     * Whoever was asked to look at the last result of a piece of work says what they think of it.
     *
     * @param  array<string, mixed>  $more  `note`, `findings`, `qualification`
     */
    public function look(string $office, string $key, string $verdict, array $more = []): void
    {
        $waiting = $this->say('owner', 'GET', $office, 'quality/reviews?state=waiting&order='.$this->kept['order.'.$key]);
        $waiting === [] && throw new RuntimeException("Nobody was asked to look at {$key}.");
        $review = $this->say('owner', 'GET', $office, 'quality/reviews/'.$waiting[0]['id']);
        $asked = (int) substr((string) $review['reviewer']['id'], 1);
        // The owner may look at whatever waits for one of the readers of the older centers.
        $who = array_key_first(array_filter($this->people, static fn (User $one): bool => (int) $one->id === $asked)) ?? 'owner';
        $this->say($who, 'POST', $office, "quality/reviews/{$review['id']}/give", ['verdict' => $verdict, 'seen' => $review['lock_version'], 'digest' => $review['digest']] + $more);
    }

    /** Several pieces of work asked for in one sentence. @param  array<string, mixed>  $more  as `POST projects` takes it, and `begins`: its first plan is taken as it is */
    public function project(string $office, string $by, string $key, string $request, array $more = []): void
    {
        $begins = $more['begins'] ?? false;
        unset($more['begins']);
        $this->kept['project.'.$key] = (int) $this->say($by, 'POST', $office, 'projects', ['request' => $request] + $more)['id'];
        $begins && $this->onProject($office, $by, $key, 'accept', ['number' => 1]);
    }

    /** @param  array<string, mixed>  $body */
    public function onProject(string $office, string $by, string $key, string $act, array $body = []): void
    {
        $at = 'projects/'.$this->kept['project.'.$key];
        $this->say($by, 'POST', $office, "{$at}/{$act}", ['seen' => (int) $this->say($by, 'GET', $office, $at)['seen']] + $body);
    }

    /** The results of its steps, and of the whole, that wait for a look, looked at by whoever was asked. @param  array<string, array{0: string, 1: array<string, mixed>}>  $but  what is said of a step instead, by its key */
    public function lookAtTheSteps(string $office, string $key, array $but = []): void
    {
        $project = $this->say('owner', 'GET', $office, 'projects/'.$this->kept['project.'.$key]);
        // What it can do without is left out as soon as the rest is done, so it is looked at before.
        $orders = array_column(array_map(static fn (array $one): array => ['id' => (int) ($one['became']['order_id'] ?? 0), 'key' => $one['key'], 'last' => ! $one['may_be_missing']], $project['plan']['steps'] ?? []), null, 'id');
        uasort($orders, static fn (array $one, array $other): int => $one['last'] <=> $other['last']);
        $orders[(int) $project['order_id']] = ['key' => 'whole'];

        foreach ($orders as $order => $of) {
            // One look can end the whole, and then the clock takes back what was asked of the others.
            $isWaiting = $order > 0 && $this->say('owner', 'GET', $office, 'orders/'.$order)['stage'] !== 'cancelled' && $this->say('owner', 'GET', $office, 'quality/reviews?state=waiting&order='.$order) !== [];
            $this->kept['order.step'] = $order;
            $isWaiting && $this->look($office, 'step', ...($but[$of['key']] ?? ['accepted']));
        }
    }

    /**
     * Something an employee does with one of its skills while it works for somebody: no person has an address for it.
     *
     * @param  array<string, mixed>  $input
     * @param  string|null  $during  the piece of work it is done for
     */
    public function byItself(string $office, string $employee, string $for, string $skill, array $input, ?string $during = null): void
    {
        $said = app(OfficeContext::class)->within($this->offices[$office], (int) $this->people[$for]->id, function (WorkforceOffice $here, User $user) use ($office, $employee, $skill, $input, $during): SkillResult {
            $one = WorkforceDeployment::query()->with('version')->findOrFail($this->kept["{$office}.{$employee}"]);
            $acting = ActingFor::employee($one, $user, $here, $one->version->terms['permissions'] ?? [], $during === null ? null : WorkforceOrder::query()->findOrFail($this->kept['order.'.$during]));

            return app(OfficeContext::class)->as($acting, static fn (): SkillResult => app(SkillDesk::class)->use($acting, $skill, $input));
        });
        $said->state === SkillResult::DONE || throw new RuntimeException("{$employee} did not {$skill}: {$said->state} {$said->why}");
    }

    /** Odoo gives an invoice that was written later and dated in days which were looked at already. */
    public function anInvoiceCameLate(string $from, string $to): void
    {
        $company = $this->world->entities['trading']->companyLinks()->pluck('company_id');
        $like = Invoice::query()->withoutGlobalScopes()->whereIn('company_id', $company)->where('move_type', 'out_invoice')->where('state', 'posted')->whereBetween('invoice_date', [$from, $to])->whereHas('items')->orderBy('id')->firstOrFail();
        [$number, $line] = [(int) Invoice::query()->withoutGlobalScopes()->max('odoo_id'), (int) InvoiceItem::query()->withoutGlobalScopes()->max('odoo_id')];
        $late = $like->replicate()->forceFill(['odoo_id' => $number + 1, 'name' => $like->name.'/LATE']);
        $late->save();
        foreach (InvoiceItem::query()->withoutGlobalScopes()->where('invoice_id', $like->id)->get() as $at => $item) {
            $item->replicate()->forceFill(['invoice_id' => $late->id, 'move_odoo_id' => $number + 1, 'odoo_id' => $line + 1 + $at])->save();
        }
    }

    /** What the scheduler and the worker of the queue do at the end of a day, and whenever somebody waits for it. */
    public function workNobodyAsksFor(): void
    {
        foreach (self::OF_THE_CLOCK as $command) {
            $began = microtime(true);
            app()->forgetScopedInstances();
            Artisan::call($command);
            $this->took($command, $began);
        }
    }

    /** What takes a second or more, for whoever wants the world made faster: `DEMO_TIMES=1`. */
    private function took(string $what, float $began): void
    {
        $seconds = microtime(true) - $began;
        getenv('DEMO_TIMES') && $seconds >= 1 && fwrite(STDERR, sprintf("%s %5.1f %s\n", now('Asia/Kuwait')->toDateString(), $seconds, $what));
    }

    /**
     * Whoever was tried has the answer of the Academy itself. Of the others it says on every page that they were never
     * tried, and this script alone lets them begin.
     */
    private function testsAreAnswered(): void
    {
        app()->instance(Trials::class, new readonly class(app(TrialDesk::class), fn (int $employee): bool => ! array_key_exists($employee, $this->tried)) implements Trials
        {
            public function __construct(private Trials $academy, private Closure $isLetThrough) {}

            public function run(WorkforceDeploymentVersion $version, array $exercises, User $by): Trial
            {
                return $this->academy->run($version, $exercises, $by);
            }

            public function last(WorkforceDeploymentVersion $version): Trial
            {
                return ($this->isLetThrough)((int) $version->deployment_id) ? new Trial(null, true, [], [], CarbonImmutable::now()) : $this->academy->last($version);
            }
        });
    }
}
