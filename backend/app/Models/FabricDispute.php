<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** A payment somebody contests. */
class FabricDispute extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_disputes';
}
