<?php

declare(strict_types=1);

namespace App\Domain\Platform\Upgrade;

/** One thing looked at before an upgrade, and what it means for it. */
final readonly class Finding
{
    /** As it should be. */
    public const MET = 'ok';

    /** The upgrade can go on, and somebody has something to do. */
    public const CARE = 'note';

    /** Nothing is changed until this is put right. */
    public const STOP = 'stop';

    private function __construct(
        public string $state,
        public string $said,
        public ?string $remedy = null,
    ) {}

    public static function met(string $said): self
    {
        return new self(self::MET, $said);
    }

    public static function care(string $said, string $remedy): self
    {
        return new self(self::CARE, $said, $remedy);
    }

    public static function stop(string $said, string $remedy): self
    {
        return new self(self::STOP, $said, $remedy);
    }
}
