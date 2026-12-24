<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

use App\Domain\Strategy\Profile\Knowledge;

/** What a plan names by its key in the profile, in the words of the profile as its reader may see it. */
final class NamedInProfile
{
    /**
     * @param  list<string>|null  $keys
     * @return list<array{key: string, text: string, text_ar: string}>
     */
    public static function of(Knowledge $who, ?array $keys): array
    {
        $said = array_column(array_map(static fn ($one): array => ['key' => $one->key, 'one' => $one], [...$who->offers(), ...$who->segments()]), 'one', 'key');

        return array_map(static function (string $key) use ($said): array {
            $one = $said[$key] ?? null;
            // What the profile no longer names, or not to this reader, is told by its key alone.
            $name = $one?->name('en') ?? $one?->name('ar') ?? (is_string($one?->value) ? $one->value : $key);

            return ['key' => $key, 'text' => $name, 'text_ar' => $one?->name('ar') ?? $name];
        }, $keys ?? []);
    }
}
