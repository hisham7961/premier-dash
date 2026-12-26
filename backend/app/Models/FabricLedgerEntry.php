<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** One entry of the journal of another program. */
class FabricLedgerEntry extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_ledger_entries';
}
