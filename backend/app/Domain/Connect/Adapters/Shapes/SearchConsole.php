<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;

/**
 * A page the search led to, without what stands behind the question mark. Two addresses that differ only there stay two
 * rows, told apart by a digest, so that no click of either is lost.
 */
final class SearchConsole implements ShapesARow
{
    /** Where the page stands among the things the manifest asks for. */
    private const PAGE = 1;

    public function shape(string $dataset, array $told): array
    {
        $address = $told['keys'][self::PAGE] ?? null;

        if (! is_string($address)) {
            return [$told];
        }

        $page = substr($address, 0, strcspn($address, '?#'));

        return [$told + ['@page' => $page, '@address' => $page === $address ? $page : $page.'|'.substr(hash('sha256', $address), 0, 32)]];
    }
}
