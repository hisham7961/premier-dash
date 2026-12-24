<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Guard;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Budgeting\BudgetScope;
use App\Domain\Money\Money;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Contracts\TowerCard;
use App\Domain\Strategy\Guard\IncidentDesk;
use App\Domain\Strategy\Guard\OtherParts;
use App\Domain\Strategy\Guard\WhatTheGuardiansTell;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Models\Budget;
use App\Models\Notification;
use App\Models\StrategyForecast;
use App\Models\StrategyGuardRun;
use App\Models\StrategyIncident;
use App\Models\StrategyRemedy;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\GuardedCompany;
use Tests\TestCase;

/** What a look could not ask, compare or read: it says so, and nothing is concluded from it. */
final class WhatWasNotAnsweredTest extends TestCase
{
    use GuardedCompany;
    use RefreshDatabase;

    #[Test]
    public function a_look_that_breaks_off_closes_nothing_and_goes_on_where_it_stopped(): void
    {
        $this->guardFrom();
        $this->salesThatFall();
        $this->look();
        $this->laterBy(1);
        $breaks = true;
        StrategyGuardRun::updated(static function (StrategyGuardRun $run) use (&$breaks): void {
            if ($breaks && $run->guardian === 'revenue' && $run->checks !== []) {
                $breaks = false;

                throw new RuntimeException('The machine went away.');
            }
        });

        $turn = $this->look();
        $this->assertSame([], $this->checks('revenue'), 'What was found is not kept, so nothing counts as asked.');
        $this->assertStringContainsString('turn.broke', json_encode($turn->came_to, JSON_THROW_ON_ERROR));
        $this->assertNotSame([], $this->checks('customer'), 'The others look all the same.');

        $this->travel(16)->minutes();
        $this->look();
        $this->assertSame('found', $this->checks('revenue')['slowing_sales']);
        $this->assertSame([StrategyIncident::OPEN, 2], [$this->incident('sales_fall')->state, $this->incident('sales_fall')->seen_times]);
    }

    #[Test]
    public function news_stands_on_an_incident_until_somebody_was_told(): void
    {
        $this->guardFrom();
        $this->salesThatFall();
        $this->look();
        $people = $this->told('sales_fall');
        // The turn ended after the look and before anybody was told.
        Notification::query()->delete();
        $this->unattended($this->ours, static fn () => StrategyIncident::query()->where('cause', 'sales_fall')->update(['news' => 'new', 'told_at' => null, 'told_severity' => null]));

        $this->laterBy(1);
        $this->look();
        $this->assertGreaterThan(0, $people);
        $this->assertSame($people, $this->told('sales_fall'));
        $this->assertNotNull($this->incident('sales_fall')->told_at);

        $this->laterBy(1);
        $this->look();
        $this->assertSame($people, $this->told('sales_fall'), 'It is told once.');
    }

    #[Test]
    public function an_urgent_incident_nobody_could_be_told_of_is_told_to_whoever_runs_the_center(): void
    {
        $this->guardFrom();
        $this->salesThatFall();
        $this->look();
        Notification::query()->delete();
        $this->unattended($this->ours, static fn () => StrategyIncident::query()->where('cause', 'sales_fall')->update(['severity' => 'high', 'news' => null, 'told_at' => null]));

        $this->laterBy(4);
        $this->follow();
        $this->assertNotNull($this->incident('sales_fall')->escalated_at);
        $this->assertGreaterThan(0, $this->told('sales_fall'));
    }

    #[Test]
    public function one_part_that_breaks_is_no_silence_and_keeps_no_other_from_being_heard(): void
    {
        $this->guardFrom();
        $this->salesThatFall();
        $says = self::speaks(3);
        $breaks = new class implements SpeaksInABrief
        {
            public function part(BriefAsk $ask): ?BriefPart
            {
                throw new RuntimeException('It cannot say.');
            }
        };
        $this->app->bind(OtherParts::class, static fn (): OtherParts => new OtherParts([$breaks, $says]));
        $this->look();
        $this->assertSame('failed', $this->checks('market')['told_by_another_part']);
        $this->assertNotNull($this->incident('told_from_outside'));
        $this->assertGreaterThan(0, $this->told('sales_fall'));

        $this->app->bind(OtherParts::class, static fn (): OtherParts => new OtherParts([$breaks]));
        $this->laterBy(7);
        $this->look();
        $this->assertSame(StrategyIncident::OPEN, $this->incident('told_from_outside')->state, 'What could not be asked for is not over.');
    }

