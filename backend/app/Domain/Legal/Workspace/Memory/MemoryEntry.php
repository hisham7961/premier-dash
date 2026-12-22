<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace\Memory;

/** The parts of one entry, spelled one way for every store. */
final class MemoryEntry
{
    /**
     * @param  array{en: ?string, ar: ?string}|null  $title
     * @param  array{en: string, ar: string}|null  $detail
     * @param  array{code: string, en: string, ar: string}|null  $state
     * @return array{title: ?array{en: string, ar: string}, detail: ?array{en: string, ar: string}, state: ?array{code: string, en: string, ar: string}, by: ?string, href: ?string, masked: bool}
     */
    public static function of(?array $title, ?array $detail = null, ?array $state = null, ?string $by = null, ?string $href = null, bool $masked = false): array
    {
        return [
            'title' => $title === null || $masked ? null : self::both((string) $title['en'], (string) ($title['ar'] ?? '')),
            'detail' => $detail,
            'state' => $state,
            'by' => $by,
            'href' => $href,
            // There are words, and this reader may not have them. The rest of the line is still theirs.
            'masked' => $masked,
        ];
    }

    /** @return array{en: string, ar: string} */
    public static function words(string $key): array
    {
        return ['en' => (string) __('legal_history.'.$key, [], 'en'), 'ar' => (string) __('legal_history.'.$key, [], 'ar')];
    }

    /** @return array{code: string, en: string, ar: string} */
    public static function state(string $code, ?array $label): array
    {
        return ['code' => $code, 'en' => $label['en'] ?? $code, 'ar' => $label['ar'] ?? $code];
    }

    /**
     * A name somebody typed in one language stands in both, since it is a name.
     *
     * @return array{en: string, ar: string}|null
     */
    private static function both(string $english, string $arabic): ?array
    {
        return match (true) {
            $english === '' && $arabic === '' => null,
            $english === '' => ['en' => $arabic, 'ar' => $arabic],
            $arabic === '' => ['en' => $english, 'ar' => $english],
            default => ['en' => $english, 'ar' => $arabic],
        };
    }
}
