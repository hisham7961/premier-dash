<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** A server, a domain, a licence or another thing that is rented. */
class FabricResource extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_resources';
}
