<?php

declare(strict_types=1);

namespace App\Http\Support;

use Illuminate\Http\JsonResponse;

/**
 * A refusal a person can act on: the machine's reasons, and a sentence for each in both languages.
 *
 * `problems` stays a list of keys, as every other refusal on this platform has it. `reasons` is the
 * same list as sentences. A key with no sentence of its own, such as one the approval gate returns,
 * is left out of `reasons` rather than shown to a reader as a key.
 */
final class Refusal
{
    /**
     * @param  list<string>  $problems
     * @param  string  $catalogue  the language file holding `not_saved` and `problems`
     */
    public static function because(array $problems, string $catalogue, int $status = 422): JsonResponse
    {
        return response()->json([
            'message' => __($catalogue.'.not_saved', locale: 'en'),
            'message_ar' => __($catalogue.'.not_saved', locale: 'ar'),
            'problems' => array_values(array_unique($problems)),
            'reasons' => self::sentences($problems, $catalogue),
        ], $status);
    }

    public static function notFound(string $catalogue): JsonResponse
    {
        return response()->json([
            'message' => __($catalogue.'.not_found', locale: 'en'),
            'message_ar' => __($catalogue.'.not_found', locale: 'ar'),
        ], 404);
    }

    /**
     * @param  list<string>  $problems
     * @return list<array{key: string, text: string, text_ar: string}>
     */
    private static function sentences(array $problems, string $catalogue): array
    {
        $sentences = [];

        foreach (array_unique($problems) as $problem) {
            // What follows a colon is a value for a developer, and the sentence is about the key.
            $key = $catalogue.'.problems.'.explode(':', $problem)[0];
            $english = __($key, locale: 'en');

            if (is_string($english) && $english !== $key) {
                $sentences[] = ['key' => $problem, 'text' => $english, 'text_ar' => (string) __($key, locale: 'ar')];
            }
        }

        return $sentences;
    }
}
