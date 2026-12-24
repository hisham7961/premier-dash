<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What somebody narrowed a page of the strategic center to, for one company. Nobody else sees it. */
class StrategySavedView extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['view' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }
}
