<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line for each time something was changed of an account: what, by whom, from which state to which. It is only ever added to and holds no secret. */
class ConnectChange extends Model
{
    use LegalEntityScoped;

    public const WHAT = ['drafted', 'settings_changed', 'secret_given', 'secret_taken_back', 'right_ended', 'right_too_wide', 'sources_looked_for', 'source_given', 'source_given_back', 'source_says_otherwise', 'door_made', 'door_secret_changed', 'door_paused', 'door_opened', 'door_closed',
        'tested', 'activated', 'paused', 'resumed', 'right_renewed', 'right_beyond', 'rights_allowed', 'version_moved', 'version_back', 'disconnected', 'retired', 'proof_confirmed', 'budget_proposed', 'budget_approved', 'budget_ended'];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['facts' => 'array', 'at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<ConnectAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(ConnectAccount::class, 'connect_account_id');
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'by')->withTrashed();
    }
}
