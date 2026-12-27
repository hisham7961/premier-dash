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

    /**
     * @param  ?CarbonImmutable  $since  when it went down, or since when nothing is told of it
     * @param  bool  $wasDown  the last word before the watching ended was that it was down
     * @param  ?int  $thing  what the company hangs on that it is, where somebody or the center wrote it down
     */
    public function __construct(public int $company, public int $source, public ?string $service, public string $name, public string $state, public ?CarbonImmutable $since, public bool $wasDown = false, public ?string $severity = null, public ?int $thing = null) {}

    public function isDown(): bool
    {
        return $this->state === self::DOWN;
    }
}
