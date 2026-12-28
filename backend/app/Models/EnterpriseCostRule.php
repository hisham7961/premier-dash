<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Whose a cost of a service is: what a mark or a service stands for (`label`), and by what the costs that several projects
 * share are divided (`driver`). It holds from a day on, for the costs from that day; what lies before keeps its version.
 */
class EnterpriseCostRule extends Model
{
    use LegalEntityScoped;

    public const LABEL = 'label';

    public const DRIVER = 'driver';

    public const KINDS = [self::LABEL, self::DRIVER];

    public const GROWS = ['fixed', 'variable'];

    public const DIVIDED_BY = ['subscribers', 'revenue', 'use', 'named'];

    public const CATEGORIES = ['compute', 'storage', 'network', 'database', 'ai', 'tool', 'support', 'platform', 'fulfilment', 'tax', 'credit', 'other'];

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
        return ['fabric_entity_id' => 'integer', 'version' => 'integer', 'approval_id' => 'integer', 'proposed_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime', 'shares' => 'array', 'from_day' => 'immutable_date', 'until_day' => 'immutable_date'];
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
}
