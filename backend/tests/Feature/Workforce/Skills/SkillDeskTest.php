<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Skills;

use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Agents\AgentRegistry;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Capabilities;
use App\Domain\Workforce\Contracts\Grants;
use App\Domain\Workforce\Contracts\Holds;
use App\Domain\Workforce\Contracts\Pulse;
use App\Domain\Workforce\Contracts\SkillDesk;
use App\Domain\Workforce\Governance\Hold;
use App\Domain\Workforce\Governance\Verdict;
use App\Domain\Workforce\Missing\NobodyDecides;
use App\Domain\Workforce\Skills\SkillLibrary;
use App\Domain\Workforce\Skills\SkillRegister;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Staff\StaffDesk;
use App\Domain\Workforce\Studio\Beginnings;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceSkillUse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EvaluatesModels;
use Tests\Support\SkillWorld;
use Tests\TestCase;

/** Everything that is asked before a skill runs, one after the other, and what is left of a use. */
final class SkillDeskTest extends TestCase
{
    use EvaluatesModels;
    use RefreshDatabase;
    use SkillWorld;

    /** The act something was lent for. */
    public static string $lentFor = '';

    private const MAY = ['from' => '2026-05-01', 'to' => '2026-05-31'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheSkills();
        $this->mirror('ours')->invoice('S/1', '2026-05-04', ['untaxed' => '1000.500']);
    }

    /** @param  list<string>  $unknown */
    private function assertRefused(string $why, SkillResult $result, array $unknown = [], string $state = SkillResult::REFUSED): void
    {
        $this->assertSame([$state, $why, $unknown, [], [], []], [$result->state, $result->why, $result->unknown, $result->figures, $result->tables, $result->made]);
    }

    /** One financial officer: the specialist of the assistant and the employee are the same one, and what it says is what the page of the finances says. */
    #[Test]
    public function the_financial_officer_of_an_office_is_the_specialist_of_the_assistant_and_has_the_figure_of_the_older_page(): void
    {
        [$asked, $problems] = $this->inOffice($this->oursOffice, $this->owner, fn (): array => app(Beginnings::class)->asked($this->oursOffice, ['role' => 'cfo', 'name_en' => 'Khalid', 'name_ar' => 'خالد']));
        $this->assertSame([], $problems);
        [$drafted, $problems] = $this->inOffice($this->oursOffice, $this->owner, fn (): array => app(StaffDesk::class)->draft($this->oursOffice, $asked, $this->owner));
        $this->assertSame([], $problems);
        $is = $this->pastTheDoors(static fn (): ?string => $drafted->refresh()->employee->specialist);
        $this->assertSame(AgentRegistry::CFO, $is);

        $officer = $this->employeeWith($this->oursOffice, ['financial_analysis']);
        $this->pastTheDoors(static fn () => $officer->employee->forceFill(['specialist' => $is])->save());
        $beside = $this->callAs($this->owner, 'GET', '/api/v1/workforce/mine/who-works-on?kind=specialist&which='.AgentRegistry::CFO)->assertOk()->json('data');
        $this->assertContains('d'.$officer->id, array_column($beside, 'id'));

        $page = $this->callAs($this->owner, 'GET', '/api/v1/finance?companies='.$this->books['ours']->id.'&range=custom&start=2026-05-01&end=2026-05-31')->assertOk()->json('data.revenue.net_invoiced_sales.value');
        $here = $this->useAs($officer, $this->oursOffice, 'financial_analysis', self::MAY)->figures[0];
        $this->assertSame(['1000.500', '1000.500'], [$page, $here->value]);
    }

