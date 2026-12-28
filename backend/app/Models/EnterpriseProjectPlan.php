<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What a project is to become, in versions. One person writes it and another approves it; only against the one that holds
 * is progress counted. A later version ends the one before and changes nothing of what was shown of its items.
 */
class EnterpriseProjectPlan extends Model
{
    use LegalEntityScoped;

    public const PROPOSED = 'proposed';

    public const HOLDS = 'holds';

    public const REPLACED = 'replaced';

    public const REFUSED = 'refused';

    public const WITHDRAWN = 'withdrawn';

    public const ENDED = 'ended';

    public const STATES = [self::PROPOSED, self::HOLDS, self::REPLACED, self::REFUSED, self::WITHDRAWN, self::ENDED];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return ['fabric_entity_id' => 'integer', 'version' => 'integer', 'approval_id' => 'integer', 'proposed_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime', 'since' => 'immutable_datetime', 'until' => 'immutable_datetime'];
    }

    /** @return BelongsTo<FabricEntity, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(FabricEntity::class, 'fabric_entity_id');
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

    /** @return HasMany<EnterpriseProjectPlanItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(EnterpriseProjectPlanItem::class)->orderBy('id');
    }
}
