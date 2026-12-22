<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

use RuntimeException;

/**
 * Something inside a write said no after the write had begun.
 *
 * Thrown so the transaction rolls back whole, and turned back into a list of problems by whoever
 * opened it. It never reaches a controller.
 */
final class WriteRefused extends RuntimeException
{
    /** @param  list<string>  $problems */
    public function __construct(public readonly array $problems)
    {
        parent::__construct(implode(' ', $problems));
    }
}
