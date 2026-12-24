<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\BothOptionsScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a person said two options have to do with each other. The two may be of two companies. */
#[ScopedBy([BothOptionsScope::class])]
class StrategyCapitalTie extends Model
{
    /** The first is not done without the second. */
    public const DEPENDS_ON = 'depends_on';

    /** They stand in each other's way. */
    public const CONFLICTS = 'conflicts';

    /** One investment that was written down twice. */
    public const SAME = 'same_investment';

    /** One or the other, and not both. */
    public const INSTEAD = 'instead_of';

    /** Either is worth more with the other. It changes no order. */
    public const HELPS = 'helps';

    public const KINDS = [self::DEPENDS_ON, self::CONFLICTS, self::SAME, self::INSTEAD, self::HELPS];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ended_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
