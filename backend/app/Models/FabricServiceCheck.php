<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** How long a service was up, down and watched on a day. What was not watched is neither. */
class FabricServiceCheck extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_service_checks';
}
