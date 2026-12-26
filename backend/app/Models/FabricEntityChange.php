<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One decision about which things are one: which links it ended and began, by whom and why. It can be taken back. */
class FabricEntityChange extends Model
{
    use LegalEntityScoped;

    public const LINK = 'link';

    public const REJECT = 'reject';

    public const SPLIT = 'split';

    public const JOIN = 'join';

    public const UNDO = 'undo';

    public const ACTS = [self::LINK, self::REJECT, self::SPLIT, self::JOIN, self::UNDO];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return ['ended' => 'array', 'begun' => 'array', 'made_at' => 'immutable_datetime', 'fabric_entity_id' => 'integer', 'other_entity_id' => 'integer', 'undone_by_id' => 'integer'];
    }

    /** @return BelongsTo<FabricEntity, $this> */
    public function thing(): BelongsTo
    {
        return $this->belongsTo(FabricEntity::class, 'fabric_entity_id');
    }

    /** @return BelongsTo<User, $this> nobody where a rule did it */
    public function madeBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'made_by')->withTrashed();
    }
}
