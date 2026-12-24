<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A table somebody brought about a company: what it says, how it was understood, and whether it was taken in. */
class StrategyEvidenceImport extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const READ = 'read';

    public const TAKEN = 'taken';

    public const DROPPED = 'dropped';

    public const KINDS = ['offers', 'assets', 'statements'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['columns' => 'array', 'mapping' => 'array', 'rows' => 'array', 'counts' => 'array', 'taken_at' => 'immutable_datetime'];
    }

    public function broughtBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'brought_by')->withTrashed();
    }

    public function takenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_by')->withTrashed();
    }
}
