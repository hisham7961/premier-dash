<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\APartOfAFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** One step of a parcel. */
class FabricParcelEvent extends Model
{
    use APartOfAFact;
    use LegalEntityScoped;

    protected $table = 'fabric_parcel_events';
}
