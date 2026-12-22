<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One check over one stretch of a run: what it said, or that nobody has asked it yet.
 *
 * The counts are the check's own and exact. They are read through the check's permission, like the
 * findings themselves.
 */
final class BooksAuditUnit extends Model
{
    use CompanyScoped;

    public const NOT_ATTEMPTED = 'not_attempted';

    public const CLEAN = 'clean';

    public const FOUND = 'found';

    public const NOT_CHECKED = 'not_checked';

    /** @var list<string> */
    public const STATES = [self::NOT_ATTEMPTED, self::CLEAN, self::FOUND, self::NOT_CHECKED];

    protected $guarded = ['id'];

    public function sweep(): BelongsTo
    {
        return $this->belongsTo(BooksAuditSweep::class, 'books_audit_sweep_id');
    }

    /** How the check worked when it looked at this stretch. */
    public function how(): BelongsTo
    {
        return $this->belongsTo(BooksAuditMethod::class, 'books_audit_method_id');
    }

    /**
     * Whether this is a second look at months before the run's own, taken because something the run
     * no longer found had been about those months too. It is no part of what the run says it covers.
     */
    public function isBefore(BooksAuditSweep $sweep): bool
    {
        return $this->ends_on->lessThan($sweep->covers_from);
    }

    /** @param  Builder<BooksAuditUnit>  $query  the checks a run was opened to make, and no second look */
    public function scopeAskedBy(Builder $query, BooksAuditSweep $sweep): Builder
    {
        return $query->where('books_audit_sweep_id', $sweep->id)->where('ends_on', '>=', $sweep->covers_from->toDateString());
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'attempts' => 'integer',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'examined' => 'integer',
            'affected' => 'integer',
            'evidence_capped' => 'boolean',
            'conditions' => 'array',
            'unjudged' => 'array',
            'affected_periods' => 'array',
            'settled_at' => 'datetime',
        ];
    }
}