    #[Test]
    public function an_employee_uses_a_skill_of_its_terms_and_the_figure_is_the_one_of_the_books(): void
    {
        $analyst = $this->employeeWith($this->oursOffice, ['financial_analysis']);
        $result = $this->useAs($analyst, $this->oursOffice, 'financial_analysis', self::MAY);

        $this->assertSame(SkillResult::DONE, $result->state);
        $figure = $result->figures[0];
        $this->assertSame(['net_invoiced_sales', '1000.500', 'KWD', '2026-05-01/2026-05-31', '2026-05-31', false], [$figure->key, $figure->value, $figure->currency, $figure->basis, $figure->asOf, $figure->estimated]);
        $this->assertContains(P::FINANCE_VIEW, $result->restsOn);

        $line = $this->pastTheDoors(static fn () => WorkforceSkillUse::query()->sole());
        $this->assertSame(['financial_analysis', 1, 'done', null, (int) $analyst->id, (int) $this->insider->id], [$line->skill_key, $line->version, $line->state, $line->why, (int) $line->deployment_id, (int) $line->on_behalf_of]);
        // Neither what was asked nor what came out is in it.
        $this->assertStringNotContainsString('1000.5', (string) json_encode($line->getAttributes()));
        $this->assertStringNotContainsString('2026-05', (string) json_encode(array_diff_key($line->getAttributes(), ['used_at' => 1])));
    }

    #[Test]
    public function without_somebody_who_decides_nothing_is_allowed(): void
    {
        $analyst = $this->employeeWith($this->oursOffice, ['financial_analysis']);
        $this->app->bind(Capabilities::class, NobodyDecides::class);
        $this->assertRefused('nobody_decides', $this->useAs($analyst, $this->oursOffice, 'financial_analysis', self::MAY));

        $this->letEveryActBeAsked(Verdict::needsApproval('workforce.act', 'above_the_level'));
        $this->assertRefused('needs_approval', $this->useAs($analyst, $this->oursOffice, 'financial_analysis', self::MAY), ['approval:workforce.act', 'why:above_the_level']);
    }

    #[Test]
    public function a_skill_that_is_not_among_its_terms_an_older_one_and_an_employee_not_at_work_are_refused(): void
    {
        $analyst = $this->employeeWith($this->oursOffice, ['financial_analysis']);
        $this->assertRefused('not_among_its_skills', $this->useAs($analyst, $this->oursOffice, 'cash_forecast'));
        $this->assertRefused('skill_not_known', $this->useAs($analyst, $this->oursOffice, 'run_a_command', ['command' => 'ls']));

        // Trained in an older version: it goes on reading, and leaves nothing behind before its terms are renewed.
        $older = $this->employ($this->oursOffice, ['skills' => [['key' => 'financial_analysis', 'version' => 0], ['key' => 'decision_draft', 'version' => 0]], 'permissions' => self::everyRight()]);
        $this->assertTrue($this->useAs($older, $this->oursOffice, 'financial_analysis', self::MAY)->isDone());
        $this->assertRefused('terms_name_an_older_skill', $this->useAs($older, $this->oursOffice, 'decision_draft', self::somethingFor('decision_draft')));

        $this->pastTheDoors(static fn () => WorkforceDeployment::query()->whereKey($analyst->id)->update(['state' => WorkforceDeployment::SUSPENDED]));
        $this->assertRefused('employee_not_at_work', $this->useAs($analyst, $this->oursOffice, 'financial_analysis', self::MAY));
    }

    #[Test]
    public function a_right_taken_away_between_two_uses_ends_the_second(): void
    {
        $analyst = $this->employeeWith($this->oursOffice, ['financial_analysis']);
        $this->assertTrue($this->useAs($analyst, $this->oursOffice, 'financial_analysis', self::MAY)->isDone());

        DB::table('permission_user')->where('user_id', $this->insider->id)->whereIn('permission_id', DB::table('permissions')->where('key', P::FINANCE_VIEW)->select('id'))->delete();
        Role::query()->each(static fn (Role $role) => $role->permissions()->detach(DB::table('permissions')->where('key', P::FINANCE_VIEW)->value('id')));
        $this->insider = $this->insider->fresh();
        $this->app->forgetScopedInstances();
        $this->assertRefused('not_permitted', $this->useAs($analyst, $this->oursOffice, 'financial_analysis', self::MAY), ['right:'.P::FINANCE_VIEW]);
    }

