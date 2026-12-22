<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\LegalEntityDirectory;
use App\Models\Concerns\LegalEntityScoped;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A place one legal entity operates from: a branch, an establishment, an office, a warehouse.
 *
 * V4 §5 asks to "Distinguish legal entity, ERP connection/company, branch, establishment,
 * warehouse, tax registration, and planned scenario", and a branch is the distinction most systems
 * lose. A branch has no separate legal personality — it is not a second taxpayer — but it can carry
 * an obligation of its own, a municipality licence or a local filing. Modelling branches as
 * entities over-counts every group compliance figure by the number of branches; modelling them as
 * nothing loses the obligations.
 *
 * `warehouse_id` reaches the existing mirror rather than copying it, and is checked against the
 * writer's company scope in {@see LegalEntityDirectory} — a warehouse belongs to a
 * company and this table is scoped by legal entity, so the check has to be made where both scopes
 * are known.
 */
class LegalEntityEstablishment extends Model
{
    use HasFactory;
    use LegalEntityScoped;

    public const KINDS = [
        'branch', 'establishment', 'office', 'warehouse', 'factory',
        'retail_outlet', 'representative_office',
    ];

    protected $table = 'legal_entity_establishments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'opened_on' => 'date',
            'closed_on' => 'date',
            'verified_at' => 'datetime',
        ];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class, 'jurisdiction_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function evidenceDocument(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'evidence_document_id');
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by')->withTrashed();
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('closed_on');
    }

    /**
     * Open on a day: opened by then, and not yet closed.
     *
     * A place with no opening date is one whose opening nobody recorded, and it is counted, since
     * leaving it out would say the company was not there. The day it closed is its last day open.
     */
    public function scopeOpenOn(Builder $query, CarbonImmutable|string $date): Builder
    {
        $on = $date instanceof CarbonImmutable ? $date->toDateString() : $date;

        return $query
            ->where(fn (Builder $from) => $from->whereNull('opened_on')->orWhereDate('opened_on', '<=', $on))
            ->where(fn (Builder $to) => $to->whereNull('closed_on')->orWhereDate('closed_on', '>=', $on));
    }

    public function displayName(string $locale = 'en'): string
    {
        return $locale === 'ar' && $this->name_ar ? (string) $this->name_ar : (string) $this->name;
    }
}
