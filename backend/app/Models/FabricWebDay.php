<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** Visits of a day by where they came from. */
class FabricWebDay extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_web_days';
}