    #[Test]
    public function a_run_that_goes_on_reads_with_the_rights_its_person_has_at_each_use(): void
    {
        $this->aMonthOfBooks(['ours' => '1000.500']);
        // One and the same for the whole of a run, as whoever began it was read then.
        $acting = ActingFor::employee($this->employeeWith($this->oursOffice, ['financial_analysis']), $this->insider, $this->oursOffice, self::everyRight());
        $use = static fn (): SkillResult => app(SkillDesk::class)->use($acting, 'financial_analysis', self::MAY);
        $this->assertSame('-40.000', self::amounts($use())['cash']);

        // Rights the skill does without: it goes on, and what they opened is held back.
        $this->takeAway(P::FINANCE_VIEW_PROFIT, P::FINANCE_VIEW_BANK_BALANCES);
        $second = $use();
        $this->assertSame([], array_intersect(['net_profit', 'operating_profit', 'cash'], array_keys(self::amounts($second))));
        $this->assertSame('40.000', self::amounts($second)['operating_expenses']);
        $this->assertContains('not_permitted', $second->unknown);
        $this->assertSame([], array_intersect([P::FINANCE_VIEW_PROFIT, P::FINANCE_VIEW_BANK_BALANCES], $second->restsOn));
        // The statement of the same skill goes by the same person.
        $this->assertStringNotContainsString('-40', (string) json_encode($second->tables));
    }

    #[Test]
    public function whoever_is_an_owner_no_longer_is_none_at_the_next_use(): void
    {
        $this->aMonthOfBooks(['ours' => '1000.500']);
        $acting = ActingFor::person($this->owner, $this->oursOffice);
        $use = static fn (): SkillResult => app(SkillDesk::class)->use($acting, 'financial_analysis', self::MAY);
        $this->assertSame('-40.000', self::amounts($use())['cash']);

        DB::table('users')->where('id', $this->owner->id)->update(['is_owner' => false]);
        $again = User::query()->findOrFail($this->owner->id);
        $again->permissionOverrides()->sync(DB::table('permissions')->whereIn('key', [P::STRATEGY_VIEW, P::STRATEGY_VIEW_FINANCE, P::WORKFORCE_VIEW, P::FINANCE_VIEW, P::LEGAL_VIEW])->pluck('id')->all());
        $again->companies()->sync([(int) $this->books['ours']->id]);
        $second = $use();
        $this->assertSame([], array_intersect(['net_profit', 'operating_expenses', 'cash'], array_keys(self::amounts($second))), (string) $second->why);
    }

    #[Test]
    public function the_rights_of_the_terms_are_the_ceiling_and_the_rights_of_the_skill_are_below_it(): void
    {
        // What its person may do and its terms do not name is not done.
        $narrow = $this->employeeWith($this->oursOffice, ['financial_analysis'], [P::SALES_VIEW]);
        $this->assertRefused('beyond_its_terms', $this->useAs($narrow, $this->oursOffice, 'financial_analysis', self::MAY), ['right:'.P::FINANCE_VIEW]);

        // Named without profit: sales come, profit does not, and that something is held back is said.
        $noProfit = $this->employeeWith($this->oursOffice, ['financial_analysis'], [P::FINANCE_VIEW, P::STRATEGY_VIEW, P::STRATEGY_VIEW_FINANCE]);
        $result = $this->useAs($noProfit, $this->oursOffice, 'financial_analysis', self::MAY);
        $keys = array_map(static fn ($one): string => $one->key, $result->figures);
        $this->assertContains('net_invoiced_sales', $keys);
        $this->assertSame([], array_intersect(['net_profit', 'operating_profit', 'operating_expenses', 'cash'], $keys));
        $this->assertContains('not_permitted', $result->unknown);
        $this->assertSame([], $result->tables);

        // The statement comes with the right to read reports, and still without a profit.
        $reports = $this->employeeWith($this->oursOffice, ['financial_analysis'], [P::FINANCE_VIEW, P::REPORTS_VIEW]);
        [$statement] = $this->useAs($reports, $this->oursOffice, 'financial_analysis', self::MAY)->tables;
        $this->assertStringContainsString('1000.5', (string) json_encode($statement['rows']));
        $profits = array_filter($statement['rows'], static fn (array $row): bool => preg_match('/profit|ربح/iu', implode(' ', (array) $row['figure'])) === 1 && is_array($row['value']));
        $this->assertSame([], $profits);

        // The version in force counts, not the terms somebody hands over.
        $forged = ActingFor::employee($narrow, $this->insider, $this->oursOffice, self::everyRight());
        $this->assertRefused('beyond_its_terms', app(SkillDesk::class)->use($forged, 'financial_analysis', self::MAY), ['right:'.P::FINANCE_VIEW]);
    }

