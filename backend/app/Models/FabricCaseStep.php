<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One step of a case: what it was then, and whether a person or what was read moved it. Only ever added to.
 */
class FabricCaseStep extends Model
{
    use LegalEntityScoped;

    public const WHATS = ['opened', 'moved', 'explained', 'settled', 'reopened', 'accepted', 'asked', 'refused', 'tied', 'untied'];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return ['made_at' => 'immutable_datetime', 'fabric_tie_id' => 'integer'];
    }

    /** @return BelongsTo<FabricCase, $this> */
    public function case(): BelongsTo
    {
        return $this->belongsTo(FabricCase::class, 'fabric_case_id');
    }

    /** @return BelongsTo<FabricTie, $this> */
    public function tie(): BelongsTo
    {
        return $this->belongsTo(FabricTie::class, 'fabric_tie_id');
    }

    /** @return BelongsTo<User, $this> */
    public function madeBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'made_by')->withTrashed();
    }
}
