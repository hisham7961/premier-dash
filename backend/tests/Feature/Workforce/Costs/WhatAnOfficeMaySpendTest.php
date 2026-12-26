<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Costs;

use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Workforce\Contracts\Ledger;
use App\Domain\Workforce\Contracts\PursesOfRuns;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Costs\Amounts;
use App\Domain\Workforce\Costs\BudgetDesk;
use App\Domain\Workforce\Costs\OfficeLedger;
use App\Domain\Workforce\Costs\WhyNot;
use App\Domain\Workforce\Quality\Inspection;
use App\Domain\Workforce\Skills\SkillLibrary;
use App\Models\AiBudget;
use App\Models\AiSpend;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceOffice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\PaysForTheWorkforce;
use Tests\TestCase;

/** Every paid call of the workforce is put to the one keeper, for the office and for whoever works in it. */
final class WhatAnOfficeMaySpendTest extends TestCase
{
    use PaysForTheWorkforce;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheBooksOfCost();
    }

    #[Test]
    public function paid_work_is_off_until_somebody_approved_a_budget_for_that_office_and_that_provider(): void
    {
        $here = $this->employeeFor($this->oursOffice, $this->employ($this->oursOffice));
        $there = $this->employeeFor($this->twoBooksOffice, $this->employ($this->twoBooksOffice));
        self::assertSame(BudgetKeeper::THE_OFFICE_PAYS_FOR_NOTHING['en'], $this->refused(fn () => $this->held($here)));

        $this->budget($this->oursOffice, '10');
        $row = $this->paid($here, '0.400000');

        self::assertSame([(int) $this->oursOffice->id, (int) $here->deployment->id, '0.400000', 'invented'], [(int) $row->workforce_office_id, (int) $row->workforce_deployment_id, (string) $row->actual_cost, $row->provider]);
        $this->refused(fn () => $this->held($there));
        $this->refused(fn () => $this->held($here, model: $this->pricedModel('another')));

        // What costs nothing asks nobody.
        self::assertSame('0.000000', $this->held($there, model: $this->pricedModel('local', '0', '0', isLocal: true))->row->refresh()->charge());
    }

    #[Test]
    public function work_that_has_to_be_paid_for_may_begin_once_a_budget_pays_for_it(): void
    {
        $this->app->bind(SkillCatalogue::class, SkillLibrary::class);
        $layla = $this->employ($this->oursOffice);
        $order = $this->order($this->oursOffice, $layla, ['skill_key' => 'public_research']);
        $acting = $this->employeeFor($this->oursOffice, $layla, $order);
        $isPaidFor = fn (): array => array_column($this->atWork($acting, static fn () => app(Inspection::class)->ofWork($acting, $order))->skills, 'paid_for', 'key');
        self::assertSame(['public_research' => false], $isPaidFor());

        $this->budget($this->oursOffice, '1');
        self::assertSame(['public_research' => true], $isPaidFor());

        // Used up, it is covered all the same: the run waits for the next month and says so.
        $this->paid($acting, '1');
        self::assertSame(['public_research' => true], $isPaidFor());
    }

    #[Test]
    public function the_limits_of_the_office_the_employee_and_the_piece_of_work_hold_together(): void
    {
        $layla = $this->employ($this->oursOffice);
        $this->budget($this->oursOffice, '6');
        $this->budget($this->oursOffice, '4', ['scope' => 'deployment', 'target' => (int) $layla->id]);
        $first = $this->employeeFor($this->oursOffice, $layla, $this->order($this->oursOffice, $layla, ['limits' => ['money' => '2.5', 'currency' => 'USD']]));
        $second = $this->employeeFor($this->oursOffice, $layla, $this->order($this->oursOffice, $layla));
        $other = $this->employeeFor($this->oursOffice, $this->employ($this->oursOffice, as: ['name_en' => 'Omar']));

        $this->paid($first, '1');
        $this->paid($first, '1');
        self::assertSame(BudgetKeeper::A_LIMIT_OF_THE_OFFICE['en'], $this->refused(fn () => $this->held($first)), 'The piece of work has half a dollar left.');
        $this->paid($second, '1');
        $this->paid($second, '1');
        $this->refused(fn () => $this->held($second));
        $this->paid($other, '1');
        $this->paid($other, '1');
        $this->refused(fn () => $this->held($other));
        self::assertSame('6.000000', (string) AiSpend::query()->sum('actual_cost'));
    }

    #[Test]
    public function a_department_a_kind_of_work_and_a_project_each_have_their_own(): void
    {
        $finance = $this->pastTheDoors(fn (): WorkforceDepartment => WorkforceDepartment::query()->create(['office_id' => $this->oursOffice->id, 'key' => 'finance', 'name_en' => 'Finance', 'name_ar' => 'المالية', 'position' => 1]));
        $project = 77;
        $layla = $this->employ($this->oursOffice, as: ['template_key' => 'financial_analyst', 'template_version' => 1]);
        $this->pastTheDoors(static fn () => $layla->update(['department_id' => $finance->id]));
        $order = $this->order($this->oursOffice, $layla, ['project_id' => $project]);
        $acting = $this->employeeFor($this->oursOffice, $layla->refresh(), $order);
        $this->budget($this->oursOffice, '100');

        foreach (['department' => (int) $finance->id, 'role' => 'financial_analyst', 'project' => $project] as $scope => $target) {
            $budget = $this->budget($this->oursOffice, '0.5', ['scope' => $scope, 'target' => $target]);
            $this->refused(fn () => $this->held($acting));
            $this->inOffice($this->oursOffice, $this->owner, fn () => app(BudgetDesk::class)->end($budget, $this->owner));
        }

        $row = $this->paid($acting, '1');
        self::assertSame([(int) $finance->id, 'financial_analyst', $project], [(int) $row->workforce_department_id, $row->workforce_role, (int) $row->workforce_project_id]);
    }

    #[Test]
    public function work_cut_in_pieces_given_to_others_or_begun_anew_stays_under_the_limit_of_the_whole(): void
    {
        $this->budget($this->oursOffice, '100');
        $layla = $this->employ($this->oursOffice);
        $whole = $this->order($this->oursOffice, $layla, ['limits' => ['money' => '2', 'currency' => 'USD']]);
        $piece = $this->order($this->oursOffice, $layla, ['parent_id' => $whole->id, 'depth' => 1, 'limits' => ['money' => '50', 'currency' => 'USD']]);
        $omar = $this->employ($this->oursOffice, as: ['name_en' => 'Omar', 'template_key' => 'something_else', 'template_version' => 1]);
        $deeper = $this->order($this->oursOffice, $omar, ['parent_id' => $piece->id, 'depth' => 2]);
        $beside = $this->order($this->oursOffice, $omar, ['parent_id' => $whole->id, 'depth' => 1]);

        $this->paid($this->employeeFor($this->oursOffice, $layla, $piece), '1');
        $this->paid($this->employeeFor($this->oursOffice, $omar, $deeper), '1');

        foreach ([[$layla, $whole], [$layla, $piece], [$omar, $deeper], [$omar, $beside]] as [$who, $order]) {
            $this->refused(fn () => $this->held($this->employeeFor($this->oursOffice, $who, $order)));
        }

        // Somebody asks with their own hands, for the same work: the same limit.
        $this->refused(fn () => $this->held($this->employeeFor($this->oursOffice, null, $whole)));
        self::assertSame('2.000000', $this->inOffice($this->oursOffice, $this->insider, fn (): string => (string) app(Ledger::class)->of($this->oursOffice, 'order', (int) $whole->id)->used->money));
    }

    #[Test]
    public function another_role_or_another_office_opens_nothing(): void
    {
        $this->budget($this->oursOffice, '1');
        $layla = $this->employ($this->oursOffice, as: ['kind' => 'shared', 'template_key' => 'a', 'template_version' => 1]);
        $this->paid($this->employeeFor($this->oursOffice, $layla), '1');
        // The month of the office is used up, whoever she is made into, and the other office she serves has none.
        $this->pastTheDoors(static fn () => $layla->employee()->first()->forceFill(['template_key' => 'b'])->save());
        $this->refused(fn () => $this->held($this->employeeFor($this->oursOffice, $layla->refresh())));
        $there = $this->employ($this->twoBooksOffice, employee: $this->pastTheDoors(static fn () => $layla->employee()->first()));
        $this->refused(fn () => $this->held($this->employeeFor($this->twoBooksOffice, $there)));
        self::assertSame([(int) $this->oursOffice->id], AiSpend::query()->distinct()->pluck('workforce_office_id')->map(intval(...))->all());
    }

    #[Test]
    public function the_last_fifth_is_kept_for_urgent_work_where_that_was_approved(): void
    {
        $this->budget($this->oursOffice, '5', ['when_near' => 'urgent_only']);
        $layla = $this->employ($this->oursOffice);
        $normal = $this->employeeFor($this->oursOffice, $layla, $this->order($this->oursOffice, $layla));
        $urgent = $this->employeeFor($this->oursOffice, $layla, $this->order($this->oursOffice, $layla, ['priority' => 'urgent']));

        foreach (range(1, 4) as $_) {
            $this->paid($normal, '1');
        }

        $this->refused(fn () => $this->held($normal));
        $this->paid($urgent, '1');
        $this->refused(fn () => $this->held($urgent));
    }

    #[Test]
    public function a_repeated_a_cancelled_and_a_half_call_each_count_for_what_they_were(): void
    {
        $this->budget($this->oursOffice, '3');
        $acting = $this->employeeFor($this->oursOffice, $this->employ($this->oursOffice));
        $keeper = app(BudgetKeeper::class);

        // Cancelled before it was sent: nothing is owed.
        $keeper->release($this->held($acting));
        self::assertSame('0', (string) (AiSpend::query()->counted()->sum('estimated_cost') ?: '0'));

        // Cut off half way: nobody can say what it cost, so what was held for it stays, as an estimate.
        $keeper->closeAfter($this->held($acting), new RuntimeException('Cut off'));
        // The same question again is a second call.
        $this->paid($acting, '0.7');
        $this->paid($acting, '0.7');

        self::assertSame('2.400000', DB::table('ai_spend')->where('state', 'settled')->selectRaw('sum('.AiSpend::CHARGE.') as s')->value('s'));
        $this->refused(fn () => $this->held($acting));
    }

    #[Test]
    public function a_late_bill_is_told_counted_once_and_can_use_a_limit_up(): void
    {
        $this->budget($this->oursOffice, '3');
        $acting = $this->employeeFor($this->oursOffice, $this->employ($this->oursOffice));
        $keeper = app(BudgetKeeper::class);
        $row = $keeper->settle($this->held($acting), null, 1_000_000, 0);
        self::assertFalse($row->cost_known);

        self::assertTrue($keeper->billed((int) $row->id, '2.5', 'Bill 7, line 3', $this->owner));
        self::assertFalse($keeper->billed((int) $row->id, '2.5', 'Bill 7, line 3', $this->owner), 'A bill entered twice is one bill.');
        $row->refresh();
        self::assertSame(['2.500000', '2.500000', true, 'Bill 7, line 3', (int) $this->owner->id], [(string) $row->actual_cost, $row->charge(), $row->cost_known, $row->receipt, (int) $row->billed_by]);
        self::assertSame('1.000000', (string) $row->estimated_cost, 'What had been held for it stays readable.');
        $this->refused(fn () => $this->held($acting));
    }

    #[Test]
    public function a_call_whose_worker_died_waiting_for_it_stays_as_an_estimate_beside_the_one_that_was_asked_again(): void
    {
        $this->budget($this->oursOffice, '2.5');
        $acting = $this->employeeFor($this->oursOffice, $this->employ($this->oursOffice));
        // The question had gone out, and the process was killed: nobody closes what was held for it.
        $lost = $this->held($acting)->row;
        $this->travel(16)->minutes();
        $this->paid($acting, '0.7');

        $lost->refresh();
        self::assertSame([AiSpend::SETTLED, false, '1.000000'], [$lost->state, $lost->cost_known, $lost->charge()]);
        $told = fn (): array => $this->inOffice($this->oursOffice, $this->insider, fn (): array => array_intersect_key(app(OfficeLedger::class)->sum(app(OfficeLedger::class)->rows($this->oursOffice)), array_flip(['actual', 'estimated', 'held', 'total'])));
        self::assertEquals(['actual' => '0.700000', 'estimated' => '1.000000', 'held' => '0.000000', 'total' => '1.700000'], $told());
        // 1.7 and one more dollar are above the limit.
        $this->refused(fn () => $this->held($acting));

        // The provider had not begun with it after all, and says so.
        self::assertTrue(app(BudgetKeeper::class)->billed((int) $lost->id, '0', 'Bill 9, not charged', $this->owner));
        self::assertEquals(['actual' => '0.700000', 'estimated' => '0.000000', 'held' => '0.000000', 'total' => '0.700000'], $told());
        $this->held($acting);
    }

    #[Test]
    public function a_limit_in_another_currency_holds_at_the_rate_of_the_day_and_gives_room_back_as_real_costs_come(): void
    {
        $this->budget($this->oursOffice, '50');
        $rate = fn (string $day, string $dollars): bool => DB::table('currency_rates')->insert([
            'odoo_connection_id' => $this->books['ours']->odoo_connection_id, 'odoo_id' => (int) str_replace('-', '', $day), 'company_id' => $this->books['ours']->id, 'currency_code' => 'USD', 'base_currency_code' => 'KWD',
            'rate' => $dollars, 'inverse_rate' => '0.3', 'rate_date' => $day, 'source' => 'odoo', 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->travelTo('2027-03-10 09:00:00');
        $acting = $this->employeeFor($this->oursOffice, $this->employ($this->oursOffice, ['budget' => ['day' => '1', 'currency' => 'KWD']]));
        // Without a rate nobody knows how far a dinar goes, so nothing is paid.
        $this->refused(fn () => $this->held($acting));

        // One dinar is 3.25 dollars today: three calls of a dollar have room, and a fourth has none.
        $rate('2027-03-10', '3.25');
        $this->app->forgetScopedInstances();
        $under = [$this->held($acting), $this->held($acting), $this->held($acting)];
        $this->refused(fn () => $this->held($acting));
        // Two of them came to a quarter: 0.25, 0.25 and 1 are 1.5, one more makes 2.5, and another would make 3.5.
        app(BudgetKeeper::class)->settle($under[0], '0.25', 1, 0);
        app(BudgetKeeper::class)->settle($under[1], '0.25', 1, 0);
        $this->held($acting);
        $this->refused(fn () => $this->held($acting));

        // On the next day a dinar is 1.5 dollars, and what the day before took is not counted in it.
        $this->travelTo('2027-03-11 09:00:00');
        $rate('2027-03-11', '1.5');
        $this->app->forgetScopedInstances();
        $this->held($acting);
        $this->refused(fn () => $this->held($acting));
        // What was charged is told in the currency it was charged in, whatever the limit was set in.
        self::assertSame(['0.250000', '0.250000'], AiSpend::query()->where('cost_known', true)->pluck('actual_cost')->all());
    }

    #[Test]
    public function a_run_has_a_purse_that_says_why_it_has_to_stop_and_outlives_a_restart(): void
    {
        config(['premier.workforce.ceilings.tokens' => 3_000_000]);
        $this->budget($this->oursOffice, '100', ['limits' => ['pages' => ['run' => 10]]]);
        $layla = $this->employ($this->oursOffice, ['limits' => ['seconds' => 600, 'tokens' => 3_000_000, 'pages' => 20], 'budget' => ['run' => '2', 'currency' => 'USD']]);
        $order = $this->order($this->oursOffice, $layla);
        $acting = $this->employeeFor($this->oursOffice, $layla, $order);
        $next = static fn (string $usd, int $tokens = 0, int $pages = 0, int $seconds = 0): Amounts => new Amounts($usd, 'USD', $tokens, $pages, 1, $seconds);

        $this->atWork($acting, function () use ($acting, $next): void {
            $purse = app(PursesOfRuns::class)->ofRun(4_711, $acting, $next('1'));
            self::assertTrue($purse->allows($next('1', 1_000_000, 5)), (string) $purse->why());
            $keeper = app(BudgetKeeper::class);
            $keeper->settle($keeper->reserve($this->priced, $acting->user, 1_000_000, 0, 'workforce'), '1.2', 1_000_000, 0);
            self::assertSame(['1.200000', 1_000_000, 1], [$purse->taken()->money, $purse->taken()->tokens, $purse->taken()->calls]);
            self::assertSame('0.800000', $purse->left()->money);
            self::assertFalse($purse->allows($next('1')));
            self::assertSame(WhyNot::RUN_LIMIT, $purse->why());
        });

        // The worker is gone and another takes the run up: what was spent is still spent.
        $this->travel(5)->minutes();
        $this->app->forgetScopedInstances();
        $this->atWork($acting, function () use ($acting, $next): void {
            $purse = app(PursesOfRuns::class)->ofRun(4_711, $acting, $next('0.1'));
            self::assertSame('1.200000', $purse->taken()->money);
            self::assertTrue($purse->allows($next('0.5', 10, 10)), (string) $purse->why());
            self::assertFalse($purse->allows($next('0.5', 10, 11)));
            self::assertSame(WhyNot::OUT_OF_PAGES, $purse->why());
            self::assertFalse($purse->allows($next('0.1', 2_500_000)));
            self::assertSame(WhyNot::RUN_LIMIT, $purse->why());
            // The five minutes nobody worked at it were no work of this run.
            $this->travel(9)->minutes();
            self::assertTrue($purse->allows($next('0.1')));
            $this->travel(2)->minutes();
            self::assertFalse($purse->allows($next('0.1')));
            self::assertSame(WhyNot::OUT_OF_TIME, $purse->why());
            $purse->close();
        });
        self::assertSame(1, DB::table('workforce_purses')->count());
        self::assertSame(1, AiSpend::query()->where('workforce_run_id', 4_711)->count());
    }

    #[Test]
    public function a_paused_office_asks_for_nothing_more_and_what_was_under_way_is_still_counted(): void
    {
        $this->budget($this->oursOffice, '10');
        $acting = $this->employeeFor($this->oursOffice, $this->employ($this->oursOffice));
        $held = $this->held($acting);
        $this->putOffice($this->oursOffice, WorkforceOffice::PAUSED);
        $acting = $this->employeeFor($this->oursOffice->refresh(), $acting->deployment);

        self::assertSame(BudgetKeeper::THE_OFFICE_RESTS['en'], $this->refused(fn () => $this->held($acting)));
        self::assertSame('0.900000', app(BudgetKeeper::class)->settle($held, '0.9', 1, 0)->charge());
    }

    #[Test]
    public function a_day_and_a_run_have_their_own_limit_and_a_new_day_begins_by_the_clock_of_the_office(): void
    {
        // The clock of the office is three hours ahead of the one records are kept by.
        $this->travelTo('2027-03-10 20:30:00');
        $this->budget($this->oursOffice, '10', ['day_money' => '2', 'run_money' => '1.5']);
        $acting = $this->employeeFor($this->oursOffice, $this->employ($this->oursOffice));
        $this->refused(fn () => $this->held($acting, 1_600_000));
        $this->paid($acting, '1');
        $this->paid($acting, '1');
        $this->refused(fn () => $this->held($acting));
        $this->travelTo('2027-03-10 21:30:00');
        $this->paid($acting, '1');
        self::assertSame(3, AiSpend::query()->count());
    }

    #[Test]
    public function a_wider_limit_of_the_installation_still_holds_over_every_office(): void
    {
        $this->budget($this->oursOffice, '10');
        $acting = $this->employeeFor($this->oursOffice, $this->employ($this->oursOffice));
        AiBudget::query()->create(['scope' => 'global', 'period' => 'monthly', 'limit_usd' => '1', 'is_enabled' => true]);
        $this->paid($acting, '1');
        $this->refused(fn () => $this->held($acting));
    }

    #[Test]
    public function what_a_whole_day_leaves_too_little_room_for_is_not_put_off_to_the_next(): void
    {
        // Of a dollar a day the last fifth is for urgent work, so eight tenths are there for any other. A day has 500 tokens.
        $this->budget($this->oursOffice, '10', ['day_money' => '1', 'when_near' => 'urgent_only', 'limits' => ['tokens' => ['day' => 500]]]);
        $layla = $this->employ($this->oursOffice);
        $again = function (string $usd, int $tokens) use ($layla): array {
            $acting = $this->employeeFor($this->oursOffice, $layla, $this->order($this->oursOffice, $layla));
            $purse = $this->atWork($acting, static fn () => app(PursesOfRuns::class)->open($acting, new Amounts($usd, 'USD', tokens: $tokens, pages: 0, calls: 1, seconds: 1)));

            return [$purse->why(), $purse->again()?->toDateString()];
        };

        self::assertSame([[WhyNot::OFFICE_LIMIT, null], [WhyNot::OFFICE_LIMIT, null], [null, null]], [$again('0.9', 1), $again('0.1', 501), $again('0.7', 400)]);
        $this->paid($this->employeeFor($this->oursOffice, $layla), '0.3', 0);
        self::assertSame([WhyNot::OFFICE_LIMIT, now()->timezone('Asia/Kuwait')->addDay()->toDateString()], $again('0.7', 1));
    }

    #[Test]
    public function the_budget_of_an_office_is_a_budget_for_its_own_work_alone(): void
    {
        $keeper = app(BudgetKeeper::class);
        self::assertFalse($keeper->hasAny());
        $this->budget($this->oursOffice, '5');
        $ours = $this->employeeFor($this->oursOffice, $this->employ($this->oursOffice));
        $theirs = $this->employeeFor($this->theirsOffice, $this->employ($this->theirsOffice), person: $this->owner);

        self::assertSame([false, true, false], [$keeper->hasAny(), $this->atWork($ours, $keeper->hasAny(...)), $this->atWork($theirs, $keeper->hasAny(...))]);
    }
}
