<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One record in a company's books that met one condition, and what became of it.
 *
 * It is open until a run that looked at the same months no longer finds it, or a person explains
 * it. An explanation answers for the amount it was written about and for no other.
 *
 * `evidence` is the row as the check wrote it, with the permission each value needs. Read it
 * through `Evidence` and never put it in an answer as it is.
 */
final class BooksAuditFinding extends Model
{
    use CompanyScoped;

    protected $guarded = ['id'];

    protected $hidden = ['evidence', 'fingerprint'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** The other side of a transaction between two of the group's own companies. */
    public function otherCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'other_company_id');
    }

    /** How it was found. */
    public function how(): BelongsTo
    {
        return $this->belongsTo(BooksAuditMethod::class, 'books_audit_method_id');
    }

    public function explainer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'explained_by')->withTrashed();
    }

    public function requests(): HasMany
    {
        return $this->hasMany(LegalAuditRemediationRequest::class);
    }

    /** Somebody said why it is as it should be, and the amount is still the one they were looking at. */
    public function isExplained(): bool
    {
        return $this->explained_at !== null && $this->amount === $this->explained_amount;
    }

    /** Still there the last time anybody looked, and explained by nobody. */
    public function isOpen(): bool
    {
        return $this->gone_at === null && ! $this->isExplained();
    }

    /** When somebody first had reason to look at it: the first time, or the time it came back. */
    public function newSince(): ?\DateTimeInterface
    {
        return $this->reopened_at ?? $this->first_seen_at;
    }

    /** @param  Builder<BooksAuditFinding>  $query */
    public function scopeStillOpen(Builder $query): Builder
    {
        return $query
            ->whereNull($this->qualifyColumn('gone_at'))
            ->where(fn (Builder $open): Builder => $open
                ->whereNull($this->qualifyColumn('explained_at'))
                ->orWhereRaw($this->qualifyColumn('explained_amount').' is distinct from '.$this->qualifyColumn('amount')));
    }

    /** @param  Builder<BooksAuditFinding>  $query */
    public function scopeExplained(Builder $query): Builder
    {
        return $query
            ->whereNull($this->qualifyColumn('gone_at'))
            ->whereNotNull($this->qualifyColumn('explained_at'))
            ->whereRaw($this->qualifyColumn('explained_amount').' is not distinct from '.$this->qualifyColumn('amount'));
    }

    /**
     * What this run found that the run before it had not: seen for the first time since, or back
     * after it had gone. Everything still open, where there was no run before.
     *
     * @param  Builder<BooksAuditFinding>  $query
     */
    public function scopeNewIn(Builder $query, BooksAuditSweep $sweep): Builder
    {
        return $query
            ->stillOpen()
            ->where($this->qualifyColumn('company_id'), $sweep->company_id)
            ->where($this->qualifyColumn('last_seen_at'), '>=', $sweep->opened_at)
            ->when($sweep->new_since !== null, fn (Builder $since): Builder => $since->whereRaw(
                'coalesce('.$this->qualifyColumn('reopened_at').', '.$this->qualifyColumn('first_seen_at').') > ?',
                [$sweep->new_since],
            ));
    }

    /**
     * What is about any of these days, or was found in one of their months.
     *
     * Both, because the days of a finding are those its amount is about, and an account found in
     * every one of six years has the amount of the last.
     *
     * @param  Builder<BooksAuditFinding>  $query
     */
    public function scopeConcerning(Builder $query, ?string $from, ?string $to): Builder
    {
        return $query->where(fn (Builder $about): Builder => $about
            ->where(fn (Builder $days): Builder => $days
                ->where($this->qualifyColumn('ends_on'), '>=', $from ?? '0001-01-01')
                ->where($this->qualifyColumn('starts_on'), '<=', $to ?? '9999-12-31'))
            ->orWhereRaw(
                'exists (select 1 from jsonb_array_elements_text('.$this->qualifyColumn('affected_periods').') as m(month) where m.month between ? and ?)',
                [substr($from ?? '0001-01-01', 0, 7), substr($to ?? '9999-12-31', 0, 7)],
            ));
    }

    /**
     * What should not wait first, and the latest of each first.
     *
     * @param  Builder<BooksAuditFinding>  $query
     */
    public function scopeWorstFirst(Builder $query, bool $byCheck = false): Builder
    {
        return $query
            ->orderByRaw("(select case m.severity when 'urgent' then 0 when 'notable' then 1 else 2 end
                from books_audit_methods m where m.id = ".$this->qualifyColumn('books_audit_method_id').')')
            ->when($byCheck, fn (Builder $grouped): Builder => $grouped->orderBy($this->qualifyColumn('check_key')))
            ->orderByRaw($this->qualifyColumn('on_date').' desc nulls last')
            ->orderByDesc($this->qualifyColumn('id'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'on_date' => 'date',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'affected_periods' => 'array',
            'evidence' => 'array',
            'amount' => 'decimal:6',
            'explained_amount' => 'decimal:6',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'gone_at' => 'datetime',
            'reopened_at' => 'datetime',
            'explained_at' => 'datetime',
        ];
    }
}
