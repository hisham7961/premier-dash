<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One run of every check over one company's books, and what is left of it to do.
 *
 * It is opened with all of its work written down and settled a few checks at a time, so it can stop
 * anywhere and be picked up from there. Only `BooksSweep` in the audit domain writes one.
 */
final class BooksAuditSweep extends Model
{
    use CompanyScoped;

    /** The current month and the twelve before it: what the daily run looks at. */
    public const RECENT = 'recent';

    /** As far back as somebody asked, a calendar year at a time. */
    public const HISTORY = 'history';

    /** @var list<string> */
    public const SPANS = [self::RECENT, self::HISTORY];

    public const OPEN = 'open';

    public const COMPLETE = 'complete';

    /** Stopped before the end. What it never reached stays `not_attempted`. */
    public const ABANDONED = 'abandoned';

    /** @var list<string> */
    public const STATES = [self::OPEN, self::COMPLETE, self::ABANDONED];

    // ─── Why it begins where it does ───

    public const USUAL_WINDOW = 'usual_window';

    public const CHOSEN_DATE = 'chosen_date';

    public const FORMATION = 'formation';

    public const EARLIEST_RECORD = 'earliest_record';

    /** @var list<string> */
    public const STARTS = [self::USUAL_WINDOW, self::CHOSEN_DATE, self::FORMATION, self::EARLIEST_RECORD];

    protected $guarded = ['id'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function units(): HasMany
    {
        return $this->hasMany(BooksAuditUnit::class);
    }

    public function isOpen(): bool
    {
        return (string) $this->state === self::OPEN;
    }

    /** @return list<int> */
    public function besideCompanyIds(): array
    {
        return array_map(intval(...), $this->beside_company_ids ?? []);
    }

    /** @param  Builder<BooksAuditSweep>  $query */
    public function scopeComplete(Builder $query, string $span): Builder
    {
        return $query->where('span', $span)->where('state', self::COMPLETE);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'covers_from' => 'date',
            'covers_to' => 'date',
            'earliest_record' => 'date',
            'beside_company_ids' => 'array',
            'opened_at' => 'datetime',
            'last_advanced_at' => 'datetime',
            'finished_at' => 'datetime',
            'new_since' => 'datetime',
        ];
    }
}
