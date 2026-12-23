<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What an adviser needs from the business: something done, or a paper or a figure that is missing.
 *
 * The work it makes is a task on the one board, which is where whoever has to do it sees it. This
 * row is the question and its answer.
 */
class LegalAdviceRequest extends Model
{
    use LegalEntityScoped;

    public const TASK = 'task';

    public const MISSING_DATA = 'missing_data';

    /** @var list<string> */
    public const KINDS = [self::TASK, self::MISSING_DATA];

    public const OPEN = 'open';

    public const ANSWERED = 'answered';

    public const CLOSED = 'closed';

    public const WITHDRAWN = 'withdrawn';

    /** Still between the two of them. */
    public const LIVE = [self::OPEN, self::ANSWERED];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['needed_on' => 'immutable_date', 'answered_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function engagement(): BelongsTo
    {
        return $this->belongsTo(UserLegalEntityAccess::class, 'engagement_id');
    }

    public function askedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by')->withTrashed();
    }

    public function askedOf(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_of')->withTrashed();
    }

    public function answeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by')->withTrashed();
    }

    /** The closing that waits for the answer, where somebody said that one does. */
    public function closing(): BelongsTo
    {
        return $this->belongsTo(ClosingPeriod::class, 'closing_period_id');
    }

    public function answerDocument(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'answer_document_id');
    }

    public function isOpen(): bool
    {
        return $this->state === self::OPEN;
    }

    /** @param  Builder<LegalAdviceRequest>  $query */
    public function scopeLive(Builder $query): Builder
    {
        return $query->whereIn('state', self::LIVE);
    }
}
