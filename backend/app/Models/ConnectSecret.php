<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What an account is read with, sealed. Only the gate opens it; every answer says that there is one, since when and until when. */
class ConnectSecret extends Model
{
    use LegalEntityScoped;

    /** The short right a lasting one was exchanged for. */
    public const SHORT = 'short';

    protected $guarded = ['id'];

    protected $hidden = ['sealed'];

    protected function casts(): array
    {
        return ['sealed' => 'encrypted', 'scopes' => 'array', 'ends_at' => 'immutable_datetime', 'given_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime'];
    }

    public function isOver(): bool
    {
        return $this->ended_at !== null || ($this->ends_at !== null && $this->ends_at->isPast());
    }

    /** @return BelongsTo<ConnectAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(ConnectAccount::class, 'connect_account_id');
    }

    /** @return BelongsTo<User, $this> */
    public function giver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'given_by')->withTrashed();
    }
}
