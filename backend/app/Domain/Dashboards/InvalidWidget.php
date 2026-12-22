<?php

declare(strict_types=1);

namespace App\Domain\Dashboards;

use RuntimeException;

/**
 * A widget configuration that cannot be stored, and the field it went wrong on.
 *
 * Carried out as a 422 with the field named, so the builder can mark the control rather than
 * showing a sentence about a dashboard the owner is looking at.
 */
final class InvalidWidget extends RuntimeException
{
    public function __construct(public readonly string $field, string $message, public readonly ?string $arabic = null)
    {
        parent::__construct($message);
    }
}
