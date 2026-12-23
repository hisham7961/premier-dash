<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Closing\ClosingLifecycle;
use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\KeptOverOneBook;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One company's close of one period — V4 §12 R12.2, R12.19.
 *
 * Company-scoped, not entity-scoped, and the distinction is the point: a close is of a set of
 * *books*, and a book belongs to an Odoo company. The legal entity is what *files*, which is why
 * `FiscalAnchor` (in `Domain\Legal\Closing`) reaches the entity for the calendar and nothing else
 * crosses. Two companies of one legal person therefore have two closes, two checklists and two
 * review chains — and no figure is ever added across them, which is the standing rule about
 * independent Odoo connections applied one level down.
 *
 * ## No `odoo_connection_id`, no `odoo_id`, no `synced_at`
 *
 * R12.19 asks for their absence by name. Those three columns are how a row in this database says it
 * belongs to Odoo, and a closing period does not: it is Premier's own record of Premier's own
 * process. Nothing here is written back to the ERP, nothing locks a period in Odoo, and reopening
 * one here changes nothing in the accounting source. `CashFlowAssumption` and `ReorderDecision`
 * carry none of the three for the same reason.
 *
 * ## `approved` is the furthest this record goes
 *
 * Not `compliant`, not `audited`, not `filed` — R12.17 forbids all three in the vocabulary, and
 * §12's own sentence is that a completed checklist is neither a legally compliant filing nor an
 * audited financial statement. What `approved` means is that a person holding the approval
 * authority decided, against a payload whose digest is on the approval row. Whether the figures are
 * right is a judgement no software makes.
 *
 * @property list<int> $prepared_by
 */
class ClosingPeriod extends Model
{
    use CompanyScoped;
    use KeptOverOneBook;

    protected $table = 'legal_closing_periods';

    protected $guarded = ['id'];

    // Read before the row has come back from the database as well.
    protected $attributes = ['prepared_by' => '[]'];

    protected function casts(): array
    {
        return [
            'prepared_by' => 'array',
            'period_start' => 'date',
            'period_end' => 'date',
            'fiscal_year_start_month' => 'integer',
            'fiscal_year_start_day' => 'integer',
            'opened_at' => 'datetime',
            'reopened_at' => 'datetime',
            'source_fingerprint_at' => 'datetime',
            'reviewer_assigned_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Whose own books they are, where no company on Odoo keeps them.
     *
     * @return BelongsTo<LegalEntity, $this>
     */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    /** Whose close it is, by name. */
    public function books(string $locale = 'en'): ?string
    {
        return $this->company?->displayName() ?? $this->legalEntity?->displayName($locale);
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by')->withTrashed();
    }

    public function reopener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reopened_by')->withTrashed();
    }

    /**
     * Who the accountant's review is waiting for, where somebody has been named.
     *
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewerAssigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_assigned_by')->withTrashed();
    }

    /** @return HasMany<ClosingExplanation, $this> */
    public function explanations(): HasMany
    {
        return $this->hasMany(ClosingExplanation::class, 'closing_period_id');
    }

    /** @return HasMany<ClosingDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(ClosingDocument::class, 'closing_period_id');
    }

    /**
     * Every time this period was approved, by everybody it takes.
     *
     * @return HasMany<ClosingVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(ClosingVersion::class, 'closing_period_id');
    }

    /** @return HasMany<ClosingException, $this> */
    public function exceptions(): HasMany
    {
        return $this->hasMany(ClosingException::class, 'closing_period_id');
    }

    public function checklistItems(): HasMany
    {
        return $this->hasMany(ClosingChecklistItem::class, 'closing_period_id');
    }

    public function blockers(): HasMany
    {
        return $this->hasMany(ClosingBlocker::class, 'closing_period_id');
    }

    /**
     * Everybody who did some of the work on this period, in any of its versions.
     *
     * The work of one version is carried into the next, so whoever did it has prepared that one too.
     *
     * @return list<int> user ids
     */
    public function preparers(): array
    {
        return array_values(array_unique(array_map(intval(...), $this->prepared_by)));
    }

    /** Periods that have not been signed off, which is what a work list wants. */
    public function scopeUnapproved(Builder $query): Builder
    {
        return $query->where('status', '!=', ClosingLifecycle::APPROVED);
    }

    public function isApproved(): bool
    {
        return $this->status === ClosingLifecycle::APPROVED;
    }

    /**
     * The subject key an approval of this period is raised against.
     *
     * One place, because the approval gate matches on `(subject_type, subject_id)` and a second
     * spelling of the type would mean an approval nobody can find — which reads, on the screen, as
     * a close that was never approved.
     */
    public function approvalSubjectType(): string
    {
        return self::class;
    }
}
