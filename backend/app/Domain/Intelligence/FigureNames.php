<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

/**
 * What a figure is called in both languages, by the id another part of the product names it with.
 *
 * A name is no figure, so it is given whoever asks, and whether or not the business of the companies in
 * view has any use for the figure.
 */
final class FigureNames
{
    /**
     * @return array{en: string, ar: string}|null null for an id the registry does not hold, or no longer
     */
    public static function of(string $id): ?array
    {
        if (! MetricRegistry::has($id)) {
            return null;
        }

        $metric = MetricRegistry::get($id);

        return ['en' => $metric->label, 'ar' => $metric->labelAr];
    }

    /**
     * Several of them in the order given, each once, and none that has no name.
     *
     * @param  list<string>  $ids
     * @return list<array{key: string, name: string, name_ar: string}>
     */
    public static function listed(array $ids): array
    {
        $named = [];

        foreach (array_unique($ids) as $id) {
            $name = self::of($id);

            if ($name !== null) {
                $named[] = ['key' => $id, 'name' => $name['en'], 'name_ar' => $name['ar']];
            }
        }

        return $named;
    }
}
