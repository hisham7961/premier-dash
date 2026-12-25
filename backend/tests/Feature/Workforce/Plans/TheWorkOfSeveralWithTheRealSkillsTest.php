<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Plans;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Plans\ProjectDesk;
use App\Domain\Workforce\Skills\SkillLibrary;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Jobs\Workforce\CarryARun;
use App\Jobs\Workforce\FollowAProject;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePlanStep;
use App\Models\WorkforceProject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ProjectsInAnOffice;
use Tests\Support\SignsInAfresh;
use Tests\Support\SkillWorld;
use Tests\TestCase;

/**
 * The monthly review of finance, asked for in plain words and carried out by employees with the skills as they are.
 * Only the books are invented, and what comes out is held to sums that stand here beside them.
 */
final class TheWorkOfSeveralWithTheRealSkillsTest extends TestCase
{
    use ProjectsInAnOffice, SkillWorld;
    use RefreshDatabase;
    use SignsInAfresh;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-10 09:00:00');
        $this->openTheSkills();
        $this->checksSay(true);
        $this->reviewsAreKept();
        Http::fake();
        Storage::fake('local');
        Queue::fake([CarryARun::class, FollowAProject::class]);
        $this->aMonthOfBooks();
    }

    #[Test]
    public function each_part_is_done_by_its_own_employee_and_the_whole_agrees_with_the_books_of_one_company(): void
    {
        [, $made] = $this->monthOf($this->oursOffice, ['receivables_analyst']);

        // The books hold an invoice of 1,000.500, an entry of a sale of the same amount beside it, and rent of
        // 40.000: 2,001.000 owed, and 1,961.000 left. No cost of sales is posted, so what the trade earned before
        // that is not known and is not worked out.
        $figures = $this->figuresOf($made);
        self::assertSame(['1000.500', 'KWD'], $figures['net_invoiced_sales'] ?? null, json_encode($figures));
        self::assertSame(['40.000', 'KWD'], $figures['operating_expenses'] ?? null, json_encode($figures));
        self::assertSame(['1961.000', 'KWD'], $figures['net_profit'] ?? null, json_encode($figures));
        self::assertSame(['2001.000', 'KWD'], $figures['receivables'] ?? null, json_encode($figures));
        self::assertSame(['', null], $figures['operating_profit'] ?? null, json_encode($figures));

        // Nobody does the part of what customers owe, and the whole says so by its name.
        $said = json_encode($made->result()->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        self::assertStringContainsString('What customers owe', $said);
        self::assertStringContainsString('ما على العملاء', $said);

        // The file of it holds what the page holds.
        $file = $this->callAs($this->insider, 'POST', "/api/v1/workforce/offices/{$this->oursOffice->id}/results/{$made->id}/files", ['format' => 'csv'])->assertCreated()->json('data');
        $written = $this->get($file['download_url'])->assertOk()->streamedContent();
        self::assertStringContainsString('1000.5', str_replace(',', '', $written));
        self::assertStringContainsString('What customers owe', $written);
    }

    #[Test]
    public function in_an_office_of_a_group_every_figure_stays_with_its_company_and_its_currency(): void
    {
        [, $made] = $this->monthOf($this->twoBooksOffice, []);
        $found = array_values(array_filter($this->every($made), static fn (array $one): bool => str_starts_with($one[0], 'net_invoiced_sales@')));
        $found = array_values(array_unique($found, SORT_REGULAR));
        sort($found);

        // 100.00 in one set of books and 200.00 in the other, and nowhere their sum.
        self::assertSame([['100.00', 'AED'], ['200.00', 'SAR']], array_map(static fn (array $one): array => [$one[1], $one[2]], $found), json_encode($found));
        self::assertNotContains('300.00', array_column($this->every($made), 1));
        self::assertNotContains('300.000', array_column($this->every($made), 1));
    }

    /**
     * Asked for twice, begun once, and carried to its end.
     *
     * @param  list<string>  $nobodyIs  the roles that are not filled here
     * @return array{0: WorkforceProject, 1: WorkforceDeliverable}
     */
    private function monthOf(WorkforceOffice $office, array $nobodyIs): array
    {
        $library = app(SkillLibrary::class)->all();
        $staff = [];

        foreach (array_diff($this->rolesOf('month_of_finance'), $nobodyIs) as $role) {
            $terms = TemplateCatalogue::get($role)->terms();
            $terms['skills'] = array_map(static fn (array $one): array => ['key' => $one['key'], 'version' => $library[$one['key']]->definition()->version], $terms['skills']);
            $terms['permissions'] = [...$terms['permissions'], P::DASHBOARD_VIEW];
            $staff[$role] = (int) $this->employ($office, $terms, ['template_key' => $role, 'template_version' => 1, 'name_en' => $role], state: WorkforceDeployment::ACTIVE)->id;
        }

        $asks = fn (): WorkforceProject => $this->inOffice($office, $this->insider, function (WorkforceOffice $office, User $by): WorkforceProject {
            [$project, $problems] = app(ProjectDesk::class)->open('Monthly review of finance for last month', ActingFor::person($by, $office), [], [], false);
            self::assertSame([], $problems);

            return $project;
        });
        $project = $asks();
        self::assertSame($project->id, $asks()->id, 'The same request is one project.');
        self::assertSame([], $this->inOffice($office, $this->insider, fn (WorkforceOffice $office, User $by): array => app(ProjectDesk::class)->accept($project, ActingFor::person($by, $office), 1)));
        self::assertSame($project->id, $asks()->id, 'Also while it is worked on.');
        $project = $this->workersCome($project);

        $parts = collect(array_filter(array_map(static fn (WorkforcePlanStep $one): ?WorkforceOrder => $one->order, $this->steps($project))));
        self::assertSame([], $parts->reject(static fn (WorkforceOrder $one): bool => in_array($one->stage, [Stage::Completed, Stage::Closed], true))->map(static fn (WorkforceOrder $one): string => $one->stage->value.' '.$one->stage_reason)->all());
        // Whoever leads the project joins the parts and does none of them.
        unset($staff['chief_of_staff']);
        self::assertCount(count($staff), $parts);
        self::assertEqualsCanonicalizing(array_values($staff), $parts->pluck('deployment_id')->map(intval(...))->all(), 'Each part has its own employee.');
        self::assertNotNull($project->result_id, $project->state.' '.$project->why);

        return [$project, $this->pastTheDoors(static fn (): WorkforceDeliverable => WorkforceDeliverable::query()->findOrFail($project->result_id))];
    }

    /** @return list<array{0: string, 1: string, 2: string|null}> */
    private function every(WorkforceDeliverable $made): array
    {
        return array_map(static fn (array $one): array => [$one['key'], (string) $one['value'], $one['currency'] ?? null], $made->content['figures']);
    }

    /** @return array<string, array{0: string, 1: string|null}> */
    private function figuresOf(WorkforceDeliverable $made): array
    {
        return array_reduce($this->every($made), static fn (array $all, array $one): array => $all + [$one[0] => [$one[1], $one[2]]], []);
    }
}
