<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Trust;

/**
 * So many of so many, and what the whole is. Where nobody agreed on a whole there is none, and why.
 *
 * It is told with no more digits than the count carries, and never rounded up to a whole that is not there.
 */
final readonly class Measure
{
    /** @param  string  $of  what the whole is measured against, or why there is none: a code of `enterprise_trust.of` */
    private function __construct(public ?int $part, public ?int $whole, public string $of) {}

    public static function of(int $part, int $whole, string $of): self
    {
        return $whole <= 0 ? self::none('nothing_told') : new self(max(0, min($part, $whole)), $whole, $of);
    }

    public static function none(string $why): self
    {
        return new self(null, null, $why);
    }

    public function isKnown(): bool
    {
        return $this->whole !== null;
    }

    public function isWhole(): bool
    {
        return $this->whole !== null && $this->part === $this->whole;
    }

    /** Out of a hundred. Of thirty days there is no tenth of a percent, of ten thousand rows there is a hundredth. */
    public function percent(): ?string
    {
        if ($this->whole === null || $this->part === null) {
            return null;
        }

        $digits = match (true) {
            $this->whole >= 10_000 => 2, $this->whole >= 1_000 => 1, default => 0,
        };
        $value = bcdiv(bcmul((string) $this->part, '100'), (string) $this->whole, $digits);

        // Something of it is there, however little.
        return $this->part > 0 && bccomp($value, '0', $digits) === 0 ? bcdiv('1', bcpow('10', (string) $digits), $digits) : $value;
    }

    /** Whether at least so much of it is there; a whole one where nothing else was agreed. */
    public function reaches(?string $percent): bool
    {
        return $this->whole !== null && bccomp(bcmul((string) $this->part, '100'), bcmul((string) $this->whole, $percent ?? '100', 2), 2) >= 0;
    }
}
