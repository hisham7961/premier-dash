<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\Modules\Controls\ControlVocabulary;
use App\Models\Concerns\LegalEntityScoped;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A control failure, its remediation and what it takes to close it — V4 §24 (R24.27).
 *
 * ## The closer is never the tester, and Postgres enforces it
 *
 * R24.27 asks for *"a decider distinct from the tester"*. That is usually a service-layer check,
 * and a service-layer check is one somebody bypasses the next time a row is written from a
 * different place. Here `tested_by` travels onto this row through a composite foreign key against
 * `compliance_control_tests (id, tested_by)`, so it cannot drift from the test's value and the
 * CHECK `closed_by <> tested_by` is something the database can see.
 *
 * ## And never without recorded remediation evidence
 *
 * The other half of the same requirement, also a CHECK: a closed exception names who closed it,
 * when, and the remediation evidence a later reader follows to check the closure. An exception
 * closed on somebody's word is an exception that will read as remediated for as long as the
 * register exists.
 */
class ComplianceControlException extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'target_date' => 'date',
            'closed_at' => 'datetime',
            'recorded_at' => 'datetime',
        ];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function control(): BelongsTo
    {
        return $this->belongsTo(ComplianceControl::class, 'compliance_control_id');
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(ComplianceControlTest::class, 'compliance_control_test_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by')->withTrashed();
    }

    public function isOpen(): bool
    {
        return (string) $this->state === ControlVocabulary::EXCEPTION_OPEN;
    }

    /**
     * Whether remediation has run past its target date with the exception still open.
     *
     * Derived rather than stored, for the reason the obligation list derives its overdue count: a
     * stored flag is right until midnight and wrong until something rewrites it.
     */
    public function isOverdue(?CarbonImmutable $asOf = null): bool
    {
        if ($this->target_date === null || ! $this->isOpen()) {
            return false;
        }

        return $this->target_date->toDateString() < ($asOf ?? (new EntityClock)->today($this->loadMissing('legalEntity')->legalEntity))->toDateString();
    }

    /**
     * @param  Builder<ComplianceControlException>  $query
     * @return Builder<ComplianceControlException>
     */
    public function scopeStillOpen(Builder $query): Builder
    {
        return $query->where('state', ControlVocabulary::EXCEPTION_OPEN);
    }
}
