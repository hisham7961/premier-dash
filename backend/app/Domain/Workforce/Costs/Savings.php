<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Costs;

use App\Domain\Ai\Routing\ModelAdvice;
use App\Domain\Workforce\Orders\Stage;
use App\Models\AiSpend;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceResultUse;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * What an office did not have to pay for, counted, and where the benchmark knows a model that is cheaper and no worse
 * for work this office really pays for. It proposes: which model is asked is changed where models are set up, by
 * whoever may, and never by this.
 */
final readonly class Savings
{
    public function __construct(private ModelAdvice $advice) {}

    /**
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $between
     * @return array<string, mixed>
     */
    public function of(WorkforceOffice $office, array $between): array
    {
        // The day it was completed. That somebody closed it later moves it into no other month.
        $done = WorkforceOrder::query()->where('office_id', $office->id)->whereIn('stage', [Stage::Completed->value, Stage::Closed->value])
            ->whereHas('task', static fn (Builder $task): Builder => $task->whereRaw('coalesce(completed_at, workforce_orders.stage_at) >= ? and coalesce(completed_at, workforce_orders.stage_at) < ?', [$between[0]->utc(), $between[1]->utc()]));
        // Whatever was cut from an order was asked for the order as well.
        $asked = AiSpend::query()->counted()->where('workforce_office_id', $office->id)->whereNotNull('workforce_orders')->selectRaw('jsonb_array_elements_text(workforce_orders)::bigint');

        $orders = $done->toBase()->selectRaw('count(*) as done, count(*) filter (where workforce_orders.id not in ('.$asked->toSql().')) as without', $asked->getBindings())->first();

        // The days are those of the office already.
        $again = WorkforceResultUse::query()->where('office_id', $office->id)->where('on_day', '>=', $between[0]->toDateString())->where('on_day', '<', $between[1]->toDateString())
            ->toBase()->selectRaw('count(*) as uses, count(charged_usd) as known, coalesce(sum(charged_usd), 0) as charged, coalesce(sum(estimated_usd), 0) as estimated')->first();

        return [
            'orders_done' => (int) $orders->done,
            'orders_without_a_model' => (int) $orders->without,
            'results_used_again' => (int) $again->uses,
            // What those results had cost when they were worked out, as the ledger has it. What a piece of work without a model would have cost with one nobody knows, so nothing is said of it.
            'not_paid_again' => ['currency' => InDollars::CURRENCY, 'charged' => (string) BigDecimal::of($again->charged)->toScale(6), 'estimated' => (string) BigDecimal::of($again->estimated)->toScale(6), 'of_uses' => (int) $again->known, 'not_known' => (int) $again->uses - (int) $again->known],
            'cheaper_models' => $this->cheaper($office, $between),
        ];
    }

    /**
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $between
     * @return list<array<string, mixed>>
     */
    private function cheaper(WorkforceOffice $office, array $between): array
    {
        $used = AiSpend::query()->counted()->where('workforce_office_id', $office->id)->where('reserved_at', '>=', $between[0]->utc())->where('reserved_at', '<', $between[1]->utc())->whereNotNull('ai_model_id')->distinct()->pluck('ai_model_id')->map(intval(...))->all();

        if ($used === []) {
            return [];
        }

        $proposed = [];

        foreach ($this->advice->all() as $one) {
            if ($one['state'] !== ModelAdvice::PROPOSES || ! in_array('cost', $one['better_in'], true) || ! in_array($one['now']['id'] ?? null, $used, true)) {
                continue;
            }

            $proposed[] = ['work' => ['name' => $one['profile']['name'], 'name_ar' => $one['profile']['name_ar']], 'now' => self::model($one['now']), 'proposed' => self::model($one['proposed']), 'answers' => $one['answers']];
        }

        return $proposed;
    }

    /**
     * @param  array<string, mixed>  $one
     * @return array<string, mixed>
     */
    private static function model(array $one): array
    {
        return array_intersect_key($one, array_flip(['name', 'name_ar', 'provider', 'provider_ar', 'quality', 'cost_micros', 'measured_on']));
    }
}
