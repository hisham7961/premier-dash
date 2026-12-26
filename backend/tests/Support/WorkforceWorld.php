<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Workforce\Academy\Trial;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Contracts\Trials;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficeDesk;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\SkillDefinition;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Skills\Standing;
use App\Domain\Workforce\Staff\Template;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Models\AppSetting;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceProject;
use Carbon\CarbonImmutable;
use Closure;
use LogicException;

/**
 * The offices the workforce is tried in, over the companies of {@see StrategyWorld}. All of it is invented.
 *
 * Offices, all on: `$oursOffice` (one company in Odoo), `$twoBooksOffice` (a company in each of two accounts),
 * `$ownBooksOffice` (books kept here), `$plannedOffice` (not founded yet), `$theirsOffice` (another owner's, with the
 * name of ours and its numbers in Odoo), and `$groupOffice` of ours and two books.
 *
 * People: `$owner` holds everything. `$insider` holds the first four companies whole, may view a group and holds the
 * permissions named in `openTheOffices()`. `$stranger` is the same for `$theirs` and nothing else. `$half` holds one of
 * the two books of `$twoBooks` and all of ours. `$adviser` is from outside and engaged for ours.
 *
 * Nobody is employed until a test employs them: `employ()`, `order()`.
 */
trait WorkforceWorld
{
    use EngagesAnAdviser;
    use InventedWork;
    use StrategyWorld;

    private WorkforceOffice $oursOffice;

    private WorkforceOffice $twoBooksOffice;

    private WorkforceOffice $ownBooksOffice;

    private WorkforceOffice $plannedOffice;

    private WorkforceOffice $theirsOffice;

    private WorkforceOffice $groupOffice;

    private User $stranger;

    private User $half;

    private User $adviser;

    /** @param  list<string>  $permissions  what insider, stranger and half hold beside viewing the center */
    private function openTheOffices(array $permissions = []): void
    {
        $all = [P::WORKFORCE_VIEW, P::WORKFORCE_VIEW_GROUP, P::REPORTS_VIEW_COMBINED, ...$permissions];
        $this->openTheStrategy($all);
        $this->stranger = $this->userWith([P::STRATEGY_VIEW, ...$all], [$this->books['theirs']->id]);
        $this->half = $this->userWith([P::STRATEGY_VIEW, ...$all], [$this->books['ours']->id, $this->books['gulf']->id]);
        $this->adviser = $this->adviserFromOutside();
        $this->engage($this->adviser, $this->ours);

        $this->turnTheWorkforce(true);
        $desk = app(OfficeDesk::class);

        foreach (['oursOffice' => $this->ours, 'twoBooksOffice' => $this->twoBooks, 'ownBooksOffice' => $this->ownBooks, 'plannedOffice' => $this->planned, 'theirsOffice' => $this->theirs] as $office => $company) {
            $this->{$office} = $this->putOffice($desk->forCompany($company, $this->owner), WorkforceOffice::ON);
        }

        [$group, $problems] = $desk->forGroup([$this->ours, $this->twoBooks], ['en' => 'Harbour Group', 'ar' => 'مجموعة الميناء'], $this->owner);
        self::assertSame([], $problems);
        $this->groupOffice = $this->putOffice($group, WorkforceOffice::ON);
    }

    /**
     * What was made yesterday is made anew, so a test that lets some minutes pass between two steps of a work would tell of
     * that instead, whenever it is run a little before the day of the office ends. It is noon here, whatever the hour is.
     */
    private function itIsNoonInTheOffices(): void
    {
        $this->travelTo(BusinessTime::dayStart(BusinessTime::today())->addHours(12));
    }

    private function turnTheWorkforce(bool $on): void
    {
        AppSetting::set('workforce.center', ['on' => $on, 'since' => now()->toIso8601String(), 'by' => (int) $this->owner->id, 'reason' => null], 'workforce');
    }

    private function putOffice(WorkforceOffice $office, string $state): WorkforceOffice
    {
        self::assertSame([], app(OfficeDesk::class)->put($office, $state, $this->owner, 'Invented'));

        return $office;
    }

    /** What somebody does or reads standing in an office, asked for as in a request or a job. */
    private function inOffice(WorkforceOffice $office, User $person, Closure $work): mixed
    {
        return app(OfficeContext::class)->within((int) $office->id, (int) $person->id, $work);
    }

    /** Past every door, to build what a test needs and to look at what is there. */
    private function pastTheDoors(Closure $work): mixed
    {
        return app(OfficeContext::class)->upkeep($work);
    }

