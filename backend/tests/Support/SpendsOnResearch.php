<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Ai\Privacy\Classification;
use App\Domain\Research\Limits\Errand;
use App\Domain\Research\Limits\ResearchAllowances;
use App\Domain\Research\Limits\ResearchModule;
use App\Domain\Research\Limits\RunAllowance;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Spend\BudgetDesk;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\LegalEntity;
use App\Models\ResearchBudget;
use App\Models\StrategyWatchlist;

/** Research budgets that hold, and the runs that spend them. Beside {@see StrategyWorld}. */
trait SpendsOnResearch
{
    /** What a budget says as it is sent, with the paid search and ten dollars a month. */
    private function wish(array $with = []): array
    {
        return $with + [
            'module' => null, 'currency' => 'USD', 'month_money' => '10', 'paid_sources' => [RunAllowance::PAID_SEARCH], 'limits' => [],
            'when_used_up' => ResearchBudget::GO_ON_FREE, 'because' => 'To look at the market',
        ];
    }

    /** One that an owner asked for and approved. */
    private function budgetFor(LegalEntity $company, array $with = []): ResearchBudget
    {
        [$budget, $problems] = $this->readingAs($this->owner, fn (): array => app(BudgetDesk::class)->ask(app(CompanyKnowledge::class)->of($company), $this->wish($with), $this->owner, atOnce: true));
        $this->assertSame([], $problems);

        return $budget;
    }

    /** A list of what one company follows, for a budget of its own. */
    private function aWatchlist(LegalEntity $company, string $name = 'Shops beside us', string $state = StrategyWatchlist::WATCHED): StrategyWatchlist
    {
        return $this->unattended($company, fn (): StrategyWatchlist => StrategyWatchlist::query()->create(['legal_entity_id' => $company->id, 'name' => $name, 'state' => $state, 'created_by' => $this->owner->id]));
    }

    private function research(LegalEntity $company, string $key = 'run-1', string $module = ResearchModule::MARKETS, ?int $watchlist = null): RunAllowance
    {
        return app(ResearchAllowances::class)->open(Errand::for($company, $module, $key, $watchlist));
    }

    /** A model that costs a dollar for a million tokens, either way. */
    private function paidModel(string $provider = 'provider-one'): AiModel
    {
        $its = AiProvider::query()->firstOrCreate(['key' => $provider], [
            'name' => 'Provider '.$provider, 'name_ar' => 'مزوّد '.$provider, 'kind' => 'openai', 'max_classification' => Classification::INTERNAL, 'is_enabled' => true,
        ]);

        return AiModel::query()->create([
            'ai_provider_id' => $its->id, 'gateway_name' => $provider.'-'.AiModel::query()->count(), 'name' => 'Model of '.$provider, 'name_ar' => 'نموذج '.$provider,
            'generation_ok' => true, 'generation_at' => now(), 'is_enabled' => true, 'cost_input_per_million' => '1.0000', 'cost_output_per_million' => '1.0000',
        ]);
    }
}
