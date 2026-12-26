<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** One measure of use on a day. */
class FabricUsageDay extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_usage_days';
}
