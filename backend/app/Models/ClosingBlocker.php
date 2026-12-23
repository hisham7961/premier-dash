<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\KeptOverOneBook;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry in the register of financial data the accountant needs and does not have — V4 §12 R12.7.
 *
 * ## There is no amount column, and there never will be
 *
 * R12.7's acceptance says "a test asserting a missing amount is never rendered as 0". The only way
 * to make that true of the schema rather than of a presenter is to hold no amount at all: a nullable
 * `amount` would be filled with nought by the first screen that wanted a total, and the register
 * would start reporting the value of data nobody has. What a row carries instead is *what* is
 * missing, *what it affects*, *who it was asked of*, and *when it is due* — which is what §12's
 * closing sentence asks for, namely the data the chartered accountant will need before the deadline.
 *
 * ## Who has it
 *
 * A bank or a supplier is written here, in `requested_from`. A colleague is not: what is asked of one
 * is a task on their list, and the task says who has it, also after it was handed on.
 *
 * ## `blocking` defaults to true
 *
 * An open entry holds readiness away from ready unless somebody has deliberately said it does not.
 * The default is the requirement: R12.7 says an unanswered blocking entry holds readiness back
 * "instead of being counted as zero", so the safe reading has to be what a caller gets by saying
 * nothing about it.
 *
 * ## `withdrawn` is not `answered`
 *
 * Withdrawing says the entry should not have been raised. Answering says the data arrived, and the
 * CHECK constraint insists an answered row name who answered and what came back. A single
 * "resolved" status covering both would let an entry be cleared with nothing behind it, which is
 * precisely the move that turns a blocked close into a ready one.
 */
class ClosingBlocker extends Model
{
    use CompanyScoped;
    use KeptOverOneBook;

    /** Raised, and nothing has come back. */
    public const OPEN = 'open';

    /** The data arrived. Who said so and what they said are on the row. */
    public const ANSWERED = 'answered';

    /** Should not have been raised. Kept, not deleted: the register records what was asked. */
    public const WITHDRAWN = 'withdrawn';

    /** @var list<string> */
    public const STATUSES = [self::OPEN, self::ANSWERED, self::WITHDRAWN];

    protected $table = 'legal_closing_blockers';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'due_on' => 'date',
            'blocking' => 'boolean',
            'raised_at' => 'datetime',
            'answered_at' => 'datetime',
        ];
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(ClosingPeriod::class, 'closing_period_id');
    }

    public function raiser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'raised_by')->withTrashed();
    }

    public function answerer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by')->withTrashed();
    }

    public function scopeOutstanding(Builder $query): Builder
    {
        return $query->where('status', '=', self::OPEN);
    }

    /** Still waited for. Whoever was asked has it on their list until it is not. */
    public function isOpen(): bool
    {
        return $this->status === self::OPEN;
    }

    /** An open entry that was declared to hold the close back. */
    public function holdsTheCloseBack(): bool
    {
        return $this->status === self::OPEN && $this->blocking === true;
    }
}
