<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** One movement of a bank account. The text of the bank is sealed and read with a right of its own. */
class FabricMovement extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_movements';
}
