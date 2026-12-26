<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\APartOfAFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** One part of a payout, signed. */
class FabricPayoutItem extends Model
{
    use APartOfAFact;
    use LegalEntityScoped;

    protected $table = 'fabric_payout_items';
}
