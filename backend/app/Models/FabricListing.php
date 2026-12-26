<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** One thing a store or a marketplace offers, with its price now. What it cost before stands in its records. */
class FabricListing extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_listings';
}
