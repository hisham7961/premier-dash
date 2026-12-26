<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** What a provider, a marketplace or a carrier hands over, as the payer says. What came is a movement at the bank. */
class FabricPayout extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_payouts';

    /** @return HasMany<FabricPayoutItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(FabricPayoutItem::class, 'parent_id');
    }
}
