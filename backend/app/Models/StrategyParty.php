<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Somebody outside, as one company knows them. The same firm in the book of another company is another row. */
class StrategyParty extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    /** Found, and nobody has looked at it yet. */
    public const SUGGESTED = 'suggested';

    public const CONFIRMED = 'confirmed';

    /** Who they seem to be, and not followed. */
    public const EXCLUDED = 'excluded';

    /** Not what they were taken for. */
    public const REJECTED = 'rejected';

    /** The same as another row, which counts. */
    public const MERGED = 'merged';

    public const STATES = [self::SUGGESTED, self::CONFIRMED, self::EXCLUDED, self::REJECTED, self::MERGED];

    /** Joined so many times one after the other is more than anybody did by hand. */
    private const MOST_STEPS = 20;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['aliases' => 'array', 'identifiers' => 'array', 'markets' => 'array', 'confidence' => 'array', 'decided_at' => 'immutable_datetime', 'went_over_at' => 'immutable_datetime'];
    }

    /**
     * The number of whoever counts for a party by now: its own, or that of the one it was joined with, however many steps on.
     *
     * It is asked before a party is looked up by a number that somebody else gave, in an address or in a plan. Whether
     * its reader may see the one it leads to is asked there, as it would be for their own number.
     */
    public static function whichCountsFor(int $id): int
    {
        for ($steps = 0; $steps < self::MOST_STEPS; $steps++) {
            $into = self::query()->whateverItNeeds()->whereKey($id)->where('state', self::MERGED)->value('merged_into_id');

            if ($into === null) {
                break;
            }

            $id = (int) $into;
        }

        return $id;
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function roles(): HasMany
    {
        return $this->hasMany(StrategyPartyRole::class);
    }

    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
