<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Watch;

use Carbon\CarbonImmutable;

/** How one source of facts stands for the books that are watched. */
final readonly class SourceStanding
{
    public const READ = 'read';

    /** A question asked of a source that was never read answers nothing, and nothing is not a fall to nought. */
    public const NEVER = 'never';

    public const ARRIVING = 'arriving';

    public const FAILED = 'failed';

    public const STALE = 'stale';

    /** A fall in one of these may be the reading and not the business. */
    public const CANNOT_BE_TRUSTED = [self::NEVER, self::ARRIVING, self::FAILED, self::STALE];

    public function __construct(
        public string $source,
        public string $state,
        public ?CarbonImmutable $lastRead,
        public ?string $readBackTo,
        /** When the last of those ended that told of it before, and of these days no more. */
        public ?CarbonImmutable $silentSince = null,
    ) {}

    /** @return array{source: string, state: string, last_read: string|null, read_back_to: string|null} */
    public function toKept(): array
    {
        return ['source' => $this->source, 'state' => $this->state, 'last_read' => $this->lastRead?->toIso8601String(), 'read_back_to' => $this->readBackTo];
    }
}
