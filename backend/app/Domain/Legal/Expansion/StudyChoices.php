<?php

declare(strict_types=1);

namespace App\Domain\Legal\Expansion;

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
     * @return list<array{value: string, label: string}>
     */
    public static function activities(): array
    {
        $named = [];

        foreach (ExpansionFact::query()->where('dimension', ExpansionDimension::PERMITTED_ACTIVITIES)->get(['applicability']) as $fact) {
            foreach ((array) ($fact->conditions()['activities'] ?? []) as $activity) {
                if (is_string($activity) && trim($activity) !== '') {
                    $named[trim($activity)] = str_replace('_', ' ', trim($activity));
                }
            }
        }

        $own = LegalEntityFact::query()
            ->whereIn('fact_key', [LegalFactKey::LICENSED_ACTIVITY, LegalFactKey::ACTUAL_ACTIVITY])
            ->current()
            ->get(['id', 'fact_key', 'value']);

        foreach ($own as $fact) {
            $label = trim((string) ($fact->value['label'] ?? ''));
            $code = trim((string) ($fact->value['code'] ?? '')) ?: $label;

            if ($code !== '') {
                $named[$code] = $label ?: str_replace('_', ' ', $code);
            }
        }

        asort($named);

        return array_map(
            static fn (string|int $value, string $label): array => ['value' => (string) $value, 'label' => $label],
            array_keys($named),
            $named,
        );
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
