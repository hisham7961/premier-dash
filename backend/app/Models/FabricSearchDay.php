<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** How a page was found in a search on a day. */
class FabricSearchDay extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_search_days';
}
