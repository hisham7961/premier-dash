<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Group;

use App\Domain\Strategy\Profile\Facts\FactShape;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Domain\Support\Reading\Folded;
use App\Models\LegalEntity;
use Illuminate\Support\Str;

/** The markets, activities and kinds of business a company names, as far as its reader may see its profile. */
final class WhereItStands
{
    /** @return array{countries: list<string>, planned_countries: list<string>, activities: list<array{name: string, name_ar: ?string}>, models: list<array{key: string, name: string, name_ar: string}>, is_known: bool, withheld: list<string>} */
    public function of(LegalEntity $company, Knowledge $seen): array
    {
        $countries = static fn (string $state): array => array_values(array_unique(array_filter(array_map(
            static fn ($one): ?string => is_string($one->value['country'] ?? null) ? strtoupper($one->value['country']) : null, $seen->markets($state),
        ))));

        return [
            'countries' => $countries('present'), 'planned_countries' => $countries('planned'),
            'activities' => array_values(array_filter(array_map(static fn ($one): ?array => ($name = $one->name('en') ?? $one->name('ar')) === null ? null : ['name' => $name, 'name_ar' => $one->name('ar')], $seen->activities()))),
            'models' => self::models($seen), 'is_known' => $seen->isWritten(), 'withheld' => $seen->withheld,
        ];
    }

    /** Two ways to write one name are one name. */
    public static function fold(string $name): string
    {
        return Str::lower(Str::squish(Folded::text($name)));
    }

    /** @return list<array{key: string, name: string, name_ar: string}> */
    private static function models(Knowledge $seen): array
    {
        foreach ($seen->identity() as $one) {
            if (in_array($one->key, ['identity:model', 'model'], true) && is_array($one->value)) {
                return array_map(
                    static fn (string $code): array => ['key' => $code, 'name' => Said::of('strategy_know.models.'.$code)->in('en'), 'name_ar' => Said::of('strategy_know.models.'.$code)->in('ar')],
                    array_values(array_intersect(FactShape::MODELS, $one->value['codes'] ?? [])),
                );
            }
        }

        return [];
    }
}
