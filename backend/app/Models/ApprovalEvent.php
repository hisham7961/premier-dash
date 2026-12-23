<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What happened to an approval, in order, including the attempts that were refused.
 *
 * The refusals are the point. An approval's own columns record the decision that stands; they
 * cannot record the four attempts to consume it that came after it was spent, or the decision
 * somebody tried to make on a payload that had changed underneath them. §29 asks for "approval
 * replay" and "repeated external action attempts" to be tested, and a test can only assert on
 * something that was written down.
 *
 * This table is deliberately not scoped. It carries no company fact of its own — only an approval
 * id, an action and a timestamp — and every read of it goes through its parent, which is scoped.
 * Scoping it on a denormalised copy of the parent's company would add a second place for the two
 * to disagree.
 */
class ApprovalEvent extends Model
{
    public const REQUESTED = 'requested';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const WITHDRAWN = 'withdrawn';

    public const SUPERSEDED = 'superseded';

    public const CONSUMED = 'consumed';

    /** An attempt that was turned down. The note says why. */
    public const REFUSED = 'refused';

    /** Given, and taken back afterwards. The approval itself still says that it was given. */
    public const TAKEN_BACK = 'taken_back';

    public const ACTIONS = [
        self::REQUESTED,
        self::APPROVED,
        self::REJECTED,
        self::WITHDRAWN,
        self::SUPERSEDED,
        self::CONSUMED,
        self::REFUSED,
        self::TAKEN_BACK,
    ];

    public $timestamps = false;

    protected $fillable = [
        'approval_id',
        'action',
        'from_status',
        'to_status',
        'payload_digest',
        'actor_id',
        'note',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'approval_id' => 'integer',
            'actor_id' => 'integer',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id')->withTrashed();
    }
}
