<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Exchange rates an authority published on one paper, as somebody copied them down.
 *
 * Nothing is worked out from it before somebody said yes to it. One that was wrong is taken back with
 * a reason and stays readable, because figures were worked out from it.
 */
class LegalExchangeRateList extends Model
{
    public const PROPOSED = 'proposed';

    public const APPROVED = 'approved';

    public const REFUSED = 'refused';

    public const WITHDRAWN = 'withdrawn';

    public const STATES = [self::PROPOSED, self::APPROVED, self::REFUSED, self::WITHDRAWN];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }

    public function rates(): HasMany
    {
        return $this->hasMany(LegalExchangeRate::class)->orderBy('id');
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    public function sourceVersion(): BelongsTo
    {
        return $this->belongsTo(LegalSourceVersion::class, 'legal_source_version_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    public function withdrawer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'withdrawn_by')->withTrashed();
    }
}