    #[Test]
    public function a_result_waits_until_the_days_it_is_measured_over_were_read(): void
    {
        $this->guardFrom();
        $this->salesThatFall();
        $this->look();
        $way = $this->unattended($this->ours, static fn (): StrategyRemedy => StrategyRemedy::query()->where('way', 'call_who_buys_less')->firstOrFail());
        $go = fn (string $act, array $with) => $this->callAs($this->insider, 'POST', $this->guardAt("/remedies/{$way->id}/{$act}"), $with);
        $go('choose', ['because' => 'They know why', 'holder_id' => $this->insider->id])->assertOk();
        $go('done', ['on' => '2026-07-05', 'note' => 'All called'])->assertOk();
        $forecast = $this->unattended($this->ours, fn (): StrategyForecast => StrategyForecast::query()->create([
            'legal_entity_id' => $this->ours->id, 'guardian_id' => $this->guardian('revenue')->id, 'metric' => 'revenue', 'days_from' => '2026-07-02', 'days_to' => '2026-07-31', 'made_on' => '2026-07-01',
            'expected' => Metric::ok(Money::of('700', 'KWD'))->toKept(), 'method' => 'by hand', 'observations' => 6, 'folds' => 3,
        ]));
        $again = fn (string $what) => $this->unattended($this->ours, static fn () => ['way' => $way, 'forecast' => $forecast][$what]->fresh());

        // The books were last read on the 8th, and it is the 5th of August.
        $this->laterBy(3);
        $this->laterBy(28, readAgain: false);
        $this->follow();
        $this->assertSame(['done', 'waiting'], [$again('way')->state, $again('forecast')->state]);
        $this->assertSame('2026-08-04', $again('way')->waits['with']['day']);
        $this->assertSame('2026-07-31', $again('forecast')->waits['with']['day']);
        $this->callAs($this->insider, 'GET', $this->guardAt('/remedies'))->assertJsonPath('data.0.waits_for.key', 'strategy_guard.waits_for');

        // 600 of the 700 in the thirty days up to the 4th of July and 1400 in the thirty days after the 5th.
        $this->sold('2026-07-20', '1400.000');
        $this->laterBy(1);
        $this->follow();
        $this->assertSame(['measured', null, '1400.000000'], [$again('way')->state, $again('way')->waits, $again('way')->after['value']['money']]);
        $this->assertSame(['checked', '50.0'], [$again('forecast')->state, substr((string) $again('forecast')->off_percent, 0, 4)]);
    }

    #[Test]
    public function books_that_are_not_read_any_more_leave_a_result_not_known(): void
    {
        $this->guardFrom();
        $this->salesThatFall();
        $this->look();
        $way = $this->unattended($this->ours, static fn (): StrategyRemedy => StrategyRemedy::query()->where('way', 'call_who_buys_less')->firstOrFail());
        $this->callAs($this->insider, 'POST', $this->guardAt("/remedies/{$way->id}/choose"), ['because' => 'They know why'])->assertOk();
        $this->callAs($this->insider, 'POST', $this->guardAt("/remedies/{$way->id}/done"), ['on' => '2026-07-05', 'note' => 'All called'])->assertOk();

        $this->laterBy(95, readAgain: false);
        $this->follow();
        $this->assertSame(['measured', 'unknown'], $this->unattended($this->ours, static fn (): array => [$way->fresh()->state, $way->fresh()->outcome]));
    }

    #[Test]
    public function what_cannot_be_compared_any_more_is_not_over(): void
    {
        $this->guardFrom();
        [$big, $steady] = [$this->mirror('ours')->partner('Lantern Traders'), $this->mirror('ours')->partner('Harbour Goods')];

        foreach (['2026-05-10', '2026-05-20', '2026-05-30'] as $day) {
            $this->sold($day, '300.000', $big);
        }

        foreach (['2026-05-12', '2026-05-22', '2026-06-12', '2026-06-22', '2026-07-01'] as $day) {
            $this->sold($day, '200.000', $steady);
        }

        $this->sold('2026-06-20', '100.000', $big);
        $this->look();
        $this->assertSame(StrategyIncident::OPEN, $this->incident('customer_buys_less')->state);

        // One order in a currency without a rate, and what the customer bought is not known any more.
        $order = $this->mirror('ours')->order('S/usd', '2026-07-05', [['subtotal' => '50.000']], ['partner' => $big, 'currency_code' => 'USD']);
        DB::table('sales_order_items')->where('sales_order_id', $order->id)->update(['currency_code' => 'USD']);
        $this->laterBy(1);
        $this->look();
        $this->assertSame('unavailable', $this->checks('customer')['important_customers_buy_less']);
        $this->assertSame(StrategyIncident::OPEN, $this->incident('customer_buys_less')->state);
    }

