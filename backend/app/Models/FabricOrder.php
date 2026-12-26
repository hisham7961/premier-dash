<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One order as a store told it. Ordered is not paid and not invoiced. */
class FabricOrder extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_orders';

    /** @return HasMany<FabricOrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(FabricOrderLine::class, 'parent_id');
    }
}
