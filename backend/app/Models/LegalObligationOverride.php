<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A person's judgement standing in place of the one this platform worked out.
 *
 * It names what it replaced, why, who asked and under which permission, and it takes effect only
 * once the request has been approved. The worked-out status stays on the obligation and is shown
 * beside it. An override ends by itself when that status moves, because it was a judgement about a
 * situation that no longer holds.
 */
class LegalObligationOverride extends Model
{
    use LegalEntityScoped;

    public const AWAITING = 'awaiting';

    public const IN_FORCE = 'in_force';

    public const REJECTED = 'rejected';

    public const ENDED = 'ended';

    /** @var list<string> */
    public const STATES = [self::AWAITING, self::IN_FORCE, self::REJECTED, self::ENDED];

    /** @var list<string> */
    public const LIVE = [self::AWAITING, self::IN_FORCE];

    /**
     * What an override may say. Compliant takes evidence and not applicable takes a rule, so neither
     * is here.
     *
     * @var list<string>
     */
    public const REACHABLE = [
        LegalObligation::PENDING, LegalObligation::AT_RISK, LegalObligation::NON_COMPLIANT,
        LegalObligation::UNKNOWN, LegalObligation::UNDER_REVIEW,
    ];

    public const STATUS_MOVED = 'the_worked_out_status_moved';

    public const TIME_RAN_OUT = 'its_date_passed';

    public const TAKEN_BACK = 'taken_back';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'decided_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
            'until' => 'date',
        ];
    }

    public function obligation(): BelongsTo
    {
        return $this->belongsTo(LegalObligation::class, 'legal_obligation_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'overridden_by_user_id')->withTrashed();
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }
}
