<?php

declare(strict_types=1);

namespace App\Domain\Access;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A request asked for several companies at once without the permission to combine them.
 *
 * 403 rather than a narrowed scope: a caller that asked about two companies and silently got
 * one would publish a figure labelled with both. V3 §8.
 */
final class CombinedScopeNotPermitted extends HttpException
{
    public function __construct()
    {
        parent::__construct(403, 'Combining companies into one figure requires the "View combined reports" permission.');
    }
}
