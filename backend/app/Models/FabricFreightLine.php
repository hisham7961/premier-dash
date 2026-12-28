<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\APartOfAFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** What is in a consignment. */
class FabricFreightLine extends Model
{
    use APartOfAFact;
    use LegalEntityScoped;

    protected $table = 'fabric_freight_lines';
}
