<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One correction of a risk: which particulars it changed, from what to what, and why.
 *
 * A sentence is named and not repeated, so `changes` holds nothing for it. Rows are only added.
 *
 * @property int $id
 * @property int $legal_risk_id
 * @property array<string, array{from: mixed, to: mixed}|null> $changes
 * @property string $reason
 * @property bool $left_critical
 */
class LegalRiskChange extends Model
{
    use LegalEntityScoped;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['changes' => 'array', 'left_critical' => 'boolean', 'recorded_at' => 'datetime'];
    }

    /** @return BelongsTo<LegalRisk, $this> */
    public function risk(): BelongsTo
    {
        return $this->belongsTo(LegalRisk::class, 'legal_risk_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }
}
