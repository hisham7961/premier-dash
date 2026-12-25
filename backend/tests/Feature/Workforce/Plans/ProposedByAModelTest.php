<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Plans;

use App\Domain\Workforce\Costs\BudgetDesk;
use App\Domain\Workforce\Work\PlanDraft;
use App\Domain\Workforce\Work\PlanStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\AModelThatSearches;
use Tests\Support\ProjectsInAnOffice;
use Tests\TestCase;

/** Where the rules find no way a model may be asked for one. It fills in the same form, and what it says is held to the same rules. */
final class ProposedByAModelTest extends TestCase
{
    use AModelThatSearches;
    use ProjectsInAnOffice;
    use RefreshDatabase;

    /** Nothing in it is known to the rules. */
    private const REQUEST = 'Everything feels slow and heavy lately, sort it out';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheProjects();
        $this->withAModel();
    }

    public function test_it_names_a_way_of_working_that_is_there_and_the_plan_is_built_by_the_house(): void
    {
        $this->paidFor();
        $this->hire($this->rolesOf('month_of_finance'), but: ['model' => ['policy' => 'balanced', 'allowed' => []]]);
        $this->theModelSays((string) json_encode(['playbook' => 'month_of_finance', 'steps' => [['method' => 'send_money']], 'permissions' => ['finance.view']]), []);

        // Nobody asked for one, so none is asked.
        self::assertSame('playbook', $this->planned(self::REQUEST)->questions[0]['key']);
        Http::assertNothingSent();

        $draft = $this->planned(self::REQUEST, ['model' => true], by: $this->owner);
        self::assertSame(['month_of_finance', 'fixture-model', 'model', true], [$draft->understood['playbook'], $draft->understood['model'], $draft->by, $draft->canBegin()]);
        self::assertSame($this->shape($this->planned('Monthly review of finance', by: $this->owner)), $this->shape($draft));
        Http::assertSentCount(1);
        // No figure and no record of the house goes along.
        Http::assertSent(static fn (Request $sent): bool => str_contains($sent->body(), 'slow and heavy') && ! str_contains($sent->body(), '9999.000'));
    }

    public function test_one_wish_for_a_model_is_one_call_and_what_it_said_stays_with_the_words(): void
    {
        $this->paidFor();
        $this->hire($this->rolesOf('launch'), but: ['model' => ['policy' => 'balanced', 'allowed' => []]]);
        $this->theModelSays((string) json_encode(['playbook' => 'launch', 'subject' => 'hair care', 'permissions' => ['finance.view']]), []);

        $draft = $this->planned(self::REQUEST, ['model' => true], by: $this->owner);
        self::assertEquals(['proposed' => ['by' => 'fixture-model', 'playbook' => 'launch', 'subject' => 'hair care']], $draft->understood['known']);
        self::assertSame('country', $draft->questions[0]['key']);

        // It answers a question, sends the request and leaves a step out: nobody asked for a model again.
        $known = [...$draft->understood['known'], 'country' => 'SA'];
        $answered = $this->planned(self::REQUEST, $known, by: $this->owner);
        self::assertSame(['launch', 'hair care', 'model', 'fixture-model', true], [$answered->understood['playbook'], $answered->understood['inputs']['subject'], $answered->understood['from']['subject'], $answered->understood['model'], $answered->canBegin()]);
        $project = $this->askFor(self::REQUEST, $known, by: $this->owner);
        self::assertSame([], $this->does('change', $project, known: ['without' => ['rivals']], because: null, by: $this->owner));
        self::assertSame(['launch', 8], [$this->plan($project)->draft()->understood['playbook'], count($this->plan($project)->draft()->steps)]);
        Http::assertSentCount(1);

        // What it said belongs to these words and to no others.
        self::assertSame([], $this->does('change', $project, known: [], because: null, request: 'We are short of cash', by: $this->owner));
        self::assertSame(['pressure_on_cash', []], [$this->plan($project)->draft()->understood['playbook'], $this->plan($project)->draft()->understood['known']]);
        Http::assertSentCount(1);
    }

    public function test_what_it_makes_up_is_not_taken(): void
    {
        $this->paidFor();
        $this->hire($this->rolesOf('month_of_finance'), but: ['model' => ['policy' => 'balanced', 'allowed' => []]]);

        foreach (['{"playbook": "sell_the_company"}', '{"methods": ["send_money"], "country": "ZZ"}', 'I would begin with the finances.', '["month_of_finance"]'] as $says) {
            Http::swap(new Factory);
            $this->theModelSays($says, []);
            $draft = $this->planned(self::REQUEST, ['model' => true], by: $this->owner);
            self::assertSame([[], 'playbook', false], [$draft->steps, $draft->questions[0]['key'], $draft->canBegin()], $says);
        }
    }

    public function test_none_is_asked_without_a_budget_or_where_the_terms_name_another(): void
    {
        $this->hire($this->rolesOf('month_of_finance'), but: ['model' => ['policy' => 'balanced', 'allowed' => ['another-model']]]);
        $this->theModelSays('{"playbook": "month_of_finance"}', []);
        self::assertSame('no_words_that_fit', $this->planned(self::REQUEST, ['model' => true], by: $this->owner)->understood['why_no_model']);

        $this->hire(['chief_of_staff'], but: ['model' => ['policy' => 'balanced', 'allowed' => []]]);
        self::assertSame('no_words_that_fit', $this->planned(self::REQUEST, ['model' => true], by: $this->owner)->understood['why_no_model']);
        Http::assertNothingSent();
    }

    private function paidFor(): void
    {
        [, $problems] = $this->inOffice($this->oursOffice, $this->owner, fn (): array => app(BudgetDesk::class)->ask($this->oursOffice, [
            'scope' => 'office', 'currency' => 'USD', 'month_money' => '5', 'day_money' => null, 'run_money' => null, 'paid_sources' => ['fixture'],
            'limits' => [], 'when_near' => 'go_on', 'until' => null, 'because' => 'Invented reason',
        ], $this->owner, true));
        self::assertSame([], $problems);
    }

    /** @return list<array<mixed>> */
    private function shape(PlanDraft $draft): array
    {
        return array_map(static fn (PlanStep $one): array => [$one->key, $one->method, $one->deployment, $one->after], $draft->steps);
    }
}
