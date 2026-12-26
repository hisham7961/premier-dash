<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Something sent back, given back or cancelled at a store. */
class FabricReturn extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_returns';

    /** @return HasMany<FabricReturnLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(FabricReturnLine::class, 'parent_id');
    }
}
