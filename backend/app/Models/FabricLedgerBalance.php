<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** What stood on one account of the books of another program on a day. */
class FabricLedgerBalance extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_ledger_balances';
}
