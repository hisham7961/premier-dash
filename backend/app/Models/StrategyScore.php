<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a score came to on a day, with every part of it. */
class StrategyScore extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['model_version' => 'integer', 'parts' => 'array', 'blockers' => 'array', 'worked_on' => 'immutable_date'];
    }

    public function profileVersion(): BelongsTo
    {
        return $this->belongsTo(StrategyProfileVersion::class, 'profile_version_id');
    }
}
