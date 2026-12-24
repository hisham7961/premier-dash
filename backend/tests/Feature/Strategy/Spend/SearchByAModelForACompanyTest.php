<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Spend;

use App\Domain\Research\Allowance;
use App\Domain\Research\BoundedAllowance;
use App\Domain\Research\Limits\RunAllowance;
use App\Domain\Research\Search\AdapterDesk;
use App\Domain\Research\Search\SearchWhy;
use App\Domain\Research\SearchAnswer;
use App\Domain\Research\SearchRequest;
use App\Domain\Research\WebSearch;
use App\Models\AiRoutingProfile;
use App\Models\AiSpend;
use App\Models\ResearchAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AModelThatSearches;
use Tests\Support\SpendsOnResearch;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** A model searches the web for one company: on the budget of that company, held once, and given back where nobody was asked. */
final class SearchByAModelForACompanyTest extends TestCase
{
    use AModelThatSearches;
    use RefreshDatabase;
    use SpendsOnResearch;
    use StrategyWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy();
        // Nobody set a budget for the assistant, so all there is is what the company was given.
        $this->withAModel()->delete();
        app(AdapterDesk::class)->change(ResearchAdapter::MODEL, ['is_on' => true], $this->owner);
        $this->theModelSays('', ['https://lamps.example.test/a']);
    }

    #[Test]
    public function what_the_run_paid_is_held_once_and_ends_at_what_the_search_cost(): void
    {
        $this->budgetFor($this->ours, ['paid_sources' => [RunAllowance::PAID_SEARCH, 'fixture']]);
        $run = $this->research($this->ours);

        $this->assertSame([SearchAnswer::ANSWERED, ResearchAdapter::MODEL], [($answer = $this->search($run))->state, $answer->adapter]);

        $row = AiSpend::query()->sole();
        $this->assertSame([$run->receipt(), AiSpend::SETTLED, 'fixture', (int) $this->ours->id, 'run-1'], [(int) $row->id, $row->state, $row->provider, (int) $row->legal_entity_id, $row->run_key]);
        $this->assertSame(0, bccomp('0.05', (string) $row->actual_cost, 6));
        $this->assertSame((int) $this->owner->id, (int) $row->user_id);
    }

    #[Test]
    public function a_provider_the_company_does_not_pay_is_not_asked_and_nothing_counts(): void
    {
        $this->budgetFor($this->ours);

        $this->assertSame([SearchAnswer::OVER_BUDGET, SearchWhy::NO_BUDGET], [($answer = $this->search($this->research($this->ours)))->state, $answer->reason]);

        Http::assertNothingSent();
        $this->assertSame([AiSpend::RELEASED], AiSpend::query()->pluck('state')->all());
        // And the money is there for the next search.
        $this->assertTrue($this->research($this->ours, 'run-2')->take(Allowance::MONEY, 9_999_999));
    }

    #[Test]
    public function the_most_one_request_may_cost_holds_for_research_too(): void
    {
        $this->budgetFor($this->ours, ['paid_sources' => [RunAllowance::PAID_SEARCH, 'fixture']]);
        AiRoutingProfile::query()->update(['per_request_ceiling' => '0.0100']);

        $this->assertSame(SearchAnswer::OVER_BUDGET, $this->search($this->research($this->ours))->state);

        Http::assertNothingSent();
        $this->assertSame([AiSpend::RELEASED], AiSpend::query()->pluck('state')->all());
    }

    /** Nobody took the connection, so nobody was asked. An answer that broke on the way has been paid. */
    #[Test]
    public function a_model_that_was_never_reached_costs_nothing(): void
    {
        $this->budgetFor($this->ours, ['paid_sources' => [RunAllowance::PAID_SEARCH, 'fixture']]);
        Http::swap(new Factory);
        Http::fake(static fn () => throw new ConnectionException('cURL error 7: Failed to connect'));

        $this->assertSame([SearchAnswer::FAILED, SearchWhy::SERVICE_FAILED], [($answer = $this->search($this->research($this->ours)))->state, $answer->reason]);

        $this->assertSame([AiSpend::RELEASED], AiSpend::query()->pluck('state')->all());
    }

    #[Test]
    public function without_a_run_and_without_a_budget_of_their_own_nobody_pays(): void
    {
        $this->budgetFor($this->ours, ['paid_sources' => [RunAllowance::PAID_SEARCH, 'fixture']]);

        // The company has a budget. A search for nobody in particular is none of its business.
        $answer = app(WebSearch::class)->find(new SearchRequest('desk lamp', 'en'), new BoundedAllowance([Allowance::PAGES => 1, Allowance::SEARCHES => 1, Allowance::MONEY => 1_000_000]));

        $this->assertSame([SearchAnswer::OVER_BUDGET, SearchWhy::NO_BUDGET], [$answer->state, $answer->reason]);
        Http::assertNothingSent();
        $this->assertSame(0, AiSpend::query()->count());
    }

    private function search(RunAllowance $run): SearchAnswer
    {
        return app(WebSearch::class)->find(new SearchRequest('desk lamp', 'en', 'AE', mayPay: $run->mayPay(RunAllowance::PAID_SEARCH)), $run);
    }
}
