<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Fabric\Contracts\Reference;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * That one fact follows from another: which part of the first belongs to the second, how it was found, and who decided. A
 * row is ended and never removed. Written by `Fabric\Reconcile\Tying` and `Fabric\Reconcile\ByHand` alone.
 */
class FabricTie extends Model
{
    use LegalEntityScoped;

    /** Something speaks for it and a person has to say so. It counts nowhere. */
    public const PROPOSED = 'proposed';

    public const TIED = 'tied';

    /** A person said they do not belong together. It is not proposed again. */
    public const REFUSED = 'refused';

    public const UNDONE = 'undone';

    public const STATES = [self::PROPOSED, self::TIED, self::REFUSED, self::UNDONE];

    public const REFERENCE = 'reference';

    public const BATCH = 'batch';

    public const AMOUNT_AND_DAY = 'amount_and_day';

    public const PERSON = 'person';

    public const HOW = [self::REFERENCE, self::BATCH, self::AMOUNT_AND_DAY, self::PERSON];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return [
            'evidence' => 'array', 'against' => 'array', 'from_source_id' => 'integer', 'to_source_id' => 'integer', 'from_day' => 'immutable_date', 'to_day' => 'immutable_date', 'rate_on' => 'immutable_date',
            'decided_at' => 'immutable_datetime', 'valid_from' => 'immutable_datetime', 'valid_to' => 'immutable_datetime',
        ];
    }

    public function from(): Reference
    {
        return new Reference($this->from_kind, $this->from_origin, $this->from_key);
    }

    public function to(): Reference
    {
        return new Reference($this->to_kind, $this->to_origin, $this->to_key);
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
