<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** That one person has seen something that waits for them, or put it off to a day. */
class StrategyInboxMark extends Model
{
    use LegalEntityScoped;

    protected $table = 'strategy_inbox_marks';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['seen_at' => 'immutable_datetime', 'put_off_until' => 'immutable_date', 'holds' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }
}
