<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Models\LegalEntity;
use App\Models\StrategyCapitalOption;
use App\Models\User;

/** Several companies, somebody who may put them beside one another, and what they would use capital for. */
trait WeighsCapital
{
    use LooksAround;

    /** What it takes to open several companies with their figures and to write about them. */
    private const MAY = [
        P::STRATEGY_VIEW_PORTFOLIO, P::REPORTS_VIEW_COMBINED, P::STRATEGY_VIEW_FINANCE, P::STRATEGY_PREPARE, P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT,
    ];

    private function group(string $path = '', LegalEntity ...$companies): string
    {
        $of = $companies === [] ? 'all' : implode(',', array_map(static fn (LegalEntity $one): int => (int) $one->id, $companies));

        return '/api/v1/strategy/group/'.$path.(str_contains($path, '?') ? '&' : '?').'entities='.$of;
    }

    private function optionsOf(LegalEntity $company, string $path = ''): string
    {
        return "/api/v1/strategy/companies/{$company->id}/capital-options{$path}";
    }

    /** @param  array<string, mixed>  $with @return array<string, mixed> */
    private static function stated(string $amount, string $currency, array $with = []): array
    {
        return [...self::words(), 'amount' => $amount, 'currency' => $currency, 'amount_basis' => 'quoted', 'amount_source' => 'Offer of a builder', ...$with];
    }

    /**
     * 1,000 at the start and 400 back in each of four months: 600 more in the end, and 1,000 needed.
     *
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    private static function planned(string $currency = 'KWD', array $with = [], array $plan = []): array
    {
        return [...self::words(), 'plan' => ['currency' => $currency, 'starts_on' => '2026-09', 'months' => 4, 'lines' => [
            ['key' => 'machine', 'kind' => 'outlay', 'basis' => 'quoted', 'currency' => $currency, 'amounts' => [0 => '1000'], 'useful_life_months' => 4],
            ['key' => 'sales', 'kind' => 'revenue', 'basis' => 'assumed', 'currency' => $currency, 'from' => 1, 'to' => 4, 'amount' => '400'],
        ], ...$plan], ...$with];
    }

    /** @return array<string, mixed> */
    private static function words(): array
    {
        return ['title' => 'A second shop', 'language' => 'en', 'act' => 'grow', 'subject' => 'place', 'because' => 'The first is full'];
    }

    /** @param  array<string, mixed>  $said */
    private function ask(LegalEntity $company, array $said, ?User $by = null): StrategyCapitalOption
    {
        $this->actingAs($by ?? $this->insider);
        $id = $this->postJson($this->optionsOf($company), $said)->assertCreated()->json('data.id');
        $this->postJson($this->optionsOf($company, "/{$id}/state"), ['to' => 'asked', 'version' => 1])->assertOk()->assertJsonPath('data.state', 'asked');

        return StrategyCapitalOption::query()->withoutGlobalScopes()->findOrFail($id);
    }
}
