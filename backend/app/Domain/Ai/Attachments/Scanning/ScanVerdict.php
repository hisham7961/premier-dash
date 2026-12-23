<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Scanning;

/**
 * What a scanner said about one file, or that none was asked, or that one was asked and has not
 * answered.
 *
 * "Not scanned" is not a weaker "clean": nobody looked, and every screen that shows this has to be
 * able to say so. Neither is "waiting": it writes the same on the row, because nobody has looked yet,
 * and the file is held until somebody has.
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
        private bool $waits = false,
    ) {}

    public static function notScanned(): self
    {
        return new self(self::NOT_SCANNED);
    }

    /** A scanner is connected and has given no verdict on this file. */
    public static function waiting(): self
    {
        return new self(self::NOT_SCANNED, waits: true);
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

    public function isWaiting(): bool
    {
        return $this->waits;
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
            'scan_tried_at' => $this->state === self::NOT_SCANNED && ! $this->waits ? null : now(),
        ];
    }
}
