<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An order to a supplier that is not in Odoo. */
class FabricSupply extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_supplies';

    /** @return HasMany<FabricSupplyLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(FabricSupplyLine::class, 'parent_id');
    }
}
