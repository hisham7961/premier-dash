<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

/**
 * What one approved rule came to for one risk, with everything put to it.
 *
 * Never changed once written. A second look at the same breach is a second row, and the first still
 * says what was known when it was made.
 */
class LegalPenaltyEstimate extends Model
{
    use LegalEntityScoped;

    public $timestamps = false;

    protected $table = 'legal_penalty_estimates';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(static function (): void {
            throw new RuntimeException('A penalty estimate is a record of a calculation. Work it out again instead.');
        });
    }

    protected function casts(): array
    {
        return [
            'governed_on' => 'date',
            'late_from' => 'date',
            'late_until' => 'date',
            'times' => 'integer',
            'working' => 'array',
            'recorded_at' => 'datetime',
        ];
    }

    public function risk(): BelongsTo
    {
        return $this->belongsTo(LegalRisk::class, 'legal_risk_id');
    }

    public function ruleVersion(): BelongsTo
    {
        return $this->belongsTo(LegalRuleVersion::class, 'legal_rule_version_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }
}
