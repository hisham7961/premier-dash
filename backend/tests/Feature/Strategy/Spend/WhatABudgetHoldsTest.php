<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Spend;

use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Ai\Budget\Reservation;
use App\Domain\Ai\Gateway\AiGatewayException;
use App\Domain\Ai\Gateway\Charged;
use App\Domain\Research\Allowance;
use App\Domain\Research\Limits\Errand;
use App\Domain\Research\Limits\PaysForResearch;
use App\Domain\Research\Limits\ResearchBudgets;
use App\Domain\Research\Limits\ResearchModule;
use App\Domain\Research\Limits\ResearchPauses;
use App\Domain\Research\Limits\RunAllowance;
use App\Domain\Research\Limits\Unit;
use App\Domain\Research\Limits\UsedUp;
use App\Models\AiBudget;
use App\Models\AiModel;
use App\Models\AiSpend;
use App\Models\ResearchBudget;
use App\Models\ResearchCeiling;
use App\Models\ResearchPause;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SpendsOnResearch;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** Which work a budget holds, from when to when, and what follows for that work and no other once it is used up. */
final class WhatABudgetHoldsTest extends TestCase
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

    /** @return iterable<string, array{0: string, 1: string}> */
    public static function windows(): iterable
    {
        yield 'a month of the company' => ['company', AiBudget::MONTHLY];
        yield 'a day of the company' => ['company', AiBudget::DAILY];
        yield 'a month of several companies' => ['ceiling', AiBudget::MONTHLY];
        yield 'a month of the installation' => ['installation', AiBudget::MONTHLY];
        yield 'a day of the installation' => ['installation', AiBudget::DAILY];
        yield 'a day of one person' => ['person', AiBudget::DAILY];
    }

    /** It is 00:10 on the first of February in Kuwait, and in UTC still ten past nine at night on the last of January. */
    #[Test]
    #[DataProvider('windows')]
    public function a_limit_holds_from_the_first_minute_of_the_day_and_the_month_of_the_company(string $whose, string $period): void
    {
        CarbonImmutable::setTestNow('2027-01-31 20:50:00');
        $model = $this->paidModel();
        $this->budgetFor($this->ours, ['paid_sources' => ['provider-one'], 'month_money' => $whose === 'company' ? '1' : '50', 'day_money' => $whose === 'company' && $period === AiBudget::DAILY ? '1' : null]);

        match ($whose) {
            'ceiling' => $this->ceilingOver('1'),
            'installation' => AiBudget::query()->create(['scope' => AiBudget::GLOBAL, 'period' => $period, 'limit_usd' => '1']),
            'person' => AiBudget::query()->create(['scope' => AiBudget::PER_USER, 'user_id' => $this->owner->id, 'period' => $period, 'limit_usd' => '1']),
            default => null,
        };

        $asked = fn (string $at, int $tokens): bool => $this->isHeldAt($at, $model, $tokens, $whose === 'person');
        $this->assertTrue($asked('2027-01-31 20:55:00', 1_000_000), 'the last minutes of January');
        $this->assertSame([true, false, false], [$asked('2027-01-31 21:10:00', 600_000), $asked('2027-01-31 22:30:00', 600_000), $asked('2027-02-01 00:30:00', 600_000)]);
        $this->assertTrue($asked('2027-02-01 00:40:00', 400_000), 'what is left of the first dollar');
    }

    #[Test]
    public function the_next_call_of_a_question_is_held_only_while_its_budget_holds_and_nothing_stands_still(): void
    {
        $model = $this->paidModel();
        $budget = $this->budgetFor($this->ours, ['paid_sources' => ['provider-one'], 'month_money' => '10']);
        $begun = $this->asked($model, 10_000);
        app(BudgetKeeper::class)->answered($begun, new Charged('0.01', 10_000, 0, 'call-1'));

        $this->readingAs($this->owner, fn () => app(ResearchPauses::class)->companyIs($this->ours, ResearchPause::RESEARCH, $this->owner, 'A look at it'));
        $this->assertSame(BudgetKeeper::RESEARCH_IS_PAUSED, $this->refusal(fn () => app(BudgetKeeper::class)->hold($begun, $model, $this->owner, 10_000, 0))->describe());

        $this->readingAs($this->owner, function () use ($budget): void {
            app(ResearchPauses::class)->companyIs($this->ours, null, $this->owner);
            app(ResearchBudgets::class)->end($budget, $this->owner);
        });
        $this->assertSame(BudgetKeeper::NOTHING_ALLOWS_FOR_IT, $this->refusal(fn () => app(BudgetKeeper::class)->hold($begun, $model, $this->owner, 10_000, 0))->describe());
        $this->assertSame('0.010000', (string) $begun->row->refresh()->estimated_cost, 'what was answered before stays paid');
    }

    #[Test]
    public function a_model_takes_over_no_search_of_research_that_stands_still_by_then(): void
    {
        $model = $this->paidModel();
        $this->budgetFor($this->ours, ['paid_sources' => ['provider-one', RunAllowance::PAID_SEARCH]]);
        $run = $this->research($this->ours);
        $this->assertTrue($run->take(Allowance::MONEY, self::CENT));
        $this->readingAs($this->owner, fn () => app(ResearchPauses::class)->everywhereIs(ResearchPause::RESEARCH, $this->owner, 'A look at it'));

        $this->assertSame(BudgetKeeper::RESEARCH_IS_PAUSED, $this->refusal(fn () => app(BudgetKeeper::class)->takeOver((int) $run->receipt(), $model->load('provider'), 1_000, 0))->describe());
    }

    #[Test]
    public function the_narrowest_budget_says_what_is_paid_also_where_it_holds_no_money(): void
    {
        $model = $this->paidModel();
        $this->budgetFor($this->ours, ['paid_sources' => ['provider-one', RunAllowance::PAID_SEARCH]]);
        $this->budgetFor($this->ours, ['module' => ResearchModule::LAW, 'month_money' => null, 'paid_sources' => [], 'limits' => [Allowance::PAGES => [Unit::MONTH => 5]]]);

        $law = $this->research($this->ours, 'law', ResearchModule::LAW);
        $this->assertSame([false, false, true], [$law->mayPay(RunAllowance::PAID_SEARCH), $law->take(Allowance::MONEY, self::CENT), $law->take(Allowance::PAGES, 5)]);
        $this->assertSame(BudgetKeeper::NOTHING_ALLOWS_FOR_IT, $this->refusal(fn () => $this->asked($model, 1_000, ResearchModule::LAW))->describe());
        $this->assertTrue($this->research($this->ours, 'markets')->take(Allowance::MONEY, self::CENT));
    }

    #[Test]
    public function a_watchlist_that_is_used_up_stops_itself_and_no_other_work(): void
    {
        [$first, $second, $third] = array_map(fn (string $name): int => (int) $this->aWatchlist($this->ours, $name)->id, ['Shops', 'Pharmacies', 'Brands']);

        foreach ([$first, $second] as $list) {
            $this->budgetFor($this->ours, ['module' => ResearchModule::WATCHLISTS, 'watchlist_id' => $list, 'month_money' => '0.01', 'when_used_up' => ResearchBudget::PAUSE]);
            $run = $this->research($this->ours, 'list '.$list, ResearchModule::WATCHLISTS, $list);
            $this->assertSame([true, false, true], [$run->take(Allowance::MONEY, self::CENT), $run->take(Allowance::MONEY, self::CENT), $run->isOver()]);
        }

        $reads = fn (string $module, ?int $list): bool => $this->research($this->ours, 'after '.$module.$list, $module, $list)->take(Allowance::PAGES, 1);
        $this->assertSame([false, false, true, true], [$reads(ResearchModule::WATCHLISTS, $first), $reads(ResearchModule::WATCHLISTS, $second), $reads(ResearchModule::WATCHLISTS, $third), $reads(ResearchModule::LAW, null)]);

        // More for the one lets that one go on, and the other waits for its own answer.
        $this->budgetFor($this->ours, ['module' => ResearchModule::WATCHLISTS, 'watchlist_id' => $first, 'month_money' => '1', 'when_used_up' => ResearchBudget::PAUSE]);
        $this->assertSame([true, false], [$reads(ResearchModule::WATCHLISTS, $first), $reads(ResearchModule::WATCHLISTS, $second)]);
    }

    #[Test]
    public function a_paid_source_that_is_used_up_stops_itself_while_the_others_and_free_reading_go_on(): void
    {
        [$one, $two] = [$this->paidModel(), $this->paidModel('provider-two')];
        $this->budgetFor($this->ours, ['paid_sources' => ['provider-one', 'provider-two', RunAllowance::PAID_SEARCH]]);
        $this->budgetFor($this->ours, ['provider' => 'provider-two', 'month_money' => '0.01', 'paid_sources' => ['provider-two'], 'when_used_up' => ResearchBudget::ASK]);
        $this->budgetFor($this->ours, ['provider' => RunAllowance::PAID_SEARCH, 'month_money' => '0.01', 'when_used_up' => ResearchBudget::PAUSE]);

        $this->asked($two, 10_000);
        $this->refusal(fn () => $this->asked($two, 10_000));
        $run = $this->research($this->ours);
        $this->assertSame([true, false], [$run->take(Allowance::MONEY, self::CENT), $run->take(Allowance::MONEY, self::CENT)]);
        $this->assertSame([false, true], [$run->isOver(), $run->take(Allowance::PAGES, 1)]);

        $next = $this->research($this->ours, 'next');
        $this->assertSame([false, UsedUp::PAUSED, false, true], [$next->take(Allowance::MONEY, self::CENT), $next->why(), $next->isOver(), $next->take(Allowance::SEARCHES, 1)]);
        $this->assertSame(AiSpend::RESERVED, $this->asked($one, 100_000)->row->state);
        $this->assertSame(['provider-two', RunAllowance::PAID_SEARCH], $this->unattended($this->ours, static fn (): array => ResearchPause::query()->whereNull('resumed_at')->orderBy('id')->pluck('provider')->all()));
    }

    /** @return iterable<string, array{0: string, 1: string|null}> */
    public static function whatFollows(): iterable
    {
        yield 'stop' => [ResearchBudget::PAUSE, ResearchPause::USED_UP];
        yield 'stop and ask' => [ResearchBudget::ASK, ResearchPause::ASKS];
        yield 'the next day' => [ResearchBudget::QUEUE, null];
        yield 'free sources' => [ResearchBudget::GO_ON_FREE, null];
    }

    #[Test]
    #[DataProvider('whatFollows')]
    public function where_a_model_uses_the_budget_up_what_was_approved_follows_as_after_a_search(string $then, ?string $cause): void
    {
        CarbonImmutable::setTestNow('2027-01-10 09:00:00');
        $model = $this->paidModel();
        $this->budgetFor($this->ours, ['month_money' => '1', 'paid_sources' => ['provider-one'], 'when_used_up' => $then]);

        // More than all of it would be is no budget that is used up.
        $this->assertNull($this->refusal(fn () => $this->asked($model, 1_100_000))->usedUp);
        $this->asked($model, 1_000_000);
        // Work over own records is refused the money and stops nobody else.
        $this->refusal(fn () => $this->asked($model, 10_000, ResearchModule::PLANNING));
        $this->assertTrue($this->research($this->ours, 'before')->take(Allowance::PAGES, 1));

        $said = $this->refusal(fn () => $this->asked($model, 10_000))->usedUp;
        $this->assertSame([$then, '2027-01-31T21:00:00+00:00'], [$said?->then, $said?->again?->utc()->toIso8601String()]);
        $this->assertSame($cause, $this->unattended($this->ours, static fn () => ResearchPause::query()->whereNull('resumed_at')->first()?->cause));
        $this->assertSame($cause === null, $this->research($this->ours, 'after')->take(Allowance::PAGES, 1));
    }

    #[Test]
    public function a_budget_for_one_provider_binds_the_calls_to_that_one_alone(): void
    {
        [$one, $two] = [$this->paidModel(), $this->paidModel('provider-two')];
        $this->budgetFor($this->ours, ['paid_sources' => ['provider-one', 'provider-two']]);
        $this->budgetFor($this->ours, ['provider' => 'provider-two', 'month_money' => '0.01', 'paid_sources' => ['provider-two']]);
        $this->asked($two, 10_000);

        $begun = $this->asked($one, 10_000);
        app(BudgetKeeper::class)->answered($begun, new Charged('0.01', 10_000, 0, 'call-1'));
        app(BudgetKeeper::class)->hold($begun, $one, $this->owner, 40_000, 0);
        $this->assertSame('0.050000', (string) $begun->row->refresh()->estimated_cost);
        $this->refusal(fn () => $this->asked($two, 10_000));
    }

    #[Test]
    public function research_of_a_company_and_the_assistant_of_who_approved_it_have_each_their_own_money(): void
    {
        $model = $this->paidModel()->load('provider');
        AiBudget::query()->create(['scope' => AiBudget::PER_USER, 'user_id' => $this->owner->id, 'period' => AiBudget::MONTHLY, 'limit_usd' => '0.02']);
        $this->budgetFor($this->ours);

        $this->assertSame([true, true], [$this->research($this->ours, 'one')->take(Allowance::MONEY, 2 * self::CENT), $this->research($this->ours, 'two')->take(Allowance::MONEY, 2 * self::CENT)]);
        app(BudgetKeeper::class)->reserve($model, $this->owner, 20_000, 0, 'chat');
        $this->refusal(fn () => app(BudgetKeeper::class)->reserve($model, $this->owner, 1_000, 0, 'chat'));

        // One over the whole installation binds both, and six cents are committed by now.
        AiBudget::query()->create(['scope' => AiBudget::GLOBAL, 'period' => AiBudget::MONTHLY, 'limit_usd' => '0.07']);
        $this->assertSame([false, true], [$this->research($this->ours, 'three')->take(Allowance::MONEY, 2 * self::CENT), $this->research($this->ours, 'four')->take(Allowance::MONEY, self::CENT)]);
    }

    #[Test]
    public function free_reading_goes_on_once_the_budget_that_stopped_it_was_ended_or_its_last_day_has_passed(): void
    {
        CarbonImmutable::setTestNow('2027-01-10 09:00:00');
        $onePage = ['month_money' => null, 'paid_sources' => [], 'limits' => [Allowance::PAGES => [Unit::MONTH => 1]], 'when_used_up' => ResearchBudget::PAUSE];
        $ended = $this->budgetFor($this->ours, $onePage);
        $this->budgetFor($this->twoBooks, [...$onePage, 'until' => '2027-01-11']);

        foreach ([$this->ours, $this->twoBooks] as $company) {
            $this->assertSame([true, false], [$this->research($company, 'one')->take(Allowance::PAGES, 1), $this->research($company, 'two')->take(Allowance::PAGES, 1)]);
            $this->assertFalse($this->research($company, 'three')->take(Allowance::SEARCHES, 1));
        }

        $this->readingAs($this->owner, fn () => app(ResearchBudgets::class)->end($ended, $this->owner));
        $this->assertTrue($this->research($this->ours, 'four')->take(Allowance::PAGES, 1));
        $this->assertFalse($this->research($this->twoBooks, 'four')->take(Allowance::PAGES, 1));

        CarbonImmutable::setTestNow('2027-01-11 21:30:00'); // Past midnight in Kuwait.
        $this->assertTrue($this->research($this->twoBooks, 'five')->take(Allowance::PAGES, 1));
    }

    #[Test]
    public function what_a_person_stopped_stays_stopped_when_a_budget_is_ended(): void
    {
        $budget = $this->budgetFor($this->ours);
        $this->readingAs($this->owner, function () use ($budget): void {
            app(ResearchPauses::class)->companyIs($this->ours, ResearchPause::RESEARCH, $this->owner, 'A look at it');
            app(ResearchBudgets::class)->end($budget, $this->owner);
        });

        $this->assertFalse($this->research($this->ours)->take(Allowance::PAGES, 1));
    }

    #[Test]
    public function work_nobody_waits_for_takes_and_pays_only_in_its_hours_whenever_it_began(): void
    {
        CarbonImmutable::setTestNow('2027-01-10 02:50:00'); // Ten to six in the morning in Kuwait.
        $model = $this->paidModel();
        $this->budgetFor($this->ours, ['paid_sources' => ['provider-one', RunAllowance::PAID_SEARCH], 'from_hour' => 2, 'until_hour' => 6]);
        [$reads, $pays] = [$this->research($this->ours, 'reads'), $this->research($this->ours, 'pays')];
        $begun = $this->asked($model, 1_000);
        $this->assertTrue($reads->take(Allowance::PAGES, 1));

        CarbonImmutable::setTestNow('2027-01-10 03:10:00');
        $this->assertTrue($reads->take(Allowance::BYTES, 500), 'what the last page weighed is counted');
        $this->assertSame([false, false], [$reads->take(Allowance::PAGES, 1), $pays->take(Allowance::MONEY, self::CENT)]);
        $this->assertSame([UsedUp::OUTSIDE_HOURS, ResearchBudget::QUEUE, true, '2027-01-10T23:00:00+00:00'], [$reads->why(), $reads->usedUp()?->then, $pays->isOver(), $pays->usedUp()?->again?->utc()->toIso8601String()]);
        $this->assertSame(BudgetKeeper::OUTSIDE_THE_HOURS, $this->refusal(fn () => $this->asked($model, 1_000, by: null))->describe());

        // A question that has begun may end, whoever asks is answered at any hour, and own records are not research.
        app(BudgetKeeper::class)->hold($begun, $model, $this->owner, 1_000, 0);
        $this->asked($model, 1_000, by: $this->owner);
        $this->asked($model, 1_000, ResearchModule::OFFICER);
        $this->assertSame(3, AiSpend::query()->count());
    }

    private function asked(AiModel $model, int $tokens, string $module = ResearchModule::MARKETS, ?User $by = null): Reservation
    {
        return app(BudgetKeeper::class)->reserve($model->load('provider'), $this->owner, $tokens, 0, 'research', for: Errand::for($this->ours, $module, 'run-1', askedBy: $by));
    }

    private function refusal(\Closure $call): AiGatewayException
    {
        try {
            $call();
        } catch (AiGatewayException $e) {
            return $e;
        }

        $this->fail('It was held.');
    }

    /** Asked and answered at once, at a dollar for a million tokens. */
    private function isHeldAt(string $at, AiModel $model, int $tokens, bool $isAssistant): bool
    {
        CarbonImmutable::setTestNow($at);

        try {
            $keeper = app(BudgetKeeper::class);
            $held = $isAssistant ? $keeper->reserve($model->load('provider'), $this->owner, $tokens, 0, 'chat') : $this->asked($model, $tokens);
            $keeper->settle($held, null, $tokens, 0);

            return true;
        } catch (AiGatewayException) {
            return false;
        }
    }

    private function ceilingOver(string $usd): void
    {
        $ceiling = ResearchCeiling::query()->create(['name' => 'All of them', 'reaches_all' => true, 'set_by' => $this->owner->id, 'month_usd' => $usd]);
        app(PaysForResearch::class)->keepUnder($ceiling);
    }
}
