<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Support\Figures;
use App\Models\TaxTreatyVersion;
use Carbon\CarbonImmutable;

/**
 * The treaty texts a scenario was last answered under, read again each time it is opened.
 *
 * {@see PinnedRuleVersions} for the other half of the law: a text replaced or withdrawn since would
 * change the answer under the same heading, so the scenario stops and says which one it was.
 */
final class PinnedTreaties
{
    private const CODE = 'a_pinned_treaty_version_no_longer_governs';

    /**
     * @param  mixed  $stored  the raw `pinned_treaty_versions` column, trusted no further than read
     * @return list<array{code: string, en: string, ar: string, treaties: list<array{treaty_version_id: int, title: string|null, title_ar: string|null, version: string|null}>}>
     */
    public function problemsWith(mixed $stored, CarbonImmutable $day): array
    {
        $ids = array_values(array_filter(array_map(intval(...), is_array($stored) ? $stored : [])));
        $gone = $ids === [] ? [] : array_values(array_diff($ids, TaxTreatyVersion::query()->governingOn($day)->whereKey($ids)->pluck('id')->map(intval(...))->all()));

        if ($gone === []) {
            return [];
        }

        $held = TaxTreatyVersion::query()->with('treaty')->whereKey($gone)->get()->keyBy('id');
        $named = array_map(static fn (int $id): array => [
            'treaty_version_id' => $id,
            'title' => $held->get($id)?->treaty?->title,
            'title_ar' => $held->get($id)?->treaty?->title_ar,
            'version' => $held->get($id)?->version_label,
        ], $gone);

        $said = static fn (string $locale, string $title): string => trans('legal.scenario_stopped.treaty', [
            'date' => Figures::inline($day->toDateString()),
            'treaties' => implode($locale === 'ar' ? '، ' : ', ', array_map(static fn (array $one): string => Figures::name((string) $one[$title]), $named)),
        ], $locale);

        return [['code' => self::CODE, 'en' => $said('en', 'title'), 'ar' => $said('ar', 'title_ar'), 'treaties' => $named]];
    }
}
