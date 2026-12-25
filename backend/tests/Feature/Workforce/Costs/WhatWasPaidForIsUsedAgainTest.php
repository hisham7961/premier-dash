<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Costs;

use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Strategy\Ports\StateOfTheBooks;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Capabilities;
use App\Domain\Workforce\Contracts\Pulse;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Contracts\SkillDesk;
use App\Domain\Workforce\Governance\Verdict;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Skills\Figure;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\SkillDefinition;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Skills\Standing;
use App\Models\AiModel;
use App\Models\AiSpend;
use App\Models\User;
use App\Models\WorkforceKeptResult;
use App\Models\WorkforceOffice;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Context;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PaysForTheWorkforce;
use Tests\TestCase;

/** The same question over the same books is paid for once, for whoever may still read the answer and for nobody else. */
final class WhatWasPaidForIsUsedAgainTest extends TestCase
{
    use PaysForTheWorkforce;
    use RefreshDatabase;

    private object $desk;

    private object $state;

    /** @var array<string, bool> */
    private array $allowed = ['is' => true];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheBooksOfCost();
        $this->budget($this->oursOffice, '50');
        $this->budget($this->twoBooksOffice, '50');
        $this->desk = new class($this->priced) implements SkillDesk
        {
            public int $used = 0;

            public function __construct(private readonly AiModel $model) {}

            public function whyNot(ActingFor $acting, string $skill, array $input, array $restsOn = []): ?string
            {
                return null;
            }

            public function use(ActingFor $acting, string $skill, array $input, ?Pulse $pulse = null): SkillResult
            {
                $this->used++;
                $keeper = app(BudgetKeeper::class);
                $keeper->settle($keeper->reserve($this->model, $acting->user, 1_000, 0, 'workforce'), '0.01', 1_000, 0);

                return new SkillResult(SkillResult::DONE, figures: [new Figure('margin', ['en' => 'Margin', 'ar' => 'الهامش'], '12.5', '%', asOf: '2027-03-01')], restsOn: [P::REPORTS_VIEW_COMBINED], made: $skill === 'invented.act' ? [['kind' => 'note', 'id' => 1]] : [], words: ['en' => 'Said', 'ar' => 'قيل']);
            }
        };
        $this->state = new class implements StateOfTheBooks
        {
            public string $state = 'one';

            public function stateOf(array $companyIds): string
            {
                return $this->state;
            }
        };
        $catalogue = new class implements SkillCatalogue
        {
            public function all(): array
            {
                return [];
            }

            public function get(string $key): ?Skill
            {
                return new class($key) implements Skill
                {
                    public function __construct(private readonly string $key) {}

                    public function definition(): SkillDefinition
                    {
                        $names = ['en' => 'Invented skill', 'ar' => 'مهارة مخترعة'];

                        return new SkillDefinition($this->key, 1, $names, $names, [], [], [], [P::WORKFORCE_VIEW], 'internal', effect: $this->key === 'invented.act' ? 'draft' : 'none', cost: $this->key === 'invented.free' ? 'none' : 'model');
                    }

                    public function standing(WorkforceOffice $office): Standing
                    {
                        return Standing::ready();
                    }

                    public function run(SkillCall $call): SkillResult
                    {
                        return SkillResult::without(SkillResult::FAILED, 'not_asked_here');
                    }
                };
            }
        };
        $capabilities = new class($this->allowed) implements Capabilities
        {
            /** @param  array<string, bool>  $allowed */
            public function __construct(private array &$allowed) {}

            public function of(ActingFor $acting, string $act, ?SkillDefinition $skill = null): Verdict
            {
                return $this->allowed['is'] ? Verdict::allowed() : Verdict::refused('not_permitted');
            }
        };
        $this->app->bind(SkillDesk::class, fn (): SkillDesk => $this->desk);
        $this->app->instance(SkillCatalogue::class, $catalogue);
        $this->app->instance(StateOfTheBooks::class, $this->state);
        $this->app->instance(Capabilities::class, $capabilities);
    }

    #[Test]
    public function the_same_question_is_answered_from_what_was_paid_for_until_something_it_rests_on_moves(): void
    {
        $layla = $this->employeeFor($this->oursOffice, $this->employ($this->oursOffice));
        $first = $this->ask($layla, ['year' => 2027, 'of' => ['b' => 1, 'a' => 2]]);
        $again = $this->ask($layla, ['of' => ['a' => 2, 'b' => 1], 'year' => 2027]);
        self::assertEquals($first, $again);
        self::assertSame([1, 1, 1], [$this->desk->used, AiSpend::query()->count(), $this->kept('used_again')]);
        self::assertSame('invented.reading', AiSpend::query()->value('workforce_skill'));

        // A colleague for the same person has the same rights.
        $this->ask($this->employeeFor($this->oursOffice, $this->employ($this->oursOffice, as: ['name_en' => 'Omar'])), ['year' => 2027, 'of' => ['b' => 1, 'a' => 2]]);
        self::assertSame(1, $this->desk->used);

        $this->ask($layla, ['year' => 2026]);
        self::assertSame(2, $this->desk->used);
        $this->state->state = 'two';
        $this->ask($layla, ['year' => 2026]);
        self::assertSame(3, $this->desk->used);
        $this->travel(13)->hours();
        $this->ask($layla, ['year' => 2026]);
        self::assertSame(4, $this->desk->used);
    }

    #[Test]
    public function another_office_another_person_and_a_right_that_is_gone_get_nothing_of_it(): void
    {
        $this->ask($this->employeeFor($this->oursOffice, $layla = $this->employ($this->oursOffice)));
        $this->ask($this->employeeFor($this->twoBooksOffice, $this->employ($this->twoBooksOffice)));
        self::assertSame(2, $this->desk->used);
        $this->ask($this->employeeFor($this->oursOffice, $layla, person: $this->owner));
        self::assertSame(3, $this->desk->used);

        // The version of the employee does not name what the result rests on.
        $narrow = $this->pastTheDoors(fn (): ActingFor => ActingFor::employee($layla, $this->insider, $this->oursOffice, [P::WORKFORCE_VIEW]));
        $this->ask($narrow);
        $this->ask($narrow);
        self::assertSame(5, $this->desk->used);

        $this->allowed['is'] = false;
        $this->ask($this->employeeFor($this->oursOffice, $layla));
        self::assertSame(6, $this->desk->used, 'Whether it is let is asked where it always is.');
    }

    #[Test]
    public function an_act_is_never_repeated_from_here_and_what_is_free_is_worked_out_anew(): void
    {
        $layla = $this->employeeFor($this->oursOffice, $this->employ($this->oursOffice));

        foreach (['invented.act', 'invented.free'] as $skill) {
            $this->ask($layla, skill: $skill);
            $this->ask($layla, skill: $skill);
        }

        self::assertSame([4, 0], [$this->desk->used, $this->pastTheDoors(static fn (): int => WorkforceKeptResult::query()->count())]);
    }

    #[Test]
    public function what_an_employee_has_a_job_do_is_charged_to_its_work_and_a_job_of_nobody_to_nobody(): void
    {
        config(['queue.default' => 'database']);
        $layla = $this->employ($this->oursOffice);
        $order = $this->order($this->oursOffice, $layla);
        $acting = $this->employeeFor($this->oursOffice, $layla, $order);
        $this->atWork($acting, function (): void {
            PaysInAJob::dispatch((int) $this->priced->id, (int) $this->insider->id);
        });
        PaysInAJob::dispatch((int) $this->priced->id, (int) $this->insider->id);
        $this->app->forgetScopedInstances();
        Context::flush();
        $this->artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0, '--memory' => 2048]);

        $rows = AiSpend::query()->orderBy('id')->get();
        self::assertSame([[(int) $this->oursOffice->id, (int) $layla->id, (int) $order->id], [null, null, null]], $rows->map(static fn (AiSpend $one): array => [$one->workforce_office_id, $one->workforce_deployment_id, $one->workforce_order_id])->all());
        self::assertNull(app(OfficeContext::class)->office());
    }

    /** @param  array<string, mixed>  $input */
    private function ask(ActingFor $acting, array $input = ['year' => 2027], string $skill = 'invented.reading'): SkillResult
    {
        return $this->atWork($acting, static fn (): SkillResult => app(SkillDesk::class)->use($acting, $skill, $input));
    }

    private function kept(string $column): int
    {
        return $this->pastTheDoors(static fn (): int => (int) WorkforceKeptResult::query()->sum($column));
    }
}

/** Something a job does later that costs money. */
final class PaysInAJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(private readonly int $model, private readonly int $person) {}

    public function handle(BudgetKeeper $keeper): void
    {
        $keeper->settle($keeper->reserve(AiModel::query()->with('provider')->findOrFail($this->model), User::query()->findOrFail($this->person), 1_000, 0, 'workforce'), '0.01', 1_000, 0);
    }
}
