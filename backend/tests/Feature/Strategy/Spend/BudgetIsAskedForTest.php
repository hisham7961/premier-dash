<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Spend;

use App\Domain\Access\Permissions as P;
use App\Domain\Research\Allowance;
use App\Domain\Research\Limits\Unit;
use App\Domain\Strategy\Approval\RequestsWaiting;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Domain\Strategy\Contracts\PutOff;
use App\Models\AiBudget;
use App\Models\CurrencyRate;
use App\Models\LegalEntity;
use App\Models\ResearchBudget;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SpendsOnResearch;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** Somebody asks for a budget, somebody else says yes to exactly that, and an owner may do both. */
final class BudgetIsAskedForTest extends TestCase
{
    use RefreshDatabase;
    use SpendsOnResearch;
    use StrategyWorld;

    private User $colleague;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy([P::STRATEGY_VIEW_SOURCES, P::STRATEGY_MANAGE_RESEARCH]);
        $this->colleague = $this->userWith([P::STRATEGY_VIEW, P::STRATEGY_VIEW_SOURCES, P::STRATEGY_MANAGE_RESEARCH], [$this->books['ours']->id]);
    }

    #[Test]
    public function what_was_asked_for_pays_from_the_moment_somebody_else_approves_it(): void
    {
        $ear = new class implements HearsOfAChange
        {
            public array $heard = [];

            public function changed(LegalEntity $company, Change $change): void
            {
                $this->heard[] = [(int) $company->id, $change->kind, $change->recordId];
            }
        };
        $this->app->instance('an ear', $ear);
        $this->app->tag(['an ear'], HearsOfAChange::class);

        $asked = $this->ask()->assertCreated()->json('data');
        $this->assertSame(['waiting', true, false], [$asked['state'], $asked['approval']['may_take_back'], $asked['approval']['may_answer']]);
        $this->assertFalse($this->research($this->ours)->take(Allowance::MONEY, 1000));

        $this->answer($asked)->assertStatus(422)->assertJsonPath('problems.0', 'asked_by_the_same');
        $this->answer($asked, $this->colleague, freshPassword: false)->assertForbidden();
        $this->answer(['approval' => ['digest' => str_repeat('0', 64)]] + $asked, $this->colleague)->assertStatus(422);
        $this->answer($asked, $this->colleague)->assertOk()->assertJsonPath('data.state', 'in_force')->assertJsonPath('data.left.value', '10.00');

        $this->assertTrue($this->research($this->ours, 'after')->take(Allowance::MONEY, 1000));
        $this->assertSame([[(int) $this->ours->id, Change::BUDGET, (int) $asked['id']]], $ear->heard);
    }

    #[Test]
    public function a_budget_that_waits_stands_among_what_waits_for_whoever_may_answer_it(): void
    {
        $asked = $this->ask()->assertCreated()->json('data');
        $waits = app(RequestsWaiting::class)->waiting($this->ours, $this->colleague, new PutOff);

        $this->assertCount(1, $waits);
        $this->assertSame((int) ResearchBudget::query()->findOrFail($asked['id'])->approval_id, $waits[0]->recordId);
    }

    #[Test]
    public function whoever_answers_reads_the_bounds_once_in_their_language_and_by_their_names(): void
    {
        $asked = $this->ask(['paid_sources' => ['search_service']])->assertCreated()->json('data');
        $request = (int) ResearchBudget::query()->findOrFail($asked['id'])->approval_id;
        $page = $this->callAs($this->colleague, 'GET', $this->at().'/requests/'.$request)->assertOk()
            ->assertJsonPath('data.title', 'Research budget: '.__('strategy_spend.all_research', [], 'en'))
            ->assertJsonPath('data.title_ar', 'ميزانية بحث: '.__('strategy_spend.all_research', [], 'ar'));
        $said = $page->json('data.asked');
        $lines = collect($said)->keyBy(static fn (array $line): string => $line['label']['en']);

        $bounds = $lines[__('legal_requests.label.assumptions', [], 'en')]['items'];
        $this->assertContains(['en' => 'Paid sources: Paid search service', 'ar' => 'المصادر المدفوعة: خدمة بحث مدفوعة'], array_map(static fn (array $one): array => ['en' => $one['en'], 'ar' => $one['ar']], $bounds));

        foreach ($bounds as $one) {
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $one['ar']);
            $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', $one['en']);
        }

        $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', $lines[__('legal_requests.label.about', [], 'en')]['text']['en']);
        $this->assertStringNotContainsString('search_service', (string) json_encode($said));
    }

    #[Test]
    public function an_owner_asks_and_approves_in_one_step_and_nobody_else_does(): void
    {
        $this->callAs($this->insider, 'POST', $this->at().'/budgets/now', $this->wish())->assertForbidden();
        $this->callAs($this->owner, 'POST', $this->at().'/budgets/now', $this->wish(), freshPassword: false)->assertForbidden();
        $this->assertSame(0, AiBudget::query()->count());

        $this->callAs($this->owner, 'POST', $this->at().'/budgets/now', $this->wish())->assertCreated()->assertJsonPath('data.state', 'in_force');
        $this->assertSame(1, AiBudget::query()->where('is_enabled', true)->count());
    }

    #[Test]
    public function a_new_one_takes_the_place_of_what_waits_and_once_approved_of_what_holds(): void
    {
        $first = $this->ask()->json('data');
        $second = $this->ask(['month_money' => '20'])->assertCreated()->json('data');
        $this->assertSame([1, 2, 'withdrawn'], [$first['version'], $second['version'], $this->state($first)]);
        $this->answer($first, $this->colleague)->assertStatus(422);
        $this->answer($second, $this->colleague)->assertOk();

        $third = $this->ask(['month_money' => '5'])->json('data');
        $this->assertSame('in_force', $this->state($second));
        $this->answer($third, $this->colleague)->assertOk();
        $this->assertSame('replaced', $this->state($second));
        $this->assertSame(['5.0000'], AiBudget::query()->where('is_enabled', true)->pluck('limit_usd')->map(static fn ($one): string => bcadd((string) $one, '0', 4))->all());
    }

    #[Test]
    public function one_that_is_refused_taken_back_or_ended_pays_for_nothing(): void
    {
        $asked = $this->ask()->json('data');
        $this->callAs($this->colleague, 'POST', $this->at().'/budgets/'.$asked['id'].'/refuse', ['digest' => $asked['approval']['digest'], 'note' => 'Too much'])->assertOk()->assertJsonPath('data.state', 'refused');

        $asked = $this->ask()->json('data');
        $this->callAs($this->insider, 'POST', $this->at().'/budgets/'.$asked['id'].'/withdraw')->assertOk()->assertJsonPath('data.state', 'withdrawn');
        $this->callAs($this->insider, 'POST', $this->at().'/budgets/'.$asked['id'].'/end')->assertStatus(422)->assertJsonPath('problems.0', 'not_in_force');

        $held = $this->budgetFor($this->ours);
        $this->assertTrue($this->research($this->ours)->take(Allowance::MONEY, 1000));
        $this->callAs($this->insider, 'POST', $this->at().'/budgets/'.$held->id.'/end')->assertOk()->assertJsonPath('data.state', 'ended');
        $this->assertFalse($this->research($this->ours, 'after')->take(Allowance::MONEY, 1000));
        $this->assertSame(0, AiBudget::query()->where('is_enabled', true)->count());
    }

    /** Providers charge in dollars. What a person typed stays as they typed it. */
    #[Test]
    public function money_in_another_currency_is_kept_as_it_was_said_and_bounds_in_dollars_at_the_rate_of_the_day(): void
    {
        $this->ask(['currency' => 'KWD', 'month_money' => '3.125'])->assertStatus(422)->assertJsonPath('problems.0', 'no_rate');
        // Three letters no country pays in are no currency, and there is nothing to look for a rate of.
        $this->ask(['currency' => 'ABC', 'month_money' => '3.125'])->assertJsonValidationErrors(['currency' => 'is not a currency any country pays in today']);

        CurrencyRate::query()->create([
            'odoo_connection_id' => $this->books['ours']->odoo_connection_id, 'odoo_id' => 9001, 'company_id' => $this->books['ours']->id,
            'currency_code' => 'USD', 'base_currency_code' => 'KWD', 'rate' => '3.2', 'inverse_rate' => '0.3125', 'source' => 'odoo', 'synced_at' => now(), 'rate_date' => now()->subDays(2)->toDateString(),
        ]);

        $asked = $this->ask(['currency' => 'KWD', 'month_money' => '3.125'])->assertCreated()->json('data');
        $this->assertSame(['KWD', '3.125', '10.00'], [$asked['currency'], $asked['month_money'], $asked['month_usd']]);
        $this->assertSame(now()->subDays(2)->toDateString(), $asked['rate_on'], 'the day the rate was published, and not the day of asking');
        $this->assertNotNull($asked['rate_on']);
    }

    #[Test]
    public function what_makes_no_sense_is_refused_with_the_reason(): void
    {
        $wrong = [
            'nothing_to_pay_for' => ['paid_sources' => []],
            'money_is_missing' => ['month_money' => null],
            'more_than_the_month' => ['day_money' => '11'],
            'until_is_past' => ['until' => '2020-01-01'],
        ];

        foreach ($wrong as $why => $with) {
            $refusal = $this->ask($with)->assertStatus(422);
            $this->assertSame($why, $refusal->json('problems.0'));
            $this->assertNotEmpty($refusal->json('details.0.ar'));
        }

        foreach ([['paid_sources' => ['nobody-known']], ['module' => 'x'], ['when_used_up' => 'other'], ['month_money' => '0'], ['from_hour' => 3]] as $with) {
            $this->ask($with)->assertStatus(422)->assertJsonMissingPath('problems');
        }

        $this->ask(['month_money' => null, 'paid_sources' => [], 'limits' => [Allowance::PAGES => [Unit::MONTH => 50]]])->assertCreated();
    }

    #[Test]
    public function nobody_reaches_a_budget_of_a_company_they_do_not_hold(): void
    {
        $theirs = $this->budgetFor($this->theirs);
        $url = $this->at().'/budgets/'.$theirs->id;

        foreach (['approve', 'refuse', 'withdraw', 'end'] as $act) {
            $this->callAs($this->insider, 'POST', $url.'/'.$act, ['digest' => str_repeat('0', 64)])->assertNotFound();
        }

        $this->callAs($this->insider, 'GET', $this->at($this->theirs).'/budget')->assertNotFound();
        $this->assertSame('in_force', $this->unattended($this->theirs, fn () => $theirs->refresh()->state));

        $reader = $this->userWith([P::STRATEGY_VIEW, P::STRATEGY_VIEW_SOURCES], [$this->books['ours']->id]);
        $this->callAs($reader, 'GET', $this->at().'/budget')->assertOk()->assertJsonPath('data.may.manage', false);
        $this->callAs($reader, 'POST', $this->at().'/budgets', $this->wish())->assertForbidden();
        $this->callAs($reader, 'PUT', $this->at().'/research-pause', ['what' => null])->assertForbidden();
    }

    private function ask(array $with = []): TestResponse
    {
        return $this->callAs($this->insider, 'POST', $this->at().'/budgets', $this->wish($with));
    }

    /** @param  array<string, mixed>  $asked */
    private function answer(array $asked, ?User $by = null, bool $freshPassword = true): TestResponse
    {
        return $this->callAs($by ?? $this->insider, 'POST', $this->at().'/budgets/'.$asked['id'].'/approve', ['digest' => $asked['approval']['digest']], $freshPassword);
    }

    /** @param  array<string, mixed>  $asked */
    private function state(array $asked): string
    {
        return $this->unattended($this->ours, static fn (): string => ResearchBudget::query()->findOrFail($asked['id'])->state);
    }

    private function at(?LegalEntity $company = null): string
    {
        return '/api/v1/strategy/companies/'.($company ?? $this->ours)->id;
    }
}
