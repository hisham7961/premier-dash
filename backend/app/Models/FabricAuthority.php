<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Who is believed for one fact of a company from a day on: one version of it, proposed by one person and approved by
 * another. A later version takes the days it names; what was preferred before stays where it stands.
 */
class FabricAuthority extends Model
{
    use LegalEntityScoped;

    public const PROPOSED = 'proposed';

    /** Approved by somebody else than who proposed it. */
    public const STANDS = 'stands';

    public const REFUSED = 'refused';

    /** Taken back before anybody answered. */
    public const WITHDRAWN = 'withdrawn';

    public const STATES = [self::PROPOSED, self::STANDS, self::REFUSED, self::WITHDRAWN];

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected $attributes = ['compared' => '[]', 'is_usual' => false];

    protected function casts(): array
    {
        return ['version' => 'integer', 'from_day' => 'immutable_date', 'to_day' => 'immutable_date', 'is_usual' => 'boolean', 'compared' => 'array', 'approval_id' => 'integer', 'proposed_by' => 'integer', 'decided_at' => 'immutable_datetime'];
    }

    /** @return HasMany<FabricAuthorityVoice, $this> */
    public function voices(): HasMany
    {
        return $this->hasMany(FabricAuthorityVoice::class)->orderBy('id');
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
