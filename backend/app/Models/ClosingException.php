<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Analytics\Support\BusinessTime;
use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\KeptOverOneBook;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One thing that holds a close and was accepted as it is: what it is, why, until when, and who agreed.
 *
 * Not a problem in the program. It is asked for by one person and accepted by two approvers, and it
 * lifts the one thing its digest names: a finding that changes afterwards is not the finding that was
 * accepted. What is missing stays missing and is said wherever the close is.
 */
class ClosingException extends Model
{
    use CompanyScoped;
    use KeptOverOneBook;

    /** Asked for, and not accepted by two approvers yet. */
    public const ASKED = 'asked';

    /** It lifts what it names. */
    public const ACCEPTED = 'accepted';

    /** Its last day has passed, and what it names holds the close again. */
    public const RAN_OUT = 'ran_out';

    public const REFUSED = 'refused';

    /** Accepted, and then no longer by one of the two or by an owner. */
    public const TAKEN_BACK = 'taken_back';

    /** Given up by whoever asked, before anybody decided. */
    public const WITHDRAWN = 'withdrawn';

    /** @var list<string> */
    public const STATES = [self::ASKED, self::ACCEPTED, self::RAN_OUT, self::REFUSED, self::TAKEN_BACK, self::WITHDRAWN];

    protected $table = 'legal_closing_exceptions';

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['until' => 'date', 'asked_at' => 'datetime', 'accepted_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<ClosingPeriod, $this> */
    public function period(): BelongsTo
    {
        return $this->belongsTo(ClosingPeriod::class, 'closing_period_id');
    }

    /** @return BelongsTo<User, $this> */
    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function ender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by')->withTrashed();
    }

    public function state(): string
    {
        return match (true) {
            $this->ended_because !== null => (string) $this->ended_because,
            $this->until->toDateString() < BusinessTime::today()->toDateString() => self::RAN_OUT,
            $this->accepted_at !== null => self::ACCEPTED,
            default => self::ASKED,
        };
    }

    /** Whether it was accepted and nobody has ended it, its last day passed or not. */
    public function isOnRecord(): bool
    {
        return $this->accepted_at !== null && $this->ended_at === null;
    }

    public function lifts(string $digest): bool
    {
        return $this->state() === self::ACCEPTED && hash_equals((string) $this->hold_digest, $digest);
    }
}
