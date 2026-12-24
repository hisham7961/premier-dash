<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For a record of who a company is that counts only once a person said so: a brand, an offer, an address.
 *
 * `origin` says who proposed it and `why` in which words. A refused one stays, so that it is known the next
 * time it is found.
 *
 * @property string $state
 * @property string $origin
 * @property list<array<string, mixed>> $why
 * @property bool $is_public
 */
trait DecidedByAPerson
{
    public const PROPOSED = 'proposed';

    public const CONFIRMED = 'confirmed';

    public const REFUSED = 'refused';

    public const ARCHIVED = 'archived';

    public const STATES = [self::PROPOSED, self::CONFIRMED, self::REFUSED, self::ARCHIVED];

    public function initializeDecidedByAPerson(): void
    {
        $this->mergeCasts(['why' => 'array', 'is_public' => 'boolean', 'decided_at' => 'immutable_datetime']);
        $this->attributes['state'] ??= self::PROPOSED;
        $this->attributes['is_public'] ??= false;
        $this->attributes['why'] ??= '[]';
    }

    public function statedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'stated_by')->withTrashed();
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }
}
