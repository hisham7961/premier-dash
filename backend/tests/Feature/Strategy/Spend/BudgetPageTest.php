<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Spend;

use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Research\Allowance;
use App\Domain\Research\Limits\Errand;
use App\Domain\Research\Limits\ResearchModule;
use App\Domain\Research\Limits\ResearchPauses;
use App\Domain\Research\Limits\RunAllowance;
use App\Domain\Research\Limits\Unit;
use App\Domain\Research\PageRead;
use App\Domain\Strategy\Contracts\PutOff;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Spend\ResearchInTheCenter;
use App\Models\LegalEntity;
use App\Models\ResearchBudget;
use App\Models\ResearchPause;
use App\Models\StrategyWatchlist;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SpendsOnResearch;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** What the page "Research budget and use" is told, and by whom the limits of everybody are set. */
final class BudgetPageTest extends TestCase
{
    use RefreshDatabase;
    use SpendsOnResearch;
    use StrategyWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy([P::STRATEGY_VIEW_SOURCES]);
        CarbonImmutable::setTestNow('2027-01-20 09:00:00');
    }

    #[Test]
    public function what_the_provider_reported_and_what_is_our_estimate_are_told_apart(): void
    {
        $model = $this->paidModel();
        $this->budgetFor($this->ours, ['paid_sources' => ['provider-one', RunAllowance::PAID_SEARCH]]);
        $keeper = app(BudgetKeeper::class);
        $ask = fn (string $run) => $keeper->reserve($model->load('provider'), $this->owner, 1_000_000, 0, 'research', for: Errand::for($this->ours, ResearchModule::MARKETS, $run));
        $keeper->settle($ask('a'), '0.75', 900_000, 0, 'call');
        $keeper->settle($ask('b'), null, null, null);
        $ask('c');
        $this->assertTrue($this->research($this->ours, 'd')->take(Allowance::MONEY, 5_000));

        $page = $this->page();
        $this->assertSame(['10.00', '7.25', '2.76', '0.7500', '1.01', '1.00'], [
            $page['money']['limit']['value'], $page['money']['left']['value'], $page['money']['spent']['value'],
            $page['money']['reported']['value'], $page['money']['estimated']['value'], $page['money']['held']['value'],
        ]);
        $this->assertSame('estimated', $page['money']['spent']['state']);
        $this->assertStringContainsString('2.0050', $page['money']['spent']['basis']);
        $this->assertSame([['provider-one', 3], ['search_service', 1]], collect($page['sources'])->filter(static fn (array $one): bool => $one['cost'] !== null && $one['calls'] > 0)->map(static fn (array $one): array => [$one['key'], $one['calls']])->sort()->values()->all());
        $this->assertSame('markets', $page['by_module'][0]['module']['key']);
        $this->assertCount(20, $page['by_day']);
        $this->assertSame('2.755000', $page['by_day'][19]['cost']);

        // The company counts in dinars and no rate is on record. That is not nothing, and is not guessed.
        $this->assertSame(['unavailable', 'missing_exchange_rate'], [$page['money']['spent_here']['state'], $page['money']['spent_here']['reason']]);
        $this->assertSame('0.00', $this->page($this->twoBooks)['money']['spent']['value']);
    }

    #[Test]
    public function copies_that_were_there_already_repeated_tries_and_failures_are_counted(): void
    {
        $run = $this->research($this->ours);
        $run->heard($this->read(PageRead::REFUSED));
        $run->heard($this->read(PageRead::FAILED));
        $run->triedAgain();

        $page = $this->page();
        $this->assertSame([Unit::KEPT_COPIES => 0, Unit::RETRIES => 1, Unit::REFUSALS => 1, Unit::FAILURES => 1], $page['told']);
        $this->assertSame(1, collect($page['sources'])->firstWhere('key', 'free')['failures']);
    }

    #[Test]
    public function what_the_month_comes_to_is_said_with_its_method_and_not_from_a_few_days(): void
    {
        CarbonImmutable::setTestNow('2027-01-18 09:00:00');
        $this->research($this->ours, 'a')->take(Allowance::PAGES, 40);
        CarbonImmutable::setTestNow('2027-01-20 09:00:00');
        $this->assertSame(['unavailable', 'insufficient_history'], [$this->pages()['expected']['state'], $this->pages()['expected']['reason']]);

        CarbonImmutable::setTestNow('2027-01-28 09:00:00');
        $this->research($this->ours, 'b')->take(Allowance::PAGES, 10);
        $expected = $this->pages()['expected'];
        // Forty in the ten days behind today are four a day, and three days are left.
        $this->assertSame(['estimated', 62], [$expected['state'], $expected['value']]);
        $this->assertStringContainsString('10', $expected['basis']);
        $this->assertNotSame($expected['basis'], $expected['basis_ar']);
    }

    /** A budget may be for one list, chosen by its name out of those of the company that are still followed. */
    #[Test]
    public function a_budget_for_one_watchlist_names_a_list_of_this_company(): void
    {
        [$list, $over, $theirs] = [$this->aWatchlist($this->ours), $this->aWatchlist($this->ours, 'Fairs of last year', StrategyWatchlist::STOPPED), $this->aWatchlist($this->twoBooks, 'Of somebody else')];
        $at = "/api/v1/strategy/companies/{$this->ours->id}";
        $wish = fn (StrategyWatchlist $one, string $module = ResearchModule::WATCHLISTS): array => $this->wish(['module' => $module, 'watchlist_id' => (int) $one->id, 'month_money' => '0.01', 'when_used_up' => ResearchBudget::PAUSE]);

        $this->assertSame([['id' => (int) $list->id, 'name' => 'Shops beside us', 'name_ar' => null]], $this->callAs($this->owner, 'GET', $at.'/budget')->assertOk()->json('data.choices.watchlists'));

        foreach ([$over, $theirs] as $one) {
            $this->callAs($this->owner, 'POST', $at.'/budgets/now', $wish($one))->assertUnprocessable()->assertJsonValidationErrors('watchlist_id');
        }

        $this->callAs($this->owner, 'POST', $at.'/budgets/now', $wish($list, ResearchModule::MARKETS))->assertUnprocessable()->assertJsonValidationErrors('module');
        $this->callAs($this->owner, 'POST', $at.'/budgets/now', $wish($list))->assertCreated()->assertJsonPath('data.watchlist.name', 'Shops beside us');

        $run = $this->research($this->ours, 'of the list', ResearchModule::WATCHLISTS, (int) $list->id);
        $run->take(Allowance::MONEY, 100_000);
        $told = $this->callAs($this->insider, 'GET', $at.'/budget')->assertOk()->json('data');
        $this->assertSame(['Shops beside us', 'Shops beside us'], [$told['budgets']['in_force'][0]['watchlist']['name'], $told['pauses']['used_up'][0]['watchlist']['name']]);
    }

    /** Which ways to the public web work at this moment, and why the others do not. */
    #[Test]
    public function each_way_to_search_says_how_it_stands(): void
    {
        $ways = collect($this->callAs($this->insider, 'GET', "/api/v1/strategy/companies/{$this->ours->id}/budget")->assertOk()->json('data.ways'))->keyBy('key');

        $this->assertSame('ready', $ways['plain']['state']);
        $this->assertSame(['off', false], [$ways['service']['state'], $ways['service']['is_held']]);
        $this->assertNotNull($ways['service']['reason']['ar']);
    }

    #[Test]
    public function what_stands_still_and_why_is_told_and_only_somebody_who_may_lets_it_go_on(): void
    {
        $manager = $this->userWith([P::STRATEGY_VIEW, P::STRATEGY_VIEW_SOURCES, P::STRATEGY_MANAGE_RESEARCH], [$this->books['ours']->id]);
        $address = '/api/v1/strategy/companies/'.$this->ours->id.'/research-pause';
        $this->callAs($manager, 'PUT', $address, ['what' => 'reading'])->assertStatus(422);
        $this->callAs($manager, 'PUT', $address, ['what' => 'reading', 'because' => 'Too many visits'])->assertOk()->assertJsonPath('data.pauses.company.because', 'Too many visits');
        $this->assertSame('reading', $this->page()['pauses']['company']['what']);
        $this->callAs($manager, 'PUT', $address, ['what' => null])->assertOk()->assertJsonPath('data.pauses.company', null);

        $this->readingAs($this->owner, fn () => app(ResearchPauses::class)->everywhereIs(ResearchPause::RESEARCH, $this->owner, 'For all'));
        $this->assertSame(['research', 'For all', $this->owner->name], array_map(fn (string $key) => $this->page()['pauses']['everywhere'][$key], ['what', 'because', 'by']));
    }

    #[Test]
    public function every_company_that_stands_beside_others_is_shown_as_paused_while_all_research_is(): void
    {
        $this->budgetFor($this->ours, ['provider' => RunAllowance::PAID_SEARCH, 'month_money' => '0.01', 'when_used_up' => ResearchBudget::PAUSE]);
        $run = $this->research($this->ours);
        $this->assertSame([true, false], [$run->take(Allowance::MONEY, 10_000), $run->take(Allowance::MONEY, 10_000)]);
        $paused = fn (): array => array_column($this->callAs($this->owner, 'GET', '/api/v1/strategy/group/budget?entities='.$this->ours->id.','.$this->twoBooks->id)->assertOk()->json('data'), 'is_paused');

        // One paid source that is used up is named, and is no pause of the company.
        $this->assertSame([false, false], $paused());
        $this->assertSame(['All research, only for Paid search service'], array_column(array_column($this->page()['pauses']['used_up'], 'work'), 'name'));

        $this->readingAs($this->owner, fn () => app(ResearchPauses::class)->everywhereIs(ResearchPause::RESEARCH, $this->owner, 'For all'));
        $this->assertSame([true, true], $paused());
    }

    #[Test]
    public function a_hold_is_shown_for_as_long_as_it_keeps_others_from_the_money(): void
    {
        $model = $this->paidModel()->load('provider');
        $this->budgetFor($this->ours, ['month_money' => '1', 'paid_sources' => ['provider-one']]);
        $ask = fn () => app(BudgetKeeper::class)->reserve($model, $this->owner, 1_000_000, 0, 'research', for: Errand::for($this->ours, ResearchModule::MARKETS, 'a'));
        $shown = fn (): array => array_map(fn (string $one): string => $this->page()['money'][$one]['value'], ['held', 'left']) + [2 => $this->page()['budgets']['in_force'][0]['left']['value']];

        $ask();
        $this->assertSame(['1.00', '0.00', '0.00'], $shown());
        CarbonImmutable::setTestNow(now()->addMinutes(16));
        $this->assertSame(['0.00', '1.00', '1.00'], $shown());
        $ask();
        $this->assertSame(['1.00', '0.00', '0.00'], $shown());
    }

    /** One password and one permission more than the rest, because it holds for every company. */
    #[Test]
    public function limits_for_everybody_are_set_by_who_administers_the_center(): void
    {
        $base = '/api/v1/strategy/center/research';
        $limits = $this->callAs($this->insider, 'GET', $base)->assertOk()->assertJsonPath('data.may.administer', false)->json('data.free_limits');
        $limits[Allowance::PAGES] = [Unit::RUN => 2, Unit::DAY => 4, Unit::MONTH => 8];

        $this->callAs($this->insider, 'PUT', $base.'/limits', ['limits' => $limits])->assertForbidden();
        $this->callAs($this->owner, 'PUT', $base.'/limits', ['limits' => $limits], freshPassword: false)->assertForbidden();
        $this->callAs($this->owner, 'PUT', $base.'/limits', ['limits' => [Allowance::PAGES => [Unit::RUN => 9, Unit::DAY => 4, Unit::MONTH => 8]] + $limits])->assertStatus(422);
        $this->callAs($this->owner, 'PUT', $base.'/limits', ['limits' => $limits])->assertOk()->assertJsonPath('data.free_limits.pages.month', 8);
        $this->assertSame(['taken' => 0, 'most' => 8, 'left' => 8], $this->pages()['month']);

        $this->callAs($this->insider, 'PUT', $base.'/pause', ['what' => null])->assertForbidden();
        $this->callAs($this->owner, 'PUT', $base.'/pause', ['what' => 'research', 'because' => 'A look at all'])->assertOk()->assertJsonPath('data.pause.by', $this->owner->name);
        $this->callAs($this->owner, 'PUT', $base.'/pause', ['what' => null])->assertOk()->assertJsonPath('data.pause', null);
    }

    #[Test]
    public function several_companies_stand_beside_one_another_and_nothing_is_added_up(): void
    {
        $reader = $this->userWith([P::STRATEGY_VIEW, P::STRATEGY_VIEW_SOURCES, P::STRATEGY_VIEW_PORTFOLIO, P::REPORTS_VIEW_COMBINED], array_map(fn (string $one): int => $this->books[$one]->id, ['ours', 'gulf', 'riyadh']));
        $this->research($this->ours)->take(Allowance::PAGES, 5);
        $this->budgetFor($this->twoBooks);

        $answer = $this->callAs($reader, 'GET', '/api/v1/strategy/group/budget?entities='.$this->ours->id.','.$this->twoBooks->id)->assertOk();
        $this->assertEqualsCanonicalizing([[$this->ours->id, 5, null], [$this->twoBooks->id, 0, '10.00']], array_map(static fn (array $one): array => [$one['company']['id'], $one['pages']['taken'], $one['limit']['value'] ?? null], $answer->json('data')));
        $this->assertSame(['data', 'left_out'], array_keys($answer->json()));
        $this->callAs($this->insider, 'GET', '/api/v1/strategy/group/budget')->assertForbidden();
    }

    #[Test]
    public function the_center_says_how_much_is_left_and_what_waits_for_whom(): void
    {
        $this->budgetFor($this->ours, ['month_money' => null, 'paid_sources' => [], 'limits' => [Allowance::PAGES => [Unit::MONTH => 5]], 'when_used_up' => ResearchBudget::ASK]);
        $this->assertSame('good', $this->card()->state);
        $this->research($this->ours)->take(Allowance::PAGES, 4);
        $this->assertSame('watch', $this->card()->state);
        $this->research($this->ours, 'b')->take(Allowance::PAGES, 2);

        $waiting = $this->unattended($this->ours, fn (): array => app(ResearchInTheCenter::class)->waiting($this->ours, $this->owner, new PutOff));
        $this->assertSame([['spend.used_up', true]], array_map(static fn ($one): array => [$one->kind, $one->isTheirs], $waiting));
        $theirs = $this->unattended($this->ours, fn (): array => app(ResearchInTheCenter::class)->waiting($this->ours, $this->insider, new PutOff));
        $this->assertFalse($theirs[0]->isTheirs);
    }

    private function card(): object
    {
        return $this->unattended($this->ours, fn (): array => app(ResearchInTheCenter::class)->cards(new TowerAsk(app(CompanyKnowledge::class)->of($this->ours), $this->insider, DateRange::of('2027-01-01', '2027-01-31'))))[0];
    }

    private function read(string $state): PageRead
    {
        return new PageRead($state, null, null, null, null, CarbonImmutable::now());
    }

    /** @return array<string, mixed> */
    private function page(?LegalEntity $company = null, ?User $by = null): array
    {
        return $this->callAs($by ?? $this->insider, 'GET', '/api/v1/strategy/companies/'.($company ?? $this->ours)->id.'/budget')->assertOk()->json('data');
    }

    /** @return array<string, mixed> */
    private function pages(): array
    {
        return collect($this->page()['units'])->firstWhere('unit', Allowance::PAGES);
    }
}