    #[Test]
    public function what_was_lent_for_one_act_is_read_by_no_skill_that_does_another(): void
    {
        $this->app->bind(Grants::class, static fn (): Grants => new class implements Grants
        {
            public function besideTheCeiling(ActingFor $acting, ?string $act = null): array
            {
                return $act === SkillDeskTest::$lentFor ? [P::REPORTS_VIEW] : [];
            }

            public function fields(ActingFor $acting, ?string $act = null): array
            {
                return array_fill_keys($this->besideTheCeiling($acting, $act), null);
            }
        });
        $one = $this->employeeWith($this->oursOffice, ['financial_analysis'], [P::FINANCE_VIEW]);
        $tables = fn (string $act): int => count([self::$lentFor = $act, $this->useAs($one, $this->oursOffice, 'financial_analysis', self::MAY)->tables][1]);
        $this->assertSame([0, 1], [$tables('simulate'), $tables('read_figures')]);
    }

    #[Test]
    public function an_office_at_rest_a_hold_and_a_run_that_was_stopped_end_it(): void
    {
        $analyst = $this->employeeWith($this->oursOffice, ['financial_analysis']);
        $acting = ActingFor::employee($analyst, $this->insider, $this->oursOffice, self::everyRight());
        $stopped = new class implements Pulse
        {
            public function beat(?string $step = null, ?int $done = null, ?int $known = null): bool
            {
                return false;
            }
        };
        $this->assertRefused('stopped', app(SkillDesk::class)->use($acting, 'financial_analysis', self::MAY, $stopped), state: SkillResult::FAILED);

        $this->app->bind(Holds::class, static fn (): Holds => new class implements Holds
        {
            public function on(ActingFor $acting): ?Hold
            {
                return new Hold(1, 'employee', 'Invented', new \DateTimeImmutable);
            }
        });
        $this->assertRefused('held', $this->useAs($analyst, $this->oursOffice, 'financial_analysis', self::MAY));
        $this->app->bind(Holds::class, NobodyDecides::class);

        $this->putOffice($this->oursOffice, WorkforceOffice::PAUSED);
        $this->app->forgetScopedInstances();
        $this->assertRefused('office_does_not_work', $this->useAs($analyst, $this->oursOffice, 'financial_analysis', self::MAY));
        $this->turnTheWorkforce(false);
        $this->assertRefused('off', $this->useAs($analyst, $this->oursOffice, 'financial_analysis', self::MAY));
    }

