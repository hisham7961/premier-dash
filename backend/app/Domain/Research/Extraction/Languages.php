<?php

declare(strict_types=1);

namespace App\Domain\Research\Extraction;

/** The language and the country a page says it is written for, as `ar-KW` says both. */
final class Languages
{
    public static function tag(?string $said): ?string
    {
        $said = strtr(trim((string) $said), '_', '-');

        if (preg_match('/^([a-z]{2,3})(?:-([a-z]{4}))?(?:-([a-z]{2}|\d{3}))?$/i', $said, $part) !== 1) {
            return null;
        }

        return implode('-', array_filter([strtolower($part[1]), ucfirst(strtolower($part[2] ?? '')), strtoupper($part[3] ?? '')]));
    }

    public static function market(?string $tag): ?string
    {
        return $tag !== null && preg_match('/-([A-Z]{2})$/', $tag, $part) === 1 ? $part[1] : null;
    }
}
