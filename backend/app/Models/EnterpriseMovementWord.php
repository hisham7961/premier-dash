<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a person says a movement of the bank was. It is a kind and never an entry, and the last one said stands. */
class EnterpriseMovementWord extends Model
{
    use LegalEntityScoped;

    public const OWN_TRANSFER = 'own_transfer';

    public const KINDS = ['customer', 'payout', 'supplier', 'salary', 'rent', 'tax', 'bank_fee', 'loan_in', 'loan_back', 'owner_in', 'owner_out', self::OWN_TRANSFER, 'exchange', 'interest', 'refund', 'cash', 'other'];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return ['said_at' => 'immutable_datetime', 'valid_to' => 'immutable_datetime'];
    }

    /** @return BelongsTo<ConnectSource, $this> */
    public function connectSource(): BelongsTo
    {
        return $this->belongsTo(ConnectSource::class, 'connect_source_id');
    }

    /** @return BelongsTo<User, $this> */
    public function saidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'said_by')->withTrashed();
    }
}
