<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** What a place held of a thing on a day. An expiry that is empty is unknown, never far away. */
class FabricStock extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_stock';
}
