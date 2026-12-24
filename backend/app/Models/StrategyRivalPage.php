<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\GoesIntoAnother;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A public page of a competitor that one company looks at again. */
class StrategyRivalPage extends Model
{
    use GoesIntoAnother;
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const KINDS = ['site', 'catalogue', 'product', 'plans', 'offers', 'news', 'app', 'channel'];

    public const PERSON = 'person';

    public const SITE = 'site';

    public const RESEARCH = 'research';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_followed' => 'boolean', 'tried_at' => 'immutable_datetime', 'read_at' => 'immutable_datetime'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(StrategyParty::class, 'strategy_party_id');
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by')->withTrashed();
    }
}
