<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Strategy\Officer\Terms;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What the strategy officer of a company may do by itself. What it says is never changed; its state is.
 *
 * @property array<string, mixed> $terms
 */
class StrategyOfficerMandate extends Model
{
    use LegalEntityScoped;

    public const PROPOSED = 'proposed';

    public const IN_FORCE = 'in_force';

    public const REFUSED = 'refused';

    public const WITHDRAWN = 'withdrawn';

    public const REPLACED = 'replaced';

    public const LAID_DOWN = 'laid_down';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['terms' => 'array', 'version' => 'integer', 'until' => 'immutable_date', 'decided_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime'];
    }

    public function terms(): Terms
    {
        return Terms::fromKept($this->terms);
    }

    /** @return BelongsTo<LegalEntity, $this> */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    /** @return BelongsTo<Approval, $this> */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }

    /** @return BelongsTo<User, $this> */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function proposedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function endedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by')->withTrashed();
    }
}
