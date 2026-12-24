<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Spend;

use App\Domain\Access\Permissions as P;
use App\Domain\Research\Allowance;
use App\Domain\Research\Limits\ResearchModule;
use App\Models\ResearchCeiling;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SpendsOnResearch;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** What several companies take together ends at a common ceiling, which only somebody who holds them all sets or sees. */
final class CeilingOverSeveralTest extends TestCase
{
    use RefreshDatabase;
    use SpendsOnResearch;
    use StrategyWorld;

    private const RIGHTS = [P::STRATEGY_VIEW, P::STRATEGY_VIEW_SOURCES, P::STRATEGY_VIEW_PORTFOLIO, P::REPORTS_VIEW_COMBINED, P::STRATEGY_ADMINISTER, P::STRATEGY_MANAGE_RESEARCH];

    private User $head;

    private User $ofOne;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy();
        $this->head = $this->userWith(self::RIGHTS, [$this->books['ours']->id, $this->books['gulf']->id, $this->books['riyadh']->id]);
        $this->ofOne = $this->userWith(self::RIGHTS, [$this->books['ours']->id]);
    }

    #[Test]
    public function what_one_company_spent_is_missing_for_the_others_under_the_same_ceiling(): void
    {
        foreach ([$this->ours, $this->twoBooks, $this->theirs] as $company) {
            $this->budgetFor($company);
        }

        $this->set($this->head, ['month_usd' => '0.03', 'month_pages' => 4])->assertCreated();
        $this->assertTrue($this->research($this->ours)->take(Allowance::MONEY, 20_000));
        $this->assertFalse($this->research($this->twoBooks)->take(Allowance::MONEY, 20_000));
        $this->assertTrue($this->research($this->twoBooks, 'less')->take(Allowance::MONEY, 10_000));
        $this->assertTrue($this->research($this->theirs)->take(Allowance::MONEY, 20_000));

        $this->assertTrue($this->research($this->ours, 'read')->take(Allowance::PAGES, 3));
        $this->assertFalse($this->research($this->twoBooks, 'read')->take(Allowance::PAGES, 2));
        $this->assertTrue($this->research($this->theirs, 'read')->take(Allowance::PAGES, 5));

        $this->set($this->head, ['month_usd' => '0.03', 'is_on' => false], ResearchCeiling::query()->sole())->assertOk();
        $this->assertTrue($this->research($this->twoBooks, 'off')->take(Allowance::MONEY, 20_000));
        $this->assertDatabaseHas('audit_logs', ['action' => 'research.ceiling_set', 'user_id' => $this->head->id]);
    }

    #[Test]
    public function one_for_a_kind_of_work_bounds_nothing_else(): void
    {
        $this->set($this->head, ['module' => ResearchModule::COMPETITORS, 'month_pages' => 1])->assertCreated();

        $this->assertFalse($this->research($this->ours, 'a', ResearchModule::COMPETITORS)->take(Allowance::PAGES, 2));
        $this->assertTrue($this->research($this->ours, 'b', ResearchModule::MARKETS)->take(Allowance::PAGES, 2));
    }

    #[Test]
    public function who_does_not_hold_every_company_under_it_neither_sets_it_nor_learns_of_it(): void
    {
        $this->set($this->ofOne, ['month_pages' => 4])->assertStatus(422)->assertJsonPath('problems.0', 'unknown_company');
        $this->set($this->head, ['month_pages' => 4, 'reaches_all' => true])->assertForbidden();
        $this->set($this->head, ['month_pages' => 4])->assertCreated()->assertJsonCount(1, 'data.ceilings')->assertJsonCount(2, 'data.ceilings.0.companies');

        $ceiling = ResearchCeiling::query()->sole();
        $this->callAs($this->ofOne, 'GET', '/api/v1/strategy/center/research')->assertOk()->assertJsonPath('data.ceilings', []);
        $this->set($this->ofOne, ['month_pages' => 9], $ceiling)->assertNotFound();
        $this->assertSame(4, (int) $ceiling->refresh()->month_pages);

        $this->set($this->owner, ['month_pages' => 9, 'reaches_all' => true])->assertCreated();
        $this->callAs($this->head, 'GET', '/api/v1/strategy/center/research')->assertOk()->assertJsonCount(1, 'data.ceilings');
        $this->assertFalse($this->research($this->theirs)->take(Allowance::PAGES, 10));
    }

    #[Test]
    public function what_bounds_nothing_or_one_company_alone_is_refused(): void
    {
        foreach (['bounds_nothing' => [], 'two_companies_at_least' => ['month_pages' => 4, 'companies' => [$this->ours->id]], 'pages_have_no_provider' => ['month_pages' => 4, 'provider' => 'search_service']] as $why => $with) {
            $this->set($this->head, $with)->assertStatus(422)->assertJsonPath('problems.0', $why);
        }
    }

    private function set(User $by, array $with, ?ResearchCeiling $ceiling = null): TestResponse
    {
        return $this->callAs($by, $ceiling === null ? 'POST' : 'PUT', '/api/v1/strategy/center/research/ceilings'.($ceiling === null ? '' : '/'.$ceiling->id), $with + [
            'name' => 'Both of them', 'reaches_all' => false, 'companies' => [$this->ours->id, $this->twoBooks->id], 'is_on' => true,
        ]);
    }
}
