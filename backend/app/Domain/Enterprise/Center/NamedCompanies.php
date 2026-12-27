<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Center;

use App\Domain\Access\LegalEntityContext;
use App\Models\LegalEntity;
use Illuminate\Support\Collection;

/** The companies a page is about, by their number and in its order. The door, the page, its choices and its parts all ask for them, and read them once. */
final class NamedCompanies
{
    /**
     * @param  array<int, int>  $companies
     * @return Collection<int, LegalEntity> without those that are not in view
     */
    public static function of(array $companies): Collection
    {
        sort($companies);

        return app(LegalEntityContext::class)->once('companies '.implode(',', $companies), static fn (): Collection => LegalEntity::query()->whereKey($companies)->orderBy('id')->get()->toBase()->keyBy('id'));
    }
}
