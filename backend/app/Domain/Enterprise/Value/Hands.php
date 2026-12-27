<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Value;

use App\Models\EnterpriseImprovement;
use App\Models\EnterpriseImprovementStep;
use App\Models\EnterpriseValue;

/** Who had a hand in an improvement, by what was written down and not by who holds it now: to hand it over takes nobody's part in it away. */
final class Hands
{
    /** @return list<int> whoever ever led it, was given the work, carried it out or wrote what it brought, also in one that was joined to it */
    public static function inTheResult(EnterpriseImprovement $its): array
    {
        [$found, $some] = [[], EnterpriseImprovement::query()->whateverItNeeds()->where('legal_entity_id', $its->legal_entity_id)->whereKey($its->id)->get()];

        for ($seen = []; $some->isNotEmpty();) {
            $ids = $some->modelKeys();
            $seen = [...$seen, ...$ids];
            $steps = EnterpriseImprovementStep::query()->whereIn('enterprise_improvement_id', $ids)->whereIn('what', ['handed', 'assigned', 'carried_out'])->get();
            $found = [
                ...$found, ...$some->flatMap(static fn (EnterpriseImprovement $one): array => [$one->opened_by, $one->owner_id, $one->assigned_to, $one->done_by])->all(),
                ...$steps->flatMap(static fn (EnterpriseImprovementStep $one): array => [$one->with['from'] ?? null, $one->with['to'] ?? null, $one->what === 'carried_out' ? $one->made_by : null])->all(),
                ...EnterpriseValue::query()->whereIn('enterprise_improvement_id', $ids)->whereIn('kind', [EnterpriseValue::CARRIED_OUT, EnterpriseValue::MEASURED])->pluck('written_by')->all(),
            ];
            $some = EnterpriseImprovement::query()->whateverItNeeds()->where('legal_entity_id', $its->legal_entity_id)->whereIn('joined_to_id', $ids)->whereNotIn('id', $seen)->get();
        }

        return self::people($found);
    }

    /** @return list<int> whoever asked for the yes, wrote what it is thought to be worth, or has led it since that was written */
    public static function inTheQuestion(EnterpriseImprovement $its): array
    {
        $worth = EnterpriseValue::query()->where('enterprise_improvement_id', $its->id)->where('kind', EnterpriseValue::ESTIMATED)->whereNull('ended_at')->first();
        $steps = EnterpriseImprovementStep::query()->where('enterprise_improvement_id', $its->id);
        $handed = (clone $steps)->where('what', 'handed')->where('id', '>', (int) (clone $steps)->where('what', 'recommended')->max('id'))->get();

        return self::people([$its->asked_by, $its->owner_id, $worth?->written_by, ...$handed->map(static fn (EnterpriseImprovementStep $one): ?int => $one->with['from'] ?? null)->all()]);
    }

    /** @return list<int> */
    private static function people(array $some): array
    {
        return array_values(array_unique(array_map(intval(...), array_filter($some))));
    }
}
