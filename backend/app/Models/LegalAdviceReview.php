<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One thing an adviser was asked to look at, and what they said of it.
 *
 * It holds which version was asked about and which version was answered. The record itself is not
 * touched by either: an obligation somebody accepted here is as open as it was, a rule somebody
 * signed is as inactive, and a return is as unfiled.
 */
class LegalAdviceReview extends Model
{
    use LegalEntityScoped;

    public const OPEN = 'open';

    public const ANSWERED = 'answered';

    public const WITHDRAWN = 'withdrawn';

    /** Read, and nothing to say against it. */
    public const REVIEWED = 'reviewed';

    /** Something in it has to be answered first. */
    public const QUERIED = 'queried';

    /** They stand behind it as it is. */
    public const ACCEPTED = 'accepted';

    /** @var list<string> */
    public const VERDICTS = [self::REVIEWED, self::QUERIED, self::ACCEPTED];

    /** Taken back with the engagement it was put under. One a person took back names them and no reason. */
    public const ENGAGEMENT_ENDED = 'engagement_ended';

    /** Taken back because the engagement that stands now does not open what it is about. */
    public const NOT_OPENED = 'not_opened';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'asked_at' => 'datetime',
            'answered_at' => 'datetime',
            'withdrawn_at' => 'datetime',
            'wanted_by' => 'immutable_date',
            'subject_facts' => 'array',
            'answered_facts' => 'array',
        ];
    }

    public function engagement(): BelongsTo
    {
        return $this->belongsTo(UserLegalEntityAccess::class, 'engagement_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id')->withTrashed();
    }

    public function askedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by')->withTrashed();
    }

    public function standing(): BelongsTo
    {
        return $this->belongsTo(AdvisorStanding::class, 'standing_id');
    }

    /** Whose word it was, on the day of a signature, that the account is the adviser's own. */
    public function vouching(): BelongsTo
    {
        return $this->belongsTo(AdvisorAccountEvent::class, 'vouching_id');
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }

    public function isOpen(): bool
    {
        return $this->state === self::OPEN;
    }
}
