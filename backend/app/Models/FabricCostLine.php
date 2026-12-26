<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** What a service charges for days or a month. */
class FabricCostLine extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_cost_lines';
}
