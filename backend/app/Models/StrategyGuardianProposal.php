<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Other limits for a guardian: suggested out of what people said of its alarms, or asked for by somebody. */
class StrategyGuardianProposal extends Model
{
    use LegalEntityScoped;

    public const SUGGESTED = 'suggested';

    public const PROPOSED = 'proposed';

    public const ADOPTED = 'adopted';

    public const REFUSED = 'refused';

    public const WITHDRAWN = 'withdrawn';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['settings' => 'array', 'changes' => 'array', 'learned' => 'array', 'instead_of' => 'integer'];
    }

    /** @return BelongsTo<StrategyGuardian, $this> */
    public function watcher(): BelongsTo
    {
        return $this->belongsTo(StrategyGuardian::class, 'guardian_id');
    }

    /** @return BelongsTo<User, $this> */
    public function proposedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by')->withTrashed();
    }
}
