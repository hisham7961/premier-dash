<?php

declare(strict_types=1);

namespace App\Providers\Enterprise\Technology;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Contracts\AiCost;
use App\Domain\Enterprise\Contracts\TellsWhatAiCost;
use App\Domain\Workforce\Costs\InDollars;
use App\Models\AiSpend;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;

/** The one ledger of what models cost, read for the pages about technology. */
final readonly class ToldByTheLedgerOfAi implements TellsWhatAiCost
{
    public function __construct(private EntityClock $clock) {}

    public function isOpenTo(User $reader): bool
    {
        return $reader->hasPermission(P::WORKFORCE_VIEW_COSTS) || $reader->hasPermission(P::AI_MANAGE);
    }

    public function of(LegalEntity $company, DateRange $days): array
    {
        $zone = $this->clock->zoneOf($company)['zone'];
        $moment = static fn (string $day): CarbonImmutable => CarbonImmutable::parse($day, $zone)->utc();

        return AiSpend::query()->counted()->leftJoin('ai_models as m', 'm.id', '=', 'ai_spend.ai_model_id')->where('ai_spend.legal_entity_id', $company->id)
            ->where('ai_spend.reserved_at', '>=', $moment($days->startDate()))->where('ai_spend.reserved_at', '<', $moment($days->endDate())->setTimezone($zone)->addDay()->utc())->toBase()->select([])
            ->selectRaw("date_trunc('month', ai_spend.reserved_at at time zone ?)::date::text as month, ai_spend.provider, m.name as model, ai_spend.purpose, sum(coalesce(ai_spend.calls, 1)) as calls, coalesce(sum(ai_spend.prompt_tokens), 0) as tokens_in, coalesce(sum(ai_spend.completion_tokens), 0) as tokens_out,
                sum(case when ai_spend.cost_known then coalesce(ai_spend.actual_cost, ai_spend.estimated_cost) else ai_spend.estimated_cost end) as amount, count(*) filter (where not ai_spend.cost_known) as unpriced", [$zone])
            ->groupByRaw('1, 2, 3, 4')->orderByRaw('1, amount desc, 2, 3, 4')->get()
            ->map(static fn (object $one): AiCost => new AiCost($one->month, $one->provider, $one->model, (string) $one->purpose, (int) $one->calls, (int) $one->tokens_in, (int) $one->tokens_out, (string) $one->amount, InDollars::CURRENCY, (int) $one->unpriced))->all();
    }
}
