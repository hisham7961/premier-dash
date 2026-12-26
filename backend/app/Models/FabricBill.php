<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** What was billed to a subscriber. Billed is not recognised. */
class FabricBill extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_bills';
}
