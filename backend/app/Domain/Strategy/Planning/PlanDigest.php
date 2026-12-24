<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

use App\Models\StrategyPlanVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Arr;

/** One mark over everything a version of a plan says, whoever may read which part of it. */
final class PlanDigest
{
    private const FRAME = [
        'version', 'written_on_id', 'name', 'language', 'summary', 'starts_on', 'ends_on', 'owner_id', 'countries', 'segment_keys', 'offer_keys',
        'themes', 'assumptions', 'risks', 'reasons', 'analyses', 'law_marks', 'because', 'trade_off', 'profile_version_id',
    ];

    public static function of(StrategyPlanVersion $version): string
    {
        $rows = static fn (string $part): array => $version->{$part}()->tap(static fn (Builder|Relation $rows) => $rows->whateverItNeeds())
            ->orderBy('key')->get()->map(static fn (Model $row): array => Arr::except($row->attributesToArray(), ['id', 'legal_entity_id', 'strategy_plan_version_id', 'budget_id']))->all();

        return hash('sha256', json_encode(self::inOrder([
            Arr::only($version->attributesToArray(), self::FRAME), $rows('objectives'), $rows('keyResults'), $rows('initiatives'),
        ]), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /** The database gives the names of a list back in an order of its own. */
    private static function inOrder(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        array_is_list($value) || ksort($value);

        return array_map(self::inOrder(...), $value);
    }
}