    #[Test]
    public function an_incident_of_one_book_is_over_only_where_that_book_was_answered_for(): void
    {
        $this->guardFrom();

        foreach (['gulf', 'riyadh'] as $book) {
            $this->salesThatFall($book);

            foreach (['2026-03' => '60', '2026-04' => '62', '2026-05' => '64', '2026-06' => '66'] as $month => $cost) {
                DB::table('sales_order_items')->where('company_id', $this->books[$book]->id)->whereRaw("to_char(order_date, 'YYYY-MM') = ?", [$month])->update(['purchase_price' => $cost]);
            }
        }

        $states = fn (): array => $this->unattended($this->twoBooks, static fn (): array => StrategyIncident::query()->where('cause', 'margin_erodes')->pluck('state', 'book_id')->all());
        $this->look($this->twoBooks);
        $this->assertEqualsCanonicalizing([$this->books['gulf']->id => 'open', $this->books['riyadh']->id => 'open'], $states());

        // What was sold in one of them has no cost any more. The other goes on as it did.
        DB::table('sales_order_items')->where('company_id', $this->books['riyadh']->id)->where('order_date', '>=', '2026-06-01')->update(['purchase_price' => null]);
        $this->laterBy(7, 'gulf');
        $this->mirror('riyadh')->readEverything();
        $this->look($this->twoBooks);
        $this->assertSame('open', $states()[$this->books['riyadh']->id]);
    }

    #[Test]
    public function a_budget_is_measured_only_against_books_that_were_read(): void
    {
        $this->guardFrom();
        $this->salesThatFall();
        Budget::query()->create([
            'company_id' => $this->books['ours']->id, 'measure' => 'revenue', 'scope' => BudgetScope::COMPANY, 'member_key' => (string) $this->books['ours']->id,
            'period_type' => 'month', 'period_start' => '2026-07-01', 'period_end' => '2026-07-31', 'amount' => '700.000', 'currency_code' => 'KWD',
        ]);
        $this->laterBy(21, readAgain: false);
        $this->look();
        $this->assertSame('held', $this->checks('profit')['budget_variance']);
        $this->assertNull($this->incident('off_budget'));

        // Read again: 70 of 700 by the 26th.
        $this->sold('2026-07-10', '70.000');
        $this->laterBy(7);
        $this->look();
        $this->assertStringContainsString('10.0%', $this->incident('off_budget')->titled['en']);
    }

    #[Test]
    public function wages_paid_at_the_end_of_each_month_are_no_rise_in_costs(): void
    {
        // Income of 50 and costs of 10 each day, and wages of 600 on the last day of each month. The last thirty days hold two of them.
        $this->guardFrom('2026-03-01 08:00:00');
        $this->wages(600, daily: '10.000');
        $this->look();
        $this->assertSame(['nothing', 'nothing'], [$this->checks('profit')['costs_outgrow_revenue'], $this->checks('profit')['unusual_expense']]);
        $this->assertNull($this->incident('costs_outgrow_revenue'));
    }

    #[Test]
    public function wages_that_grew_are_told_by_the_month(): void
    {
        $this->guardFrom('2026-03-01 08:00:00');
        $this->wages(600, ['2026-02' => 900]);
        $this->look();
        $one = $this->incident('costs_outgrow_revenue');
        $this->assertStringContainsString('50.0%', $one->titled['en']);
        // 28 days of 50 against 31 of them.
        $this->assertStringContainsString('-9.7%', $one->titled['en']);
        $this->assertStringContainsString('2026-02-01', $one->told['en']);
    }

