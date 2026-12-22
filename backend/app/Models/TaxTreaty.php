<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A tax treaty and the countries it binds. Public knowledge, read by every entity.
 */
class TaxTreaty extends Model
{
    protected $guarded = ['id'];

    public function countries(): BelongsToMany
    {
        return $this->belongsToMany(Jurisdiction::class, 'tax_treaty_parties', 'tax_treaty_id', 'jurisdiction_id')
            ->withTimestamps();
    }

    public function versions(): HasMany
    {
        return $this->hasMany(TaxTreatyVersion::class, 'tax_treaty_id');
    }
}
