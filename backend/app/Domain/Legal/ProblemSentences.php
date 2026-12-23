<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use App\Domain\Approvals\ApprovalWords;

/**
 * Turning the codes a write is refused with into what a form says beside the field.
 *
 * A code may carry what it is about after a colon: `missing_document:filing_receipt`. The whole code
 * is looked for first and then the part before the colon, whose sentence may hold `{of}` for the
 * rest, in words.
 */
final class ProblemSentences
{
    /**
     * Whether there is a sentence for this code, or for the part before its colon.
     *
     * @param  array<string, array{0: string, 1: string}>  $sentences
     */
    public static function has(array $sentences, string $code): bool
    {
        return isset($sentences[$code]) || isset($sentences[explode(':', $code, 2)[0]]);
    }

    /**
     * @param  array<string, array{0: string, 1: string}>  $sentences  code => [English, Arabic]
     * @param  array{0: string, 1: string}  $otherwise  what is said about a code nobody has written for
     * @param  array<string, array{0: string, 1: string}>  $words  what a part after the colon is called
     * @param  list<string>  $codes
     * @return list<array{code: string, en: string, ar: string}>
     */
    public static function explain(array $sentences, array $otherwise, array $codes, array $words = []): array
    {
        return array_map(static function (string $code) use ($sentences, $otherwise, $words): array {
            [$head, $of] = [...explode(':', $code, 2), ''];
            // Where a page has no words for what the gate refused, the gate has.
            $said = $sentences[$code] ?? $sentences[$head] ?? ApprovalWords::SENTENCES[$code] ?? $otherwise;
            $called = $words[$of] ?? [str_replace('_', ' ', $of), str_replace('_', ' ', $of)];

            return [
                'code' => $code,
                'en' => str_replace('{of}', $called[0], $said[0]),
                'ar' => str_replace('{of}', $called[1], $said[1]),
            ];
        }, $codes);
    }
}
