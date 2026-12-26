<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A source tells otherwise than it did: a word nobody described, a field that is gone, a day with a number or an amount far
 * from its usual ones. What rests on it is told with a doubt until somebody looked.
 */
class FabricDrift extends Model
{
    use LegalEntityScoped;

    public const WORD = 'word';

    /** A word nobody described where a state should be. */
    public const STATE = 'state';

    public const FIELD = 'field';

    public const COUNT = 'count';

    public const AMOUNT = 'amount';

    public const KINDS = [self::WORD, self::STATE, self::FIELD, self::COUNT, self::AMOUNT];

    public const OPEN = 'open';

    public const LOOKED = 'looked';

    /** It is told again as it was, or the connector knows the word now. */
    public const MENDED = 'mended';

    public const STATES = [self::OPEN, self::LOOKED, self::MENDED];

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected $attributes = ['state' => self::OPEN, 'field' => '', 'word' => ''];

    protected function casts(): array
    {
        return ['connect_source_id' => 'integer', 'connect_run_id' => 'integer', 'from_day' => 'immutable_date', 'looked_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<ConnectSource, $this> */
    public function connectSource(): BelongsTo
    {
        return $this->belongsTo(ConnectSource::class);
    }

    /** @return BelongsTo<User, $this> */
    public function lookedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'looked_by')->withTrashed();
    }
}
