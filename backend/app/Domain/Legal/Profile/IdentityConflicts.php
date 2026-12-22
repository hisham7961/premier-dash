<?php

declare(strict_types=1);

namespace App\Domain\Legal\Profile;

use App\Domain\Access\CompanyContext;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use Illuminate\Support\Collection;

/**
 * Entities, and companies in the ERP, that may already be the company somebody is about to record.
 *
 * Asked before saving, because a second record of a real company is hard to undo once obligations
 * hang from both. A candidate is a question for a person: two companies can share a name.
 *
 * Read under the reader's own scopes, so it can only point at what they could have found.
 */
final class IdentityConflicts
{
    /**
     * @param  array<string, mixed>  $given
     * @return list<array{kind: string, id: int, name: ?string, name_ar: ?string, because: list<string>}>
     */
    public static function for(array $given, ?int $except = null): array
    {
        $country = strtoupper(trim((string) ($given['country_code'] ?? '')));
        $number = self::plain($given['registration_number'] ?? null);
        $names = array_values(array_filter([self::plain($given['name'] ?? null), self::plain($given['name_ar'] ?? null)]));

        if ($number === '' && $names === []) {
            return [];
        }

        $entities = LegalEntity::query()
            ->when($except !== null, static fn ($query) => $query->whereKeyNot($except))
            ->orderBy('id')->get()
            ->map(static fn (LegalEntity $entity): array => [
                'kind' => 'entity',
                'id' => (int) $entity->id,
                'name' => $entity->name,
                'name_ar' => $entity->name_ar,
                'because' => array_values(array_filter([
                    $number !== '' && self::plain($entity->registration_number) === $number
                        && ($country === '' || $entity->country_code === $country) ? 'same_number' : null,
                    self::sharesAName($names, [$entity->name, $entity->name_ar, $entity->short_name]) ? 'same_name' : null,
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
     * @return array{id: int, name: string}|null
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

        return $holder === null ? null : ['id' => (int) $holder->id, 'name' => (string) $holder->name];
    }

    /**
     * Companies in the ERP of the same name that no entity claims yet.
     *
     * Linking one is how such a company is brought in. Recording it by hand beside the ERP's own
     * copy leaves its books with nobody.
     *
     * @param  list<string>  $names
     * @return Collection<int, array{kind: string, id: int, name: ?string, name_ar: ?string, because: list<string>}>
     */
    private static function companies(array $names): Collection
    {
        if ($names === []) {
            return collect();
        }

        $claimed = LegalEntityCompany::query()->live()->pluck('company_id')->all();

        return Company::query()
            ->whereIn('id', app(CompanyContext::class)->grantedIds())
            ->whereNotIn('id', $claimed)
            ->orderBy('id')->get()
            ->map(static fn (Company $company): array => [
                'kind' => 'company',
                'id' => (int) $company->id,
                'name' => $company->displayName(),
                'name_ar' => null,
                'because' => self::sharesAName($names, [$company->name, $company->display_name_override, $company->legal_name]) ? ['same_name'] : [],
            ]);
    }

    /**
     * @param  list<string>  $names
     * @param  list<?string>  $theirs
     */
    private static function sharesAName(array $names, array $theirs): bool
    {
        return array_intersect($names, array_filter(array_map(self::plain(...), $theirs))) !== [];
    }

    /** As it is compared: letters and figures only, so a comma or a full stop makes no new company. */
    private static function plain(mixed $value): string
    {
        return mb_strtolower((string) preg_replace('/[^\p{L}\p{N}]+/u', '', (string) $value));
    }
}
