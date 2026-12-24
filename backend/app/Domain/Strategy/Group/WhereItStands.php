<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Group;

use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Support\Reading\Folded;
use App\Models\LegalEntity;
use Illuminate\Support\Str;

/** The markets, activities and kinds of business a company names, as far as its reader may see its profile. */
final class WhereItStands
{
    /** @return array{countries: list<string>, planned_countries: list<string>, activities: list<string>, models: list<string>, is_known: bool, withheld: list<string>} */
    public function of(LegalEntity $company, Knowledge $seen): array
    {
        $countries = static fn (string $state): array => array_values(array_unique(array_filter(array_map(
            static fn ($one): ?string => is_string($one->value['country'] ?? null) ? strtoupper($one->value['country']) : null, $seen->markets($state),
        ))));

        return [
            'countries' => $countries('present'), 'planned_countries' => $countries('planned'),
            'activities' => array_values(array_filter(array_map(static fn ($one): ?string => $one->name('en') ?? $one->name('ar'), $seen->activities()))),
            'models' => self::models($seen), 'is_known' => $seen->isWritten(), 'withheld' => $seen->withheld,
        ];
    }

    /** Two ways to write one name are one name. */
    public static function fold(string $name): string
    {
        return Str::lower(Str::squish(Folded::text($name)));
    }

    /** @return list<string> */
    private static function models(Knowledge $seen): array
    {
        foreach ($seen->identity() as $one) {
            if (in_array($one->key, ['identity:model', 'model'], true) && is_array($one->value)) {
                return array_values(array_filter($one->value['codes'] ?? [], is_string(...)));
            }
        }

        return [];
    }
}
