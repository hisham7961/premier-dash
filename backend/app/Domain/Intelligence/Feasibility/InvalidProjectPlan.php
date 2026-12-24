<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Feasibility;

use RuntimeException;

/** A plan that cannot be worked out as it was given, with the field that has to change. */
final class InvalidProjectPlan extends RuntimeException
{
    public function __construct(
        public readonly string $field,
        string $message,
        public readonly string $arabic,
    ) {
        parent::__construct($message);
    }
}
