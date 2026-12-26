<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One consignment from abroad. */
class FabricFreight extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_freights';

    /** @return HasMany<FabricFreightLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(FabricFreightLine::class, 'parent_id');
    }

    /** @return HasMany<FabricFreightCost, $this> */
    public function costs(): HasMany
    {
        return $this->hasMany(FabricFreightCost::class, 'parent_id');
    }
}
