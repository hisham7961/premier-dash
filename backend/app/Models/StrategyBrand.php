<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\DecidedByAPerson;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A brand one company trades in. What it is to that company stands in its roles, and nothing else says so. */
class StrategyBrand extends Model
{
    use DecidedByAPerson;
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    protected $guarded = ['id'];

    public function roles(): HasMany
    {
        return $this->hasMany(StrategyBrandRole::class)->orderBy('id');
    }

    public function offers(): HasMany
    {
        return $this->hasMany(StrategyOffer::class);
    }

    public function assets(): HasMany
    {
        return $this->hasMany(StrategyAsset::class);
    }

    public function productBrand(): BelongsTo
    {
        return $this->belongsTo(ProductBrand::class);
    }
}
