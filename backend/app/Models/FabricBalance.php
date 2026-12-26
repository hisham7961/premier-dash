<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** What an account held at a moment. */
class FabricBalance extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_balances';
}
