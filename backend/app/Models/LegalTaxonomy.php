<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PublishedByAuthority;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One version of a taxonomy an authority publishes, and what each figure here is called in it.
 *
 * The mapping belongs to the version. Another version starts with none, because a concept that kept
 * its name may have changed its meaning.
 */
class LegalTaxonomy extends Model
{
    use PublishedByAuthority;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return $this->publishedCasts();
    }

    /** @return HasMany<LegalTaxonomyFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(LegalTaxonomyFile::class, 'taxonomy_id')->orderBy('path');
    }

    /** @return HasMany<LegalTaxonomyMapping, $this> */
    public function mappings(): HasMany
    {
        return $this->hasMany(LegalTaxonomyMapping::class, 'taxonomy_id')->orderBy('figure');
    }

    public function definition(): array
    {
        return [
            'entry_point' => (string) $this->entry_point,
            'files' => $this->files()->pluck('sha256', 'path')->all(),
            'mappings' => $this->mappings()->get()
                ->map(static fn (LegalTaxonomyMapping $mapping): array => $mapping->meaning())
                ->all(),
        ];
    }
}
