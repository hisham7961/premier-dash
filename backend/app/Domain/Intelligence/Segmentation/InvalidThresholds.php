<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Segmentation;

use RuntimeException;

/** A threshold the engine refuses: the field it is about, and why, in both languages. */
final class InvalidThresholds extends RuntimeException
{
    public function __construct(public readonly string $field, string $message, public readonly string $arabic)
    {
        parent::__construct($message);
    }
}
