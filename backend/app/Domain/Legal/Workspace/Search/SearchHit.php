<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace\Search;

use App\Domain\Legal\RecordPage;
use App\Models\LegalEntity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Enough to recognise a legal record and go to it: its name, what it stands beside and when. No figure
 * and no word of what it says.
 */
final class SearchHit
{
    /**
     * @param  list<string|null>  $beside  what tells it from another of the same name: whose it is, where, on which register
     * @param  string|null  $to  its address, where the record cannot say it by itself
     * @return array{id: int, title: string, subtitle: ?string, date: ?string, status: ?string, company_id: ?int, legal_entity_id: ?int, to: ?string}
     */
    public static function of(
        Model $row,
        ?string $title,
        array $beside = [],
        ?string $date = null,
        ?string $status = null,
        ?int $entity = null,
        ?int $company = null,
        ?string $to = null,
    ): array {
        $beside = array_filter($beside, static fn (?string $one): bool => $one !== null && $one !== '');

        return [
            'id' => (int) $row->getKey(),
            'title' => (string) $title,
            'subtitle' => $beside === [] ? null : implode(app()->getLocale() === 'ar' ? '، ' : ', ', $beside),
            'date' => $date,
            'status' => $status,
            'company_id' => $company,
            'legal_entity_id' => $entity,
            'to' => $to ?? RecordPage::of(RecordPage::about($row), $entity),
        ];
    }

    public static function inLanguage(?string $english, ?string $arabic): string
    {
        return (string) (app()->getLocale() === 'ar' ? ($arabic ?: $english) : ($english ?: $arabic));
    }

    /** What something with a name in both languages is called: a place, an authority, a source. */
    public static function named(?Model $what): ?string
    {
        return $what === null ? null : self::inLanguage($what->getAttribute('name'), $what->getAttribute('name_ar'));
    }

    /**
     * Whose these are. Asked once for them all, and only for what this reader has in view.
     *
     * @param  Collection<int, covariant Model>  $rows
     * @return array<int, string> the names, by legal entity
     */
    public static function whose(Collection $rows): array
    {
        $numbers = $rows->pluck('legal_entity_id')->filter()->unique()->values();
        $language = app()->getLocale() === 'ar' ? 'ar' : 'en';

        return $numbers->isEmpty() ? [] : LegalEntity::query()->whereKey($numbers)->get(['id', 'name', 'name_ar', 'short_name'])
            ->mapWithKeys(static fn (LegalEntity $entity): array => [(int) $entity->id => $entity->displayName($language)])
            ->all();
    }
}
