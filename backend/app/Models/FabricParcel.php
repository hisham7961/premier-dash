<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One parcel at a carrier. */
class FabricParcel extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_parcels';

    /** @return HasMany<FabricParcelEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(FabricParcelEvent::class, 'parent_id');
    }
}
