<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Modules\Records\RecordVocabulary;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What one country's approved rules say about the clock on an event: a date, or why there is none.
 */
class ComplianceRecordDeadline extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'counted_from' => 'datetime',
            'due_on' => 'date',
            'computed_at' => 'datetime',
        ];
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(ComplianceRecord::class, 'compliance_record_id');
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class, 'jurisdiction_id');
    }

    public function ruleVersion(): BelongsTo
    {
        return $this->belongsTo(LegalRuleVersion::class, 'legal_rule_version_id');
    }

    public function scopeDated(Builder $query): Builder
    {
        return $query->where('state', RecordVocabulary::CLOCK_DATED);
    }
}
