<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\KeptOverOneBook;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One time a period was approved, and what became of it.
 *
 * Written when the last signature it takes is given and never rewritten: how it ended is added to it
 * once. A period that is opened again, changed and approved again has two of these, and the figures
 * each was signed on are in storage under its digest.
 *
 * @property list<int> $prepared_by
 */
class ClosingVersion extends Model
{
    use CompanyScoped;
    use KeptOverOneBook;

    /** Two approvers let the period be opened again. */
    public const REOPENED = 'reopened';

    /** Somebody who signed it no longer stands behind it, or an owner took it back. */
    public const APPROVAL_TAKEN_BACK = 'approval_taken_back';

    /** What had been accepted as missing is no longer accepted. */
    public const EXCEPTION_ENDED = 'exception_ended';

    /** The books changed underneath it. */
    public const FIGURES_MOVED = 'figures_moved';

    /** From before this was kept, and the trail does not say. */
    public const NOT_RECORDED = 'not_recorded';

    /** @var list<string> */
    public const ENDINGS = [self::REOPENED, self::APPROVAL_TAKEN_BACK, self::EXCEPTION_ENDED, self::FIGURES_MOVED, self::NOT_RECORDED];

    protected $table = 'legal_closing_versions';

    protected $guarded = ['id'];

    protected $attributes = ['prepared_by' => '[]'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['number' => 'integer', 'prepared_by' => 'array', 'approved_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<ClosingPeriod, $this> */
    public function period(): BelongsTo
    {
        return $this->belongsTo(ClosingPeriod::class, 'closing_period_id');
    }

    /** @return BelongsTo<Approval, $this> */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }

    /** @return BelongsTo<Approval, $this> */
    public function secondApproval(): BelongsTo
    {
        return $this->belongsTo(Approval::class, 'second_approval_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function ender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by')->withTrashed();
    }

    public function isInForce(): bool
    {
        return $this->ended_at === null;
    }
}
