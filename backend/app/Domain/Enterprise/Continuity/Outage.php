<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Continuity;

use Carbon\CarbonImmutable;

/** Something that is down, or of which nobody can say whether it runs. The two are never one word. */
final readonly class Outage
{
    /** It was reported down, and whoever watches it still tells of it. */
    public const DOWN = 'down';

    /** Watching or reading ended. It may run and it may not: somebody has to look. */
    public const UNKNOWN = 'unknown';

    /** Why nobody knows: its watching ended, it was down when that happened, its source does not know it either, or its source still checks and tells of no outage at the moment. */
    public const NOT_WATCHED = 'unknown';

    public const WAS_DOWN = 'was_down';

    public const NOT_SAID = 'not_said';

    public const ONLY_CHECKED = 'only_checked';

    /**
     * @param  ?CarbonImmutable  $since  when it went down, or since when nothing is told of it
     * @param  string  $why  where its state is not known, why
     * @param  ?int  $thing  what the company hangs on that it is, where somebody or the center wrote it down
     */
    public function __construct(public int $company, public int $source, public ?string $service, public string $name, public string $state, public ?CarbonImmutable $since, public string $why = self::NOT_WATCHED, public ?string $severity = null, public ?int $thing = null) {}

    public function isDown(): bool
    {
        return $this->state === self::DOWN;
    }
}
