<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** One attempt to be paid, as a payment provider told it. Captured is not settled. */
class FabricCharge extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_charges';
}
