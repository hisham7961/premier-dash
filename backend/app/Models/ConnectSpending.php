<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What the questions of a month to one account come to by the price its connector names. Worked out, and never what was billed. */
class ConnectSpending extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['month' => 'immutable_date', 'questions' => 'integer', 'amount' => 'decimal:6'];
    }

    /** @return BelongsTo<ConnectAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(ConnectAccount::class, 'connect_account_id');
    }
}
