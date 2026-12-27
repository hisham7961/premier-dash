<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** How a process of one company is meant to go, in versions: proposed by one person, approved by another. */
class EnterpriseProcess extends Model
{
    use LegalEntityScoped;

    public const PROPOSED = 'proposed';

    public const APPROVED = 'approved';

    public const REFUSED = 'refused';

    public const ENDED = 'ended';

    public const STATES = [self::PROPOSED, self::APPROVED, self::REFUSED, self::ENDED];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'proposed_at' => 'immutable_datetime', 'approved_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime', 'definition' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }
}
