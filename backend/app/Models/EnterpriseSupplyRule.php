<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a company says of its suppliers, bills and stores, in versions: how much each part of a score counts, how a kind of
 * bill is shared out, what a store holds.
 */
class EnterpriseSupplyRule extends Model
{
    use LegalEntityScoped;

    public const SCORE = 'score';

    public const DIVIDING = 'dividing';

    public const STORE = 'store';

    public const KINDS = [self::SCORE, self::DIVIDING, self::STORE];

    public const PROPOSED = 'proposed';

    public const HOLDS = 'holds';

    public const REFUSED = 'refused';

    public const WITHDRAWN = 'withdrawn';

    public const ENDED = 'ended';

    public const STATES = [self::PROPOSED, self::HOLDS, self::REFUSED, self::WITHDRAWN, self::ENDED];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return ['version' => 'integer', 'says' => 'array', 'approval_id' => 'integer', 'proposed_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime'];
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
