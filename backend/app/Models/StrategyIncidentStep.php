<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One step in the life of an incident, by the center or by somebody. A row is never changed. */
class StrategyIncidentStep extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['said' => 'array'];
    }

    /** @return BelongsTo<StrategyIncident, $this> */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(StrategyIncident::class, 'incident_id');
    }

    /** @return BelongsTo<User, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'by');
    }
}