    #[Test]
    public function what_does_not_fit_is_asked_for_and_nothing_unknown_is_taken(): void
    {
        $of = fn (string $skill, array $input): SkillResult => $this->use($this->oursOffice, $skill, $input);
        $needs = SkillResult::NEEDS_INPUT;
        $this->assertRefused('say_first', $of('decision_draft', []), ['input:question', 'input:kind'], $needs);
        $this->assertRefused('say_first', $of('financial_analysis', ['from' => '2026-05-01']), ['input:to'], $needs);
        $this->assertRefused('input_does_not_fit', $of('financial_analysis', ['from' => '2026-05-31', 'to' => '2026-05-01']), ['input:to'], $needs);
        $this->assertRefused('input_does_not_fit', $of('financial_analysis', ['from' => '2026-02-30', 'to' => '2026-05-01']), ['input:from'], $needs);
        $this->assertRefused('input_does_not_fit', $of('financial_analysis', ['sql' => 'select 1']), ['input:sql'], $needs);
        $this->assertRefused('input_does_not_fit', $of('financial_analysis', ['company' => (int) $this->theirs->id]), ['input:company'], $needs);
        $this->assertRefused('input_does_not_fit', $of('what_if', ['assumptions' => [['lever' => 'magic', 'change_percent' => '5']]]), ['input:assumptions.0.lever'], $needs);
    }

    #[Test]
    public function what_costs_something_waits_for_a_purse(): void
    {
        $this->aSearchWithAPrice();
        $this->assertRefused('budget', $this->use($this->oursOffice, 'public_research', self::somethingFor('public_research')));
        $this->assertDatabaseCount('strategy_research_runs', 0);
    }

    #[Test]
    public function nobody_uses_a_skill_in_an_office_that_is_closed_to_them(): void
    {
        $this->assertRefused('not_there', $this->use($this->oursOffice, 'financial_analysis', self::MAY, $this->stranger));
        $this->assertRefused('part_of_the_books', $this->use($this->twoBooksOffice, 'financial_analysis', self::MAY, $this->half));
        $this->assertNotSame(SkillResult::DONE, $this->use($this->oursOffice, 'financial_analysis', self::MAY, $this->adviser)->state);
        $this->assertSame(0, $this->pastTheDoors(static fn (): int => WorkforceSkillUse::query()->count()));
    }

    #[Test]
    public function a_skill_that_was_turned_off_is_refused_at_the_next_use(): void
    {
        $analyst = $this->employeeWith($this->oursOffice, ['financial_analysis']);
        $this->assertTrue($this->useAs($analyst, $this->oursOffice, 'financial_analysis', self::MAY)->isDone());
        app(SkillRegister::class)->turnOff(app(SkillLibrary::class)->get('financial_analysis'), 'Invented', $this->owner);
        $this->assertRefused('skill_is_off', $this->useAs($analyst, $this->oursOffice, 'financial_analysis', self::MAY));
    }

    #[Test]
    public function an_employee_reads_how_the_models_do_and_the_cost_only_where_it_may_see_costs(): void
    {
        $model = $this->model('first');
        $this->evaluated($model, 'reporting', right: 36, of: 40, cost: 9000);
        $read = function (array $rights) use ($model): array {
            $result = $this->useAs($this->employeeWith($this->oursOffice, ['model_benchmark'], $rights), $this->oursOffice, 'model_benchmark', by: $this->owner);
            $this->assertSame(SkillResult::DONE, $result->state, (string) $result->why);
            $rows = array_values(array_filter($result->tables[0]['rows'], static fn (array $row): bool => in_array($model->name, (array) $row['model'], true) && $row['share']['value'] !== null));
            $this->assertCount(1, $rows);

            return [$rows[0], $result];
        };

        [$row, $result] = $read([P::WORKFORCE_VIEW, P::WORKFORCE_VIEW_COSTS]);
        $this->assertSame([['en' => __('workforce_quality.fit_states.good_enough', [], 'en'), 'ar' => __('workforce_quality.fit_states.good_enough', [], 'ar')], '90.0', '40', '0.009000', 'USD'], [$row['fit'], $row['share']['value'], $row['cases']['value'], $row['cost']['value'], $row['cost']['currency']]);
        $this->assertContains(P::WORKFORCE_VIEW_COSTS, $result->restsOn);

        [$row, $result] = $read([P::WORKFORCE_VIEW]);
        $this->assertArrayNotHasKey('cost', $row);
        $this->assertSame([P::WORKFORCE_VIEW], $result->restsOn);
        $this->assertNotContains('cost', array_column($result->tables[0]['columns'], 'key'));
    }
}
