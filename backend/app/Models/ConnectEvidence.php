<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** That a connector read something at a provider, in a trial account or a real one, and that a person looked at what came and found it right. */
class ConnectEvidence extends Model
{
    use LegalEntityScoped;

    public const SANDBOX = 'sandbox';

    public const LIVE = 'live';

    public const KINDS = [self::SANDBOX, self::LIVE];

    protected $table = 'connect_evidence';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['manifest_version' => 'integer', 'rows' => 'integer', 'seen_at' => 'immutable_datetime', 'confirmed_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<ConnectAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(ConnectAccount::class, 'connect_account_id');
    }

    /** @return BelongsTo<User, $this> */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by')->withTrashed();
    }
}
