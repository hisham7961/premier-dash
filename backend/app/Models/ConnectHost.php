<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A host of a system of the company itself. One person names it and another approves it, and only then may it be asked. */
class ConnectHost extends Model
{
    use LegalEntityScoped;

    public const ASKED = 'asked';

    public const APPROVED = 'approved';

    public const REFUSED = 'refused';

    public const TAKEN_BACK = 'taken_back';

    public const STATES = [self::ASKED, self::APPROVED, self::REFUSED, self::TAKEN_BACK];

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::ASKED];

    protected function casts(): array
    {
        return ['asked_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
