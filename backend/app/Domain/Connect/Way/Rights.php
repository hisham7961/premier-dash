<?php

declare(strict_types=1);

namespace App\Domain\Connect\Way;

use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\ManifestCheck;

/** What a right reaches, as the provider tells it, held against what the manifest asks for and what it refuses. */
final class Rights
{
    /** @return list<string>|null what was told, or null where nothing was */
    public static function told(mixed $scopes): ?array
    {
        if (is_string($scopes)) {
            $scopes = preg_split('/[\s,]+/', trim($scopes), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }

        return is_array($scopes) ? array_values(array_unique(array_map(strval(...), array_filter($scopes, is_scalar(...))))) : null;
    }

    /**
     * Rights that could change something and are not among those the manifest asks for: those it names, and those whose
     * own name says so, because nobody can list every word of a provider. Where the manifest says why it asks for a right
     * that could write, only those it names count.
     *
     * @param  list<string>|null  $told
     * @return list<string>
     */
    public static function tooWide(Manifest $manifest, ?array $told): array
    {
        $refuses = array_map(strval(...), (array) ($manifest->auth['refuses'] ?? []));

        return array_values(array_filter($told ?? [], static fn (string $right): bool => ! in_array($right, $manifest->auth['reads'], true)
            && (array_any($refuses, static fn (string $pattern): bool => fnmatch($pattern, $right, FNM_CASEFOLD | FNM_NOESCAPE))
                || (! isset($manifest->auth['wide']) && ManifestCheck::isWide($right) && preg_match('/read[_.-]?only$/i', $right) !== 1))));
    }

    /**
     * What came beside what was asked for, or beside what somebody agreed to. Whoever asks through the page of the provider
     * gets what they asked for or nothing.
     *
     * @param  list<string>|null  $told
     * @param  list<string>|null  $allowed  what somebody agreed to for this account; null for what the manifest asks for
     * @return list<string>
     */
    public static function beyond(Manifest $manifest, ?array $told, ?array $allowed = null): array
    {
        return array_values(array_diff($told ?? [], $allowed ?? $manifest->auth['reads'], (array) ($manifest->auth['consent']['harmless'] ?? [])));
    }

    /**
     * What was asked for and did not come.
     *
     * @param  list<string>|null  $told
     * @return list<string>
     */
    public static function missing(Manifest $manifest, ?array $told): array
    {
        return $told === null ? [] : array_values(array_diff($manifest->auth['reads'], $told));
    }

    /** Whether anybody can say how far the right of this provider reaches. */
    public static function canBeTold(Manifest $manifest): bool
    {
        return isset($manifest->auth['granted']) || isset($manifest->auth['gives']['scopes']) || isset($manifest->auth['consent']['gives']['scopes']);
    }
}
