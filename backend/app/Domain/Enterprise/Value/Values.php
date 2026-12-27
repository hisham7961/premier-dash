<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Value;

use App\Domain\Fabric\Identity\DecisionRefused;
use App\Models\EnterpriseImprovement;
use App\Models\EnterpriseValue;
use App\Models\User;
use Brick\Math\BigDecimal;

/** Writes what an improvement is worth. A newer amount of the same word ends the one before, which stays to be read. */
final class Values
{
    public function standing(EnterpriseImprovement $of, string $kind): ?EnterpriseValue
    {
        return EnterpriseValue::query()->where(['enterprise_improvement_id' => $of->id, 'kind' => $kind])->whereNull('ended_at')->first();
    }

    /** @throws DecisionRefused */
    public function write(EnterpriseImprovement $of, string $kind, Amount $amount, ?User $by): EnterpriseValue
    {
        BigDecimal::of($amount->to)->isLessThan($amount->from) && throw new DecisionRefused('ends_below_where_it_begins');
        $amount->untilDay < $amount->fromDay && throw new DecisionRefused('ends_before_it_begins');
        $of->currency !== null && trim($of->currency) !== $amount->currency && throw new DecisionRefused('another_currency');
        $of->currency === null && $of->forceFill(['currency' => $amount->currency])->save();
        $its = EnterpriseValue::query()->where(['enterprise_improvement_id' => $of->id, 'kind' => $kind]);
        (clone $its)->whereNull('ended_at')->update(['ended_at' => now('UTC')]);

        return EnterpriseValue::query()->create([
            'legal_entity_id' => $of->legal_entity_id, 'enterprise_improvement_id' => $of->id, 'kind' => $kind, 'version' => 1 + (int) (clone $its)->max('version'), 'amount_from' => $amount->from, 'amount_to' => $amount->to, 'currency' => $amount->currency, 'cost' => $amount->cost,
            'from_day' => $amount->fromDay, 'until_day' => $amount->untilDay, 'ground' => $amount->ground, 'beside' => $amount->beside, 'note' => $amount->note, 'written_by' => $by?->id,
        ])->refresh();
    }

    /** The same amount under another word: what was estimated is what was approved. */
    public function again(EnterpriseImprovement $of, string $as, EnterpriseValue $its, User $by): EnterpriseValue
    {
        return $this->write($of, $as, new Amount($its->amount_from, $its->amount_to, $its->money(), $its->cost, $its->from_day->toDateString(), $its->until_day->toDateString(), ['by' => $its->ground['by'] ?? Amount::PERSON, 'value' => (int) $its->id], $its->beside, null), $by);
    }
}
