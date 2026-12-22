<?php

declare(strict_types=1);

namespace App\Domain\Support\Pdf;

use RuntimeException;

/** A PDF whose pages cannot be written out again, with the reason as a key. */
final class PdfRefused extends RuntimeException
{
    /** It opens with a password, or forbids what is asked of it. */
    public const LOCKED = 'locked';

    /** What it says about itself does not hold together. */
    public const DAMAGED = 'damaged';

    private function __construct(public readonly string $why)
    {
        parent::__construct('This PDF cannot be copied: '.$why.'.');
    }

    public static function locked(): self
    {
        return new self(self::LOCKED);
    }

    public static function damaged(): self
    {
        return new self(self::DAMAGED);
    }
}
