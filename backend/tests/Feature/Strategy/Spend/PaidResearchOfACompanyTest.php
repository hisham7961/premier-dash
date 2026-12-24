<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Spend;

use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Ai\Gateway\AiGatewayException;
use App\Domain\Research\Allowance;
use App\Domain\Research\Limits\Errand;
use App\Domain\Research\Limits\ResearchModule;
use App\Domain\Research\Limits\ResearchPauses;
use App\Domain\Research\Limits\RunAllowance;
use App\Domain\Research\Limits\Unit;
use App\Domain\Research\Limits\UsedUp;
use App\Models\AiModel;
use App\Models\AiSpend;
use App\Models\LegalEntity;
use App\Models\ResearchBudget;
use App\Models\ResearchPause;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SpendsOnResearch;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** Money: no approved budget, no paid call, and never more than was approved, whatever happens in between. */
final class PaidResearchOfACompanyTest extends TestCase
{
    use RefreshDatabase;
    use SpendsOnResearch;
    use StrategyWorld;

    private const CENT = 10_000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy();
    }

    #[Test]
    public function without_an_approved_budget_nothing_is_paid_and_what_is_free_goes_on(): void
    {
        $run = $this->research($this->ours);

        $this->assertFalse($run->mayPay(RunAllowance::PAID_SEARCH));
        $this->assertFalse($run->take(Allowance::MONEY, self::CENT));
        $this->assertSame(UsedUp::NO_BUDGET, $run->why());
        $this->assertTrue($run->take(Allowance::PAGES, 1));
        $this->assertRefused(fn () => $this->askedModel($this->ours, $this->paidModel()), BudgetKeeper::NOTHING_ALLOWS_FOR_IT);
        $this->assertSame(0, AiSpend::query()->count());
    }

    /** Two runs hold what is left at once, each before the other has written anything. */
    #[Test]
    public function two_who_reach_for_the_last_cent_do_not_both_get_it(): void
    {
        $this->budgetFor($this->ours, ['month_money' => '0.03']);
        [$first, $second] = [$this->research($this->ours, 'one'), $this->research($this->ours, 'two')];
        $this->assertTrue($first->take(Allowance::MONEY, self::CENT));

        $got = [$first->take(Allowance::MONEY, 2 * self::CENT), $second->take(Allowance::MONEY, 2 * self::CENT)];

        $this->assertSame([true, false], $got);
        $this->assertSame(Allowance::MONEY, $second->why());
        $this->assertSame(Unit::MONTH, $second->usedUp()?->window);
        $this->assertSame('0.030000', $this->spent($this->ours));
    }

    /** What makes the test above true of two processes: the sum is read behind the lock, not before it. */
    #[Test]
    public function the_ledger_is_locked_before_it_is_added_up(): void
    {
        $this->budgetFor($this->ours);
        $asked = [];
        \DB::listen(static function ($query) use (&$asked): void {
            $asked[] = $query->sql;
        });
        $this->research($this->ours)->take(Allowance::MONEY, self::CENT);

        $lock = array_key_first(array_filter($asked, static fn (string $sql): bool => str_contains($sql, 'for update') && str_contains($sql, 'ai_budgets')));
        $sum = array_key_first(array_filter($asked, static fn (string $sql): bool => str_contains($sql, 'sum(') && str_contains($sql, 'ai_spend')));
        $this->assertNotNull($lock);
        $this->assertNotNull($sum);
        $this->assertLessThan($sum, $lock);
    }

    #[Test]
    public function a_search_that_was_paid_stays_paid_when_what_comes_after_it_fails(): void
    {
        $this->budgetFor($this->ours);
        $run = $this->research($this->ours);
        $this->assertTrue($run->take(Allowance::MONEY, self::CENT));

        try {
            throw new \RuntimeException('the answer never came');
        } catch (\RuntimeException) {
            $row = AiSpend::query()->findOrFail($run->receipt());
        }

        $this->assertSame([AiSpend::SETTLED, 'run-1', (int) $this->ours->id], [$row->state, $row->run_key, (int) $row->legal_entity_id]);
        $this->assertSame('0.010000', $this->spent($this->ours));
    }

    /** The answer came and what follows it broke, or nobody said what it cost. Both count as what was held for them. */
    #[Test]
    public function a_model_that_was_paid_counts_also_when_the_work_after_it_fails(): void
    {
        $model = $this->paidModel();
        $this->budgetFor($this->ours, ['month_money' => '1', 'paid_sources' => ['provider-one']]);
        $broke = $this->askedModel($this->ours, $model, 300_000);
        $broke->row->forceFill(['call_id' => 'call-1'])->save();
        app(BudgetKeeper::class)->settle($this->askedModel($this->ours, $model, 300_000, 'run-2'), null, null, null);

        CarbonImmutable::setTestNow(now()->addHour());
        $this->assertRefused(fn () => $this->askedModel($this->ours, $model, 500_000, 'run-3'));
        $this->assertSame('0.600000', $this->spent($this->ours));
    }

    #[Test]
    public function a_month_that_ends_while_a_run_goes_on_charges_each_month_with_its_own_calls(): void
    {
        CarbonImmutable::setTestNow('2027-01-31 20:30:00'); // Half past eleven at night in Kuwait.
        $this->budgetFor($this->ours, ['month_money' => '0.02', 'limits' => [Allowance::PAGES => [Unit::DAY => 2, Unit::MONTH => 2]]]);
        $run = $this->research($this->ours);
        $this->assertTrue($run->take(Allowance::MONEY, 2 * self::CENT));
        $this->assertTrue($run->take(Allowance::PAGES, 2));

        $again = $this->research($this->ours, 'run-2');
        $this->assertFalse($again->take(Allowance::MONEY, self::CENT));
        $this->assertSame('2027-01-31T21:00:00+00:00', $again->usedUp()?->again?->utc()->toIso8601String());

        CarbonImmutable::setTestNow('2027-01-31 21:30:00'); // The first of February there, and still January in London.
        $this->assertTrue($run->take(Allowance::MONEY, 2 * self::CENT));
        $this->assertFalse($this->research($this->ours, 'run-3')->take(Allowance::MONEY, self::CENT));
        $this->assertTrue($run->take(Allowance::PAGES, 2));
        $this->assertFalse($run->take(Allowance::PAGES, 1));
    }

    #[Test]
    public function one_company_never_spends_the_budget_of_another(): void
    {
        $this->budgetFor($this->ours, ['month_money' => '0.02']);
        $this->budgetFor($this->twoBooks, ['month_money' => '0.01']);

        $this->assertFalse($this->research($this->theirs)->take(Allowance::MONEY, self::CENT));
        $this->assertTrue($this->research($this->ours)->take(Allowance::MONEY, 2 * self::CENT));
        $this->assertTrue($this->research($this->twoBooks)->take(Allowance::MONEY, self::CENT));
        $this->assertSame(['0.020000', '0.010000', '0.000000'], array_map($this->spent(...), [$this->ours, $this->twoBooks, $this->theirs]));
    }

    /** Used up is no reason to turn to somebody else who is paid. */
    #[Test]
    public function a_provider_that_is_not_among_the_paid_sources_is_never_asked_instead(): void
    {
        [$one, $two] = [$this->paidModel(), $this->paidModel('provider-two')];
        $this->budgetFor($this->ours, ['month_money' => '1', 'paid_sources' => ['provider-one']]);

        $this->askedModel($this->ours, $one, 900_000);
        $this->assertRefused(fn () => $this->askedModel($this->ours, $one, 200_000));
        $this->assertRefused(fn () => $this->askedModel($this->ours, $two, 1_000), BudgetKeeper::NOTHING_ALLOWS_FOR_IT);
        $this->assertFalse($this->research($this->ours)->mayPay(RunAllowance::PAID_SEARCH));
    }

    #[Test]
    public function tokens_the_run_and_the_day_are_bounds_of_their_own(): void
    {
        CarbonImmutable::setTestNow('2027-01-10 09:00:00');
        $model = $this->paidModel();
        $this->budgetFor($this->ours, ['month_money' => '100', 'day_money' => '1', 'run_money' => '0.50', 'paid_sources' => ['provider-one'], 'limits' => [Unit::TOKENS => [Unit::MONTH => 1_200_000]]]);

        $this->assertRefused(fn () => $this->askedModel($this->ours, $model, 600_000));
        $this->askedModel($this->ours, $model, 400_000);
        $this->assertRefused(fn () => $this->askedModel($this->ours, $model, 200_000));
        $this->askedModel($this->ours, $model, 400_000, 'run-2');
        $this->assertRefused(fn () => $this->askedModel($this->ours, $model, 300_000, 'run-3'));

        // The next day has a dollar of its own, and what is left of the month is a hundred thousand tokens after this.
        AiSpend::query()->update(['state' => AiSpend::SETTLED]);
        CarbonImmutable::setTestNow('2027-01-11 09:00:00');
        $this->askedModel($this->ours, $model, 300_000, 'run-4');
        $this->assertRefused(fn () => $this->askedModel($this->ours, $model, 150_000, 'run-5'));
    }

    #[Test]
    public function when_it_is_used_up_the_research_does_what_was_approved(): void
    {
        foreach ([ResearchBudget::PAUSE => [true, ResearchPause::USED_UP], ResearchBudget::ASK => [true, ResearchPause::ASKS], ResearchBudget::QUEUE => [true, null], ResearchBudget::GO_ON_FREE => [false, null]] as $then => [$isOver, $cause]) {
            $company = [ResearchBudget::PAUSE => $this->ours, ResearchBudget::ASK => $this->twoBooks, ResearchBudget::QUEUE => $this->ownBooks, ResearchBudget::GO_ON_FREE => $this->theirs][$then];
            $this->budgetFor($company, ['month_money' => '0.01', 'when_used_up' => $then]);
            $run = $this->research($company);
            $this->assertTrue($run->take(Allowance::MONEY, self::CENT));
            $this->assertFalse($run->take(Allowance::MONEY, self::CENT));

            $this->assertSame([$then, $isOver], [$run->usedUp()?->then, $run->isOver()]);
            $this->assertSame(! $isOver, $run->take(Allowance::PAGES, 1));
            $this->assertSame($cause, $this->unattended($company, static fn () => ResearchPause::query()->whereNull('resumed_at')->first()?->cause));
            $this->assertSame($cause === null, $this->research($company, 'next')->take(Allowance::PAGES, 1));
        }

        // A budget with more in it lets go what the old one had stopped.
        $this->budgetFor($this->ours, ['month_money' => '1']);
        $this->assertTrue($this->research($this->ours, 'after')->take(Allowance::MONEY, self::CENT));
    }

    #[Test]
    public function while_research_is_paused_nobody_pays_for_it_and_work_over_own_records_goes_on(): void
    {
        $model = $this->paidModel();
        $this->budgetFor($this->ours, ['paid_sources' => ['provider-one', RunAllowance::PAID_SEARCH]]);
        $this->readingAs($this->owner, fn () => app(ResearchPauses::class)->everywhereIs(ResearchPause::RESEARCH, $this->owner, 'A look at what it costs'));

        $this->assertFalse($this->research($this->ours)->take(Allowance::MONEY, self::CENT));
        $this->assertRefused(fn () => $this->askedModel($this->ours, $model), BudgetKeeper::RESEARCH_IS_PAUSED);
        $this->askedModel($this->ours, $model, module: ResearchModule::OFFICER);
        $this->assertSame(1, AiSpend::query()->count());
    }

    private function askedModel(LegalEntity $company, AiModel $model, int $tokens = 1_000, string $run = 'run-1', string $module = ResearchModule::MARKETS): mixed
    {
        return app(BudgetKeeper::class)->reserve($model->load('provider'), $this->owner, $tokens, 0, 'research', for: Errand::for($company, $module, $run));
    }

    /** @param  array{en: string, ar: string}|null  $said */
    private function assertRefused(\Closure $call, ?array $said = null): void
    {
        try {
            $call();
        } catch (AiGatewayException $e) {
            $said === null ? $this->addToAssertionCount(1) : $this->assertSame($said, $e->describe());

            return;
        }

        $this->fail('It was paid.');
    }

    private function spent(LegalEntity $company): string
    {
        return bcadd((string) (AiSpend::query()->where('legal_entity_id', $company->id)->where('state', '<>', AiSpend::RELEASED)->selectRaw('sum('.AiSpend::CHARGE.') as all_of_it')->value('all_of_it') ?? '0'), '0', 6);
    }
}
