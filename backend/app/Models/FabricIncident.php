<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** Something that went wrong with a service. */
class FabricIncident extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_incidents';
}
