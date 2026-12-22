<?php

declare(strict_types=1);

namespace App\Domain\Support;

use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * A request that was understood and refused, with its reason in both languages.
 *
 * For a sentence that names something of the request's own, such as how many rows it came to. One that
 * is always the same words has its Arabic in `lang/ar.json`.
 */
final class RefusedInBoth extends UnprocessableEntityHttpException
{
    public function __construct(string $english, public readonly string $arabic)
    {
        parent::__construct($english);
    }
}