    /**
     * An employee at work in an office, with an approved version. Every one of them is called Layla unless a test
     * says otherwise, in the office of a stranger as in ours. Given an employee, that one is deployed there as well.
     *
     * @param  array<string, mixed>  $terms
     * @param  array<string, mixed>  $as  columns of the employee
     */
    private function employ(WorkforceOffice $office, array $terms = [], array $as = [], ?WorkforceEmployee $employee = null, string $state = WorkforceDeployment::ACTIVE): WorkforceDeployment
    {
        return $this->pastTheDoors(function () use ($office, $terms, $as, $employee, $state): WorkforceDeployment {
            $employee ??= WorkforceEmployee::query()->create($as + [
                'kind' => $office->isOfAGroup() ? WorkforceEmployee::GROUP : WorkforceEmployee::DEDICATED,
                'home_office_id' => ($as['kind'] ?? null) === WorkforceEmployee::SHARED ? null : $office->id,
                'name_en' => 'Layla', 'name_ar' => 'ليلى', 'title_en' => 'Financial Analyst', 'title_ar' => 'محللة مالية',
                'look' => ['cast' => 'w01', 'cloth' => 'navy', 'accent' => 'teal'], 'created_by' => $this->owner->id,
            ]);
            $deployment = WorkforceDeployment::query()->create(['office_id' => $office->id, 'employee_id' => $employee->id, 'responsible_user_id' => $this->owner->id]);
            $version = WorkforceDeploymentVersion::query()->create([
                'office_id' => $office->id, 'deployment_id' => $deployment->id, 'number' => 1, 'state' => WorkforceDeploymentVersion::APPROVED, 'terms' => $terms,
                'digest' => hash('sha256', (string) json_encode($terms)), 'made_by' => $this->owner->id, 'approved_by' => $this->owner->id, 'approved_at' => now(), 'effective_at' => now(),
            ]);
            $deployment->forceFill(['state' => $state, 'version_id' => $version->id])->save();

            return $deployment->refresh();
        });
    }

    /**
     * A piece of work given to an employee, on behalf of the insider unless said otherwise, with its task.
     *
     * @param  array<string, mixed>  $order
     */
    private function order(WorkforceOffice $office, ?WorkforceDeployment $for = null, array $order = [], ?User $by = null): WorkforceOrder
    {
        $by ??= $this->insider;

        return $this->pastTheDoors(function () use ($office, $for, $order, $by): WorkforceOrder {
            // The project it belongs to is there before the work is.
            isset($order['project_id']) && WorkforceProject::query()->whereKey($order['project_id'])->doesntExist()
                && WorkforceProject::query()->forceCreate(['id' => $order['project_id'], 'office_id' => $office->id, 'title' => 'Invented', 'request' => 'Invented', 'asked_by' => $by->id, 'responsible_user_id' => $by->id, 'state_at' => now()]);
            $task = Task::query()->create([
                'kind' => 'workforce.order', 'title' => 'Look at the margin', 'state' => ($order['stage'] ?? null) === null ? Task::OPEN : Stage::from($order['stage'])->task(),
                'blocked_reason' => 'Invented', 'completed_at' => in_array($order['stage'] ?? null, ['completed', 'closed'], true) ? now() : null,
                'completed_by_deployment_id' => in_array($order['stage'] ?? null, ['completed', 'closed'], true) ? $for?->id : null, 'origin' => Task::BY_A_PERSON, 'created_by' => $by->id,
                'workforce_office_id' => $office->id, 'assigned_deployment_id' => $for?->id, 'assigned_by' => $for === null ? null : $by->id, 'assigned_at' => $for === null ? null : now(),
            ] + ($office->isOfAGroup() ? ['scope_kind' => Task::SCOPE_OFFICE] : ['scope_kind' => Task::SCOPE_LEGAL_ENTITY, 'legal_entity_id' => $office->legal_entity_id]));

            return WorkforceOrder::query()->create($order + [
                'office_id' => $office->id, 'task_id' => $task->id, 'kind' => 'direct', 'asked_by_user_id' => $by->id, 'on_behalf_of' => $by->id,
                'deployment_id' => $for?->id, 'version_id' => $for?->version_id, 'purpose' => 'To know what is earned',
            ])->refresh();
        });
    }

    /** Every skill the catalogue of roles names is there and ready, in this version. None of them does anything. */
    private function skillsAreThere(int $version = 1): void
    {
        $keys = array_values(array_unique(array_merge(...array_map(static fn (Template $one): array => $one->skills, array_values(TemplateCatalogue::all())))));
        $this->app->instance(SkillCatalogue::class, new class($keys, $version) implements SkillCatalogue
        {
            /** @param  list<string>  $keys */
            public function __construct(private readonly array $keys, private readonly int $version) {}

            public function all(): array
            {
                return array_combine($this->keys, array_map($this->get(...), $this->keys));
            }

            public function get(string $key): ?Skill
            {
                return ! in_array($key, $this->keys, true) ? null : new class($key, $this->version) implements Skill
                {
                    public function __construct(private readonly string $key, private readonly int $version) {}

                    public function definition(): SkillDefinition
                    {
                        return new SkillDefinition($this->key, $this->version, ['en' => $this->key, 'ar' => $this->key], ['en' => 'Invented', 'ar' => 'مبتكرة'], [], [], [], [P::DASHBOARD_VIEW], 'internal');
                    }

                    public function standing(WorkforceOffice $office): Standing
                    {
                        return Standing::ready();
                    }

                    public function run(SkillCall $call): SkillResult
                    {
                        throw new LogicException('An invented skill does nothing.');
                    }
                };
            }
        });
    }

    /**
     * What the tests of a version say from now on: passed, failed but for the skills named, or never made.
     *
     * @param  list<string>  $covers
     */
    private function testsSay(?bool $passed, array $covers = []): void
    {
        $this->app->instance(Trials::class, new class($passed, $covers) implements Trials
        {
            /** @param  list<string>  $covers */
            public function __construct(private readonly ?bool $passed, private readonly array $covers) {}

            public function run(WorkforceDeploymentVersion $version, array $exercises, User $by): Trial
            {
                return $this->last($version);
            }

            public function last(WorkforceDeploymentVersion $version): Trial
            {
                return $this->passed === null ? Trial::never('never_made') : new Trial(1, $this->passed, $this->covers, [], CarbonImmutable::now());
            }
        });
    }
}
