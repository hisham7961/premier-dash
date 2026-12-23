<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use App\Domain\Approvals\ApprovalWords;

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
            $family = explode(':', $problem, 2)[0];

            // Where there are no words here for what the gate refused, the gate has them.
            if (self::sentence($problem, 'en') === null && self::sentence($family, 'en') === null && isset(ApprovalWords::SENTENCES[$problem])) {
                [$english, $arabic] = ApprovalWords::SENTENCES[$problem];

                return ['code' => $problem, 'en' => $english, 'ar' => $arabic];
            }

            // `missing:url` has words of its own. A code without any is said as its family is.
            $code = match (true) {
                self::sentence($problem, 'en') !== null => $problem,
                self::sentence($family, 'en') !== null => $family,
                default => self::UNNAMED,
            };

            return [
                'code' => $problem,
                'en' => (string) self::sentence($code, 'en'),
                'ar' => (string) self::sentence($code, 'ar'),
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
