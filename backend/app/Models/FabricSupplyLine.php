<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\APartOfAFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** One line of an order to a supplier. */
class FabricSupplyLine extends Model
{
    use APartOfAFact;
    use LegalEntityScoped;

    protected $table = 'fabric_supply_lines';
}
