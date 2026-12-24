<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A site, a party or a word one company does not want in its research. Lifted, it stays readable. */
class StrategyResearchExclusion extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const DOMAIN = 'domain';

    public const PARTY = 'party';

    public const WORD = 'word';

    public const KINDS = [self::DOMAIN, self::PARTY, self::WORD];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['lifted_at' => 'immutable_datetime'];
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by')->withTrashed();
    }

    public function liftedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lifted_by')->withTrashed();
    }
}
