<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\LegalEntityDirectory;
use App\Models\Concerns\LegalEntityScoped;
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

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('closed_on');
    }

    public function displayName(string $locale = 'en'): string
    {
        return $locale === 'ar' && $this->name_ar ? (string) $this->name_ar : (string) $this->name;
    }
}
