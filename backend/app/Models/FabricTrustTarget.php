<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What is expected of one dataset of a company: from which day on everything should be here, how much of it, and how old it
 * may be. Proposed by one person and approved by another, in versions.
 */
class FabricTrustTarget extends Model
{
    use LegalEntityScoped;

    public const PROPOSED = 'proposed';

    /** Approved by somebody else than who proposed it. */
    public const STANDS = 'stands';

    public const REFUSED = 'refused';

    /** Taken back before anybody answered. */
    public const WITHDRAWN = 'withdrawn';

    public const STATES = [self::PROPOSED, self::STANDS, self::REFUSED, self::WITHDRAWN];

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return ['version' => 'integer', 'whole_from' => 'immutable_date', 'fresh_minutes' => 'integer', 'approval_id' => 'integer', 'proposed_by' => 'integer', 'decided_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function proposedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
