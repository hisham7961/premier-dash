<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What difference a company lets pass in one kind of case, or up to which amount one person alone may accept one
 * (`by_hand`). Proposed by one, approved by another, and ended by the next version.
 */
class FabricCaseRule extends Model
{
    use LegalEntityScoped;

    public const BY_HAND = 'by_hand';

    public const PROPOSED = 'proposed';

    public const APPROVED = 'approved';

    public const REFUSED = 'refused';

    public const ENDED = 'ended';

    public const STATES = [self::PROPOSED, self::APPROVED, self::REFUSED, self::ENDED];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return ['version' => 'integer', 'approval_id' => 'integer', 'proposed_at' => 'immutable_datetime', 'approved_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function proposedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }
}
