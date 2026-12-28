<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** A campaign, a set or an ad as it is now. What its budget was stands in its records. */
class FabricCampaign extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_campaigns';
}
