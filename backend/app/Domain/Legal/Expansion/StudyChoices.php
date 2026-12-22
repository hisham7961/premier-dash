<?php

declare(strict_types=1);

namespace App\Domain\Legal\Expansion;

use App\Domain\Legal\ActivityNames;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Modules\Records\Places;
use App\Models\ExpansionFact;
use App\Models\LegalEntityFact;

/**
 * What a study may choose from: the activities somebody has already named, and the countries.
 *
 * An activity is answered only where the place was looked up for that very activity, so a form
 * offers the ones on file first. Any other may still be typed, and the comparison then says that
 * nobody has looked it up.
 */
final class StudyChoices
{
    /**
     * The reader's own companies' activities and the ones places were looked up for, each once.
     *
     * @return list<array{value: string, label: string, label_ar: string}>
     */
    public static function activities(ActivityNames $names): array
    {
        $codes = [];

        foreach (ExpansionFact::query()->where('dimension', ExpansionDimension::PERMITTED_ACTIVITIES)->get(['applicability']) as $fact) {
            $codes = [...$codes, ...(array) ($fact->conditions()['activities'] ?? [])];
        }

        $own = LegalEntityFact::query()
            ->whereIn('fact_key', [LegalFactKey::LICENSED_ACTIVITY, LegalFactKey::ACTUAL_ACTIVITY])
            ->current()
            ->get(['id', 'fact_key', 'value']);

        // One recorded without a code goes by the words it was recorded in.
        foreach ($own as $fact) {
            $codes[] = trim((string) ($fact->value['code'] ?? '')) ?: ($fact->value['label'] ?? '');
        }

        $codes = array_values(array_unique(array_filter(array_map(static fn (mixed $one): string => is_string($one) ? trim($one) : '', $codes))));
        $offered = array_map(
            static fn (string $code, array $name): array => ['value' => $code, 'label' => $name['en'], 'label_ar' => $name['ar']],
            $codes,
            ActivityNames::among($names->of($codes), $codes),
        );
        usort($offered, static fn (array $one, array $other): int => $one['label'] <=> $other['label']);

        return $offered;
    }

    /**
     * Countries only: a region is not somewhere an owner is from.
     *
     * @return list<array{value: string, label: string, label_ar: string}>
     */
    public static function countries(): array
    {
        return array_values(array_filter(
            Places::options(),
            static fn (array $place): bool => ! isset(Places::REGIONS[$place['value']]),
        ));
    }
}
