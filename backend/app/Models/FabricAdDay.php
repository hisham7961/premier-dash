<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** What an ad cost and reached on a day. */
class FabricAdDay extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_ad_days';

    /** @return HasMany<FabricAdClaim, $this> */
    public function claims(): HasMany
    {
        return $this->hasMany(FabricAdClaim::class, 'parent_id');
    }
}
