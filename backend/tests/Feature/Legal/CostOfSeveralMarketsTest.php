<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Simulation\LegalScenarioType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksAScenario;
use Tests\TestCase;

final class CostOfSeveralMarketsTest extends TestCase
{
    use AsksAScenario, RefreshDatabase;

    /** Two markets are entered. What one of them costs is no total of the two. */
    #[Test]
    public function the_cost_of_two_markets_is_not_the_cost_of_the_only_one_that_was_stated(): void
    {
        $this->travelTo('2026-06-20 09:00:00');
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $away = $this->place('YY', 'Otherland');
        $beyond = $this->place('ZZ', 'Fixtureland');
        $planner = $this->planner([(int) $company->id]);
        $ask = fn (array $costs): int => $this->saved($planner, LegalScenarioType::NEW_MARKET, [
            'jurisdiction_ids' => [$away->id, $beyond->id], 'currency' => 'KWD',
            'sales_by_jurisdiction' => [$away->id => '20000', $beyond->id => '1000'], 'entry_cost_by_jurisdiction' => $costs,
        ]);
        $whole = $ask([$away->id => '200', $beyond->id => '100']);
        $half = $ask([$away->id => '200']);

        self::assertSame('300.000', $this->outcomeOf($planner, $whole)->json('data.costs.total.value'));
        $unknown = $this->outcomeOf($planner, $half)->json('data.costs.total');
        self::assertNull($unknown['value'], 'What entering Fixtureland costs is unknown, so the two together are.');
        self::assertStringContainsString('Fixtureland', (string) json_encode($unknown), 'The market nobody stated a cost for is named.');
    }
}
