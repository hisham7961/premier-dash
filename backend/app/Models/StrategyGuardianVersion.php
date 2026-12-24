<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How a guardian watched from one change of its settings to the next. A row is never changed. */
class StrategyGuardianVersion extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['settings' => 'array', 'changes' => 'array', 'version' => 'integer'];
    }

    /** @return BelongsTo<StrategyGuardian, $this> */
    public function watcher(): BelongsTo
    {
        return $this->belongsTo(StrategyGuardian::class, 'guardian_id');
    }

    /** @return BelongsTo<User, $this> */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by')->withTrashed();
    }
}
