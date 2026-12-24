<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\OfAGroupViewScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How a record of several companies stood after each change of it. It is only added to. */
#[ScopedBy([OfAGroupViewScope::class])]
class StrategyGroupViewVersion extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['content' => 'array', 'made_at' => 'immutable_datetime', 'version' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'made_by')->withTrashed();
    }
}
