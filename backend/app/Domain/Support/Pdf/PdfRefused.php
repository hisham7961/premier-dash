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

    /** A picture or a page of it takes more to be drawn than there is room for. */
    public const TOO_LARGE = 'too_large';

    /** Part of it is switched off, and whoever has the file can switch it on. */
    public const HIDES_A_LAYER = 'hides_a_layer';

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

    public static function tooLarge(): self
    {
        return new self(self::TOO_LARGE);
    }

    public static function hidesALayer(): self
    {
        return new self(self::HIDES_A_LAYER);
    }
}
