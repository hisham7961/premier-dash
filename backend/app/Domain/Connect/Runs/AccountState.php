<?php

declare(strict_types=1);

namespace App\Domain\Connect\Runs;

use App\Domain\Fabric\Contracts\Covered;
use Carbon\CarbonImmutable;

/** How an account does, why, what that is concluded from, and the one next step. Codes: the words are in `enterprise_runs`. */
final readonly class AccountState
{
    /** Nothing was read yet, or something that was chosen was not, so nobody can say. */
    public const UNKNOWN = 'unknown';

    public const HEALTHY = 'healthy';

    /** It reads, and something is missing, late or lies aside. */
    public const DEGRADED = 'degraded';

    public const FAILING = 'failing';

    /** Nobody lets it read now: that is no illness. */
    public const HALTED = 'halted';

    public const STATES = [self::UNKNOWN, self::HEALTHY, self::DEGRADED, self::FAILING, self::HALTED];

    /**
     * @param  array{asked_at: ?CarbonImmutable, answered_at: ?CarbonImmutable, whole_at: ?CarbonImmutable, failing_since: ?CarbonImmutable, resting_until: ?CarbonImmutable, streams: int, well: int, late: int, broken: int, never: int, with_holes: int, kept_aside: int, asked_today: ?int, a_day: ?int, right_ends_at: ?CarbonImmutable}  $evidence
     * @param  list<Covered>  $covered  how far each stream that is on came
     */
    public function __construct(public string $state, public ?string $why, public ?string $next, public array $evidence, public array $covered = []) {}
}