    #[Test]
    public function that_a_question_found_something_is_told_only_to_who_may_see_its_figures(): void
    {
        $this->guardFrom();
        $this->salesThatFall();
        $this->look();
        $blind = $this->letInto($this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]), $this->ours);
        $run = $this->unattended($this->ours, static fn (): StrategyGuardRun => StrategyGuardRun::query()->where('guardian', 'revenue')->firstOrFail());
        $of = fn ($reader): array => collect($this->callAs($reader, 'GET', $this->guardAt('/runs/'.$run->id))->assertOk()->json('data.checks'))->firstWhere('question', 'slowing_sales');

        $this->assertSame(['found', 1], [$of($this->insider)['state'], $of($this->insider)['count']]);
        $this->assertSame(['withheld', null, null], [$of($blind)['state'], $of($blind)['count'], $of($blind)['why']]);

        foreach ([$this->guardAt('/runs/'.$run->id), $this->guardAt('/guardians/revenue'), $this->guardAt()] as $at) {
            $told = $this->callAs($blind, 'GET', $at)->assertOk()->json('data');
            $counts = $told['counts'] ?? $told['last_run']['counts'] ?? collect($told['guardians'])->firstWhere('key', 'revenue')['last_run']['counts'];
            $this->assertArrayNotHasKey('found', $counts);
            $this->assertArrayNotHasKey('incidents', $counts);
            $this->assertGreaterThan(0, $counts['withheld']);
        }
    }

    #[Test]
    public function what_was_put_off_is_said_beside_nothing_open_and_is_not_green(): void
    {
        $this->guardFrom();
        $this->salesThatFall();
        $this->look();
        $this->unattended($this->ours, static fn () => StrategyIncident::query()->where('cause', '!=', 'sales_fall')->update(['state' => 'closed']));
        $this->unattended($this->ours, static fn () => StrategyIncident::query()->where('cause', 'sales_fall')->update(['severity' => 'critical']));
        $this->assertSame(TowerCard::ACT, $this->card()->state);

        $this->readingAs($this->insider, fn (): array => app(IncidentDesk::class)->snooze($this->incident('sales_fall'), $this->insider, CarbonImmutable::parse('2026-07-20'), null));
        $this->assertSame([TowerCard::WATCH, 'strategy_guard.tower.put_off'], [$this->card()->state, $this->card()->said->key]);
        $this->callAs($this->insider, 'GET', $this->guardAt())->assertJsonPath('data.open', [])->assertJsonPath('data.put_off', ['critical' => 1]);

        // Nothing is open or put off, and a question was set aside: that is not known, and not good.
        $this->unattended($this->ours, static function (): void {
            StrategyIncident::query()->update(['state' => 'closed']);
            StrategyGuardRun::query()->where('guardian', 'revenue')->update(['counts' => ['nothing' => 8, 'set_aside' => 1]]);
        });
        $this->assertSame([TowerCard::UNKNOWN, 'strategy_guard.tower.held'], [$this->card()->state, $this->card()->said->key]);
    }

    private function card(): TowerCard
    {
        return $this->readingAs($this->insider, fn (): TowerCard => app(WhatTheGuardiansTell::class)->cards(
            new TowerAsk(app(CompanyKnowledge::class)->of($this->ours), $this->insider, DateRange::of('2026-06-01', '2026-06-30')),
        )[0]);
    }

    private function told(string $cause): int
    {
        return Notification::query()->where('type', NotificationTypes::STRATEGY_INCIDENT)->where('deep_link', 'like', '%/incidents/'.$this->incident($cause)->id.'%')->count();
    }

    /** @param  array<string, int>  $but */
    private function wages(int $each, array $but = [], ?string $daily = null): void
    {
        $books = $this->mirror('ours');
        [$bank, $income, $costs] = [$books->account('asset_cash', 'Bank'), $books->account('income', 'Sales'), $books->account('expense', 'Wages')];

        for ($day = CarbonImmutable::parse('2025-10-01'); $day->lessThan('2026-03-01'); $day = $day->addDay()) {
            $books->entry('I/'.$day->toDateString(), $day->toDateString(), [[$bank, '50.000', '0'], [$income, '0', '50.000']]);

            if ($daily !== null) {
                $books->entry('D/'.$day->toDateString(), $day->toDateString(), [[$costs, $daily, '0'], [$bank, '0', $daily]]);
            }

            if ($day->isLastOfMonth()) {
                $paid = ($but[$day->format('Y-m')] ?? $each).'.000';
                $books->entry('W/'.$day->toDateString(), $day->toDateString(), [[$costs, $paid, '0'], [$bank, '0', $paid]]);
            }
        }
    }

    private static function speaks(int $many): SpeaksInABrief
    {
        return new class($many) implements SpeaksInABrief
        {
            public function __construct(private readonly int $many) {}

            public function part(BriefAsk $ask): ?BriefPart
            {
                return BriefPart::of('presence', Said::of('strategy_guard.brief'), [new BriefFact(
                    Said::of('strategy_guard.tower.open', ['count' => (string) $this->many, 'worst' => 'high']), 'high', '2026-07-01', link: '/strategy/presence',
                )]);
            }
        };
    }
}
