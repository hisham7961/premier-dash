<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a company says of its prices: the least an article is sold for (`floor`), or why a store has another price than
 * the others (`differs`). One person proposes it with a reason and another approves it. No price anywhere follows from
 * it: the audit reads it, and tells what is meant apart from what is a mistake.
 */
class EnterprisePriceRule extends Model
{
    use LegalEntityScoped;

    public const FLOOR = 'floor';

    public const DIFFERS = 'differs';

    public const KINDS = [self::FLOOR, self::DIFFERS];

    public const REASONS = ['cost', 'agreement', 'channel', 'country', 'promotion', 'clearing', 'other'];

    public const PROPOSED = 'proposed';

    public const HOLDS = 'holds';

    public const REFUSED = 'refused';

    public const WITHDRAWN = 'withdrawn';

    public const ENDED = 'ended';

    public const STATES = [self::PROPOSED, self::HOLDS, self::REFUSED, self::WITHDRAWN, self::ENDED];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return ['version' => 'integer', 'fabric_entity_id' => 'integer', 'connect_source_id' => 'integer', 'approval_id' => 'integer', 'until' => 'immutable_date', 'proposed_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime'];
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

    /** @return BelongsTo<FabricEntity, $this> */
    public function article(): BelongsTo
    {
        return $this->belongsTo(FabricEntity::class, 'fabric_entity_id');
    }

    /** @return BelongsTo<ConnectSource, $this> */
    public function store(): BelongsTo
    {
        return $this->belongsTo(ConnectSource::class, 'connect_source_id');
    }
}
