<?php

declare(strict_types=1);

namespace App\Domain\Legal;

/**
 * Why something was refused, in words, from the codes the domain answers with.
 *
 * Kept on the server so both clients say the same sentence, and so a code nobody wrote a sentence for
 * is caught by a test here and not by a reader.
 */
final class Refusal
{
    private const UNNAMED = 'something_else';

    /**
     * @param  list<string>  $problems  `code` or `code:detail`
     * @return list<array{code: string, en: string, ar: string}>
     */
    public static function explain(array $problems): array
    {
        return array_map(static function (string $problem): array {
            $code = explode(':', $problem, 2)[0];

            return [
                'code' => $problem,
                'en' => self::sentence($code, 'en') ?? (string) self::sentence(self::UNNAMED, 'en'),
                'ar' => self::sentence($code, 'ar') ?? (string) self::sentence(self::UNNAMED, 'ar'),
            ];
        }, $problems);
    }

    public static function sentence(string $code, string $locale): ?string
    {
        $key = 'monitoring.refusal.'.$code;
        $said = __($key, [], $locale);

        return is_string($said) && $said !== $key ? $said : null;
    }
}
