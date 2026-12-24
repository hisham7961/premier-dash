<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Standing;
use App\Models\LegalEntity;
use App\Models\StrategyProfileVersion;
use Illuminate\Testing\TestResponse;

/** A company that says what it sells, and competitors somebody named. Every name, price and size is invented. */
trait RivalsWorld
{
    use StrategyWorld;

    /**
     * @param  array<string, array<string, mixed>>  $offers  by their key
     * @param  list<string>  $markets
     */
    private function weSell(LegalEntity $company, array $offers, array $markets = ['OM']): Knowledge
    {
        return $this->unattended($company, function () use ($company, $offers, $markets): Knowledge {
            $says = static fn (string $key, mixed $value, ?string $market = null): Statement => new Statement($key, $value, Standing::OWNER_STATED, market: $market);
            StrategyProfileVersion::make($company, [
                Section::ACTIVITIES => [$says('activities.care', 'Personal care')],
                Section::OFFERS => array_map($says, array_keys($offers), array_values($offers)),
                Section::MARKETS => array_map(static fn (string $one): Statement => $says('markets.'.strtolower($one), ['country' => $one, 'state' => 'current'], $one), $markets),
            ], $this->owner);

            return app(CompanyKnowledge::class)->of($company);
        });
    }

    private function named(string $name, array $with = [], ?LegalEntity $company = null): int
    {
        return $this->say('POST', 'rivals', ['name' => $name, 'markets' => ['OM'], ...$with], $company)->assertCreated()->json('data.id');
    }

    /** @param  array<string, mixed>  $item */
    private function shows(int $rival, string $on, array $item, ?LegalEntity $company = null): int
    {
        return $this->say('POST', "rivals/{$rival}/items", ['seen_on' => $on, 'kind' => 'product', ...$item], $company)->assertCreated()->json('data.id');
    }

    /** @param  array<string, mixed>  $with */
    private function asks(int $rival, int $item, string $on, string $amount, array $with = [], ?LegalEntity $company = null): TestResponse
    {
        return $this->say('POST', "rivals/{$rival}/items/{$item}/prices", ['seen_on' => $on, 'kind' => 'list', 'amount' => $amount, 'currency' => 'KWD', 'place' => 'OM', 'tax' => 'included', 'shipping' => 'extra', ...$with], $company)->assertCreated();
    }

    /** @param  array<string, mixed>  $with */
    private function say(string $how, string $where, array $with = [], ?LegalEntity $company = null): TestResponse
    {
        return $this->actingAs($this->insider)->json($how, '/api/v1/strategy/companies/'.($company ?? $this->ours)->id.'/'.$where, $with);
    }
}
