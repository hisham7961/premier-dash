<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What asking one account may cost in a month: proposed by one person, approved by another, in versions. */
class ConnectBudget extends Model
{
    use LegalEntityScoped;

    public const PROPOSED = 'proposed';

    public const APPROVED = 'approved';

    public const REFUSED = 'refused';

    public const ENDED = 'ended';

    public const STATES = [self::PROPOSED, self::APPROVED, self::REFUSED, self::ENDED];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'amount' => 'decimal:2', 'proposed_at' => 'immutable_datetime', 'approved_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<ConnectAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(ConnectAccount::class, 'connect_account_id');
    }

    /** @return BelongsTo<User, $this> */
    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }
}
