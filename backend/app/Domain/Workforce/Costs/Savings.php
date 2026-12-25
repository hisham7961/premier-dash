<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Costs;

use App\Domain\Ai\Routing\ModelAdvice;
use App\Domain\Workforce\Orders\Stage;
use App\Models\AiSpend;
use App\Models\WorkforceKeptResult;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Carbon\CarbonImmutable;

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
        $done = WorkforceOrder::query()->where('office_id', $office->id)->whereIn('stage', [Stage::Completed->value, Stage::Closed->value])->where('stage_at', '>=', $between[0]->utc())->where('stage_at', '<', $between[1]->utc());
        // Whatever was cut from an order was asked for the order as well.
        $asked = AiSpend::query()->counted()->where('workforce_office_id', $office->id)->whereNotNull('workforce_orders')->selectRaw('jsonb_array_elements_text(workforce_orders)::bigint');

        return [
            'orders_done' => (clone $done)->count(),
            'orders_without_a_model' => (clone $done)->whereNotIn('id', $asked)->count(),
            // Told under the month the results were worked out in, which is what is on record.
            'results_used_again' => (int) WorkforceKeptResult::query()->where('office_id', $office->id)->where('made_at', '>=', $between[0]->utc())->where('made_at', '<', $between[1]->utc())->sum('used_again'),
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
