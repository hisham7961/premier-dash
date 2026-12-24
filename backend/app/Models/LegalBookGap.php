<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something a month of these books is short of, by name. */
class LegalBookGap extends Model
{
    use LegalEntityScoped;

    public const OPEN = 'open';

    public const SETTLED = 'settled';

    public const ACCEPTED = 'accepted';

    public $timestamps = false;

    protected $table = 'legal_book_gaps';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['month' => 'date', 'opened_at' => 'datetime', 'settled_at' => 'datetime', 'accepted_at' => 'datetime', 'accepted_until' => 'date'];
    }

    /** Accepted holds until the day it was accepted to, and from then on the gap is open again. */
    public function standing(string $today): string
    {
        return match (true) {
            $this->settled_at !== null => self::SETTLED,
            $this->accepted_at !== null && ($this->accepted_until === null || $this->accepted_until->toDateString() >= $today) => self::ACCEPTED,
            default => self::OPEN,
        };
    }

    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by')->withTrashed();
    }

    public function settledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'settled_by')->withTrashed();
    }

    public function acceptedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by')->withTrashed();
    }
}
