<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Segmentation;

use RuntimeException;

/** A threshold the engine refuses, named so the HTTP layer can point at the field. */
final class InvalidThresholds extends RuntimeException
{
    public function __construct(public readonly string $field, string $message)
    {
        parent::__construct($message);
    }
}
