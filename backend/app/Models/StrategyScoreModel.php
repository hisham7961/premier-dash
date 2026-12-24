<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What each part of a score weighs for one company, in one version. The database refuses a change of it. */
class StrategyScoreModel extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'weights' => 'array'];
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by')->withTrashed();
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }
}
