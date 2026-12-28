<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Something work or money of a company hangs on: a process, a service, a payer, a role. Proposed by the center, said by a person. */
class EnterpriseEssential extends Model
{
    use LegalEntityScoped;

    public const PROCESS = 'process';

    public const KINDS = ['process', 'service', 'supplier', 'payer', 'carrier', 'store', 'cloud', 'app', 'connection', 'role'];

    public const PROPOSED = 'proposed';

    public const STANDS = 'stands';

    public const DROPPED = 'dropped';

    public const STATES = [self::PROPOSED, self::STANDS, self::DROPPED];

    public const WEIGHTS = ['critical', 'important', 'helpful'];

    public const SHARES_OF = ['sales', 'payments', 'parcels', 'purchases', 'work'];

    public const FIGURE = 'figure';

    public const SAID = 'said';

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return ['share_from' => 'immutable_date', 'share_to' => 'immutable_date', 'is_share_estimated' => 'boolean', 'bears_minutes' => 'integer', 'lock_version' => 'integer', 'decided_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<ConnectSource, $this> */
    public function connectSource(): BelongsTo
    {
        return $this->belongsTo(ConnectSource::class, 'connect_source_id');
    }

    /** @return BelongsTo<LegalRisk, $this> */
    public function legalRisk(): BelongsTo
    {
        return $this->belongsTo(LegalRisk::class);
    }

    /** @return HasMany<EnterpriseRecoveryPlan, $this> */
    public function plans(): HasMany
    {
        return $this->hasMany(EnterpriseRecoveryPlan::class, 'essential_id');
    }

    /** @return BelongsTo<User, $this> */
    public function shareSaidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'share_said_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function bearsSaidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'bears_said_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
