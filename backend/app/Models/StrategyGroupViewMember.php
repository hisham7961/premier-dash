<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Scopes\OfAGroupViewScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One company of a record about several. That it is in one is known to whoever holds all of them. */
#[ScopedBy([OfAGroupViewScope::class])]
class StrategyGroupViewMember extends Model
{
    use LegalEntityScoped;

    public $timestamps = false;

    protected $guarded = ['id'];

    /** @return BelongsTo<LegalEntity, $this> */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }
}
