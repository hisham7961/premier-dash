<?php

declare(strict_types=1);

namespace App\Http\Support;

use Illuminate\Http\JsonResponse;

/**
 * A refusal a person can act on: the machine's reasons, and a sentence for each in both languages.
 *
 * `problems` stays a list of keys, as every other refusal on this platform has it. `details` is the
 * same list as sentences. A key with no sentence of its own, such as one the approval gate returns,
 * is left out of `details` rather than shown to a reader as a key.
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
            'details' => self::sentences($problems, $catalogue),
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
     * @return list<array{code: string, en: string, ar: string}>
     */
    private static function sentences(array $problems, string $catalogue): array
    {
        $sentences = [];

        foreach (array_unique($problems) as $problem) {
            // What follows a colon is a value for a developer, and the sentence is about the key,
            // unless the catalogue has a sentence for the two of them together.
            $key = $catalogue.'.problems.'.$problem;
            $key = is_string(__($key, locale: 'en')) && trans()->has($key, 'en', false)
                ? $key
                : $catalogue.'.problems.'.explode(':', $problem)[0];
            $english = __($key, locale: 'en');

            if (is_string($english) && $english !== $key) {
                $sentences[] = ['code' => $problem, 'en' => $english, 'ar' => (string) __($key, locale: 'ar')];
            }
        }

        return $sentences;
    }

    /**
     * The same sentences where nothing was refused: what to know about something that was done, or
     * is still to be done. In the shape every other sentence of an answer has.
     *
     * @param  list<string>  $points
     * @return list<array{key: string, text: string, text_ar: string}>
     */
    public static function notes(array $points, string $catalogue): array
    {
        return array_map(
            static fn (array $said): array => ['key' => $said['code'], 'text' => $said['en'], 'text_ar' => $said['ar']],
            self::sentences($points, $catalogue),
        );
    }
}
