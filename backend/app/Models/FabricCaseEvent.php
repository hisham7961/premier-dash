<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** One step of one case of a process. */
class FabricCaseEvent extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_case_events';
}
