<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Scanning;

/**
 * What a scanner said about one file, or that none was asked.
 *
 * Three answers and no fourth. "Not scanned" is not a weaker "clean": nobody looked, and every
 * screen that shows this has to be able to say so.
 */
final readonly class ScanVerdict
{
    public const NOT_SCANNED = 'not_scanned';

    public const CLEAN = 'clean';

    public const QUARANTINED = 'quarantined';

    public const STATES = [self::NOT_SCANNED, self::CLEAN, self::QUARANTINED];

    private function __construct(
        public string $state,
        public ?string $engine = null,
        public ?string $version = null,
        public ?string $finding = null,
    ) {}

    public static function notScanned(): self
    {
        return new self(self::NOT_SCANNED);
    }

    public static function clean(string $engine, ?string $version = null): self
    {
        return new self(self::CLEAN, $engine, $version);
    }

    /** @param  string  $finding  the scanner's own name for what it found */
    public static function quarantined(string $engine, string $finding, ?string $version = null): self
    {
        return new self(self::QUARANTINED, $engine, $version, $finding);
    }

    public function isQuarantined(): bool
    {
        return $this->state === self::QUARANTINED;
    }

    /** What this verdict writes on the stored file's row. */
    public function columns(): array
    {
        return [
            'scan_state' => $this->state,
            'scan_engine' => $this->engine === null ? null : mb_substr($this->engine, 0, 64),
            'scan_engine_version' => $this->version === null ? null : mb_substr($this->version, 0, 64),
            'scan_finding' => $this->finding === null ? null : mb_substr($this->finding, 0, 128),
            'scanned_at' => $this->state === self::NOT_SCANNED ? null : now(),
        ];
    }
}
