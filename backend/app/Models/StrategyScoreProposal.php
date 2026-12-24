<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** New weights for a score of one company, until somebody approves them. Written by `ChangeOfWeights`. */
class StrategyScoreProposal extends Model
{
    use LegalEntityScoped;

    public const PROPOSED = 'proposed';

    public const ADOPTED = 'adopted';

    public const REFUSED = 'refused';

    /** Taken back, or another was proposed in its place. */
    public const WITHDRAWN = 'withdrawn';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['instead_of' => 'integer', 'weights' => 'array', 'changes' => 'array'];
    }

    public function proposedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by')->withTrashed();
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }
}
