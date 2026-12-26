<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** A milestone, an issue, a change, a run or a release of a project. Nobody is named. */
class FabricWorkItem extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_work_items';
}
