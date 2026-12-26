<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** Something damaged, faulty, wrong, expired or short. */
class FabricDefect extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_defects';
}
