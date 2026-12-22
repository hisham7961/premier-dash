<?php

declare(strict_types=1);

namespace App\Domain\Legal\Profile;

use App\Domain\Access\CompanyContext;
use App\Domain\Legal\LegalEntityDirectory;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use Illuminate\Support\Collection;

/**
 * Entities, and companies in the ERP, that may already be the company somebody is about to record.
 *
 * Asked before saving, because a second record of a real company is hard to undo once obligations
 * hang from both. A candidate is a question for a person: two companies can share a name, and one
 * company's name is written with its legal form in one place and without it in another.
 *
 * Read under the reader's own scopes, so it can only point at what they could have found.
 */
final class IdentityConflicts
{
    /**
     * @param  array<string, mixed>  $given
     * @return list<array{kind: string, id: int, name: ?string, name_ar: ?string, company_ids: list<int>, because: list<string>}>
     */
    public static function for(array $given, ?int $except = null): array
    {
        $country = strtoupper(trim((string) ($given['country_code'] ?? '')));
        $number = self::plain($given['registration_number'] ?? null);
        $names = array_values(array_filter([$given['name'] ?? null, $given['name_ar'] ?? null], static fn (mixed $name): bool => self::plain($name) !== ''));

        if ($number === '' && $names === []) {
            return [];
        }

        // The Odoo companies of the reader's that each entity is read through.
        $through = LegalEntityCompany::query()
            ->where('link_state', LegalEntityCompany::VERIFIED)
            ->whereIn('company_id', app(CompanyContext::class)->grantedIds())
            ->orderBy('id')->get(['legal_entity_id', 'company_id'])
            ->groupBy('legal_entity_id');

        $entities = LegalEntity::query()
            ->when($except !== null, static fn ($query) => $query->whereKeyNot($except))
            ->orderBy('id')->get()
            ->map(static fn (LegalEntity $entity): array => [
                'kind' => 'entity',
                'id' => (int) $entity->id,
                'name' => $entity->name,
                'name_ar' => $entity->name_ar,
                'company_ids' => collect($through->get($entity->id))->pluck('company_id')->map(intval(...))->all(),
                'because' => array_values(array_filter([
                    $number !== '' && self::plain($entity->registration_number) === $number
                        && ($country === '' || $entity->country_code === $country) ? 'same_number' : null,
                    self::likeness($names, [$entity->name, $entity->name_ar, $entity->short_name]),
                ])),
            ]);

        return $entities->concat(self::companies($names))
            ->filter(static fn (array $candidate): bool => $candidate['because'] !== [])
            ->values()->all();
    }

    /**
     * The entity already holding this number, where the reader may see it, or null.
     *
     * @param  array<string, mixed>  $given
     * @return array{id: int, name: string, name_ar: ?string}|null
     */
    public static function holding(array $given, ?int $except = null): ?array
    {
        $current = $except === null ? null : LegalEntity::query()->whereKey($except)->first();
        $number = trim((string) ($given['registration_number'] ?? $current?->registration_number ?? ''));
        $country = strtoupper(trim((string) ($given['country_code'] ?? $current?->country_code ?? '')));

        $holder = LegalEntity::query()
            ->where('registration_number', $number)
            ->where('country_code', $country)
            ->when($except !== null, static fn ($query) => $query->whereKeyNot($except))
            ->orderBy('id')->first();

        return $holder === null ? null : ['id' => (int) $holder->id, 'name' => (string) $holder->name, 'name_ar' => $holder->name_ar];
    }

    /**
     * Companies in the ERP of the same name that no entity claims yet.
     *
     * Linking one is how such a company is brought in. Recording it by hand beside the ERP's own
     * copy leaves its books with nobody.
     *
     * @param  list<mixed>  $names
     * @return Collection<int, array{kind: string, id: int, name: ?string, name_ar: ?string, company_ids: list<int>, because: list<string>}>
     */
    private static function companies(array $names): Collection
    {
        if ($names === []) {
            return collect();
        }

        return Company::query()
            ->whereIn('id', app(LegalEntityDirectory::class)->unclaimed(app(CompanyContext::class)->grantedIds()))
            ->orderBy('id')->get()
            ->map(static fn (Company $company): array => [
                'kind' => 'company',
                'id' => (int) $company->id,
                'name' => $company->displayName(),
                'name_ar' => null,
                'company_ids' => [(int) $company->id],
                'because' => array_values(array_filter([self::likeness($names, [$company->name, $company->display_name_override, $company->legal_name])])),
            ]);
    }

    /**
     * How alike two companies' names are: the same, or one going on where the other stops after two
     * words or more.
     *
     * @param  list<mixed>  $names
     * @param  list<?string>  $theirs
     */
    private static function likeness(array $names, array $theirs): ?string
    {
        $found = null;

        foreach ($names as $name) {
            foreach ($theirs as $their) {
                if (self::plain($their) === '') {
                    continue;
                }

                if (self::plain($name) === self::plain($their)) {
                    return 'same_name';
                }

                [$one, $other] = [self::words($name), self::words($their)];
                $shorter = min(count($one), count($other));

                if ($shorter > 1 && array_slice($one, 0, $shorter) === array_slice($other, 0, $shorter)) {
                    $found = 'similar_name';
                }
            }
        }

        return $found;
    }

    /** @return list<string> */
    private static function words(mixed $value): array
    {
        return preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower((string) $value), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /** As it is compared: letters and figures only, so a comma or a full stop makes no new company. */
    private static function plain(mixed $value): string
    {
        return implode('', self::words($value));
    }
}
