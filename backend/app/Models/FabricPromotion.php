<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** One reduction or code of a store. */
class FabricPromotion extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_promotions';
}
