<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\APartOfAFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** One line of an entry: an account and what was put on it. */
class FabricLedgerLine extends Model
{
    use APartOfAFact;
    use LegalEntityScoped;

    protected $table = 'fabric_ledger_lines';
}
