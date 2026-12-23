<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Approvals\ApprovalWords;
use Illuminate\Http\JsonResponse;

/**
 * A refusal a person can act on: the machine's reasons, and a sentence for each in both languages.
 *
 * `problems` stays a list of keys, as every other refusal on this platform has it. `details` is the
 * same list as sentences. What the approval gate refused is said in the gate's words where the page
 * has none of its own for it. A key nobody wrote a sentence for is left out of `details` rather than
 * shown to a reader as a key.
 */
final class Refusal
{
    /** What kind of refusal a status is, by its name in the `refusals` words. */
    private const KINDS = [
        401 => 'signed_out', 403 => 'forbidden', 404 => 'not_found', 405 => 'not_completed', 413 => 'too_large',
        429 => 'too_many', 500 => 'our_fault', 503 => 'unavailable',
    ];

    /** Said by the framework or the server in words meant for a developer, so never repeated. */
    private const NOT_FOR_A_READER = [405, 413, 429, 503];

    /**
     * What the platform says of itself when it stops a request: English, then Arabic.
     *
     * @return array{0: string, 1: string}
     */
    public static function words(string $kind): array
    {
        return [(string) __('refusals.'.$kind, locale: 'en'), (string) __('refusals.'.$kind, locale: 'ar')];
    }

    /**
     * A sentence written where the request was stopped, in both languages. Its Arabic is in `lang/ar.json`,
     * and one that has none there is said by the kind of refusal it is.
     *
     * @return array{0: string, 1: string}
     */
    public static function inBoth(string $said, int $status): array
    {
        [$english, $arabic] = self::words(self::KINDS[$status] ?? 'not_completed');

        if ($said === '' || in_array($status, self::NOT_FOR_A_READER, true)) {
            return [$english, $arabic];
        }

        if (preg_match('/\p{Arabic}/u', $said) === 1) {
            return [$english, $said];
        }

        // Only among the sentences themselves: a sentence is not a key, and part of it came with the request.
        return [$said, (string) (app('translator')->getLoader()->load('ar', '*', '*')[$said] ?? $arabic)];
    }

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

    /** @param  string  $sentence  in the catalogue, where the address has more to say than that it is not there */
    public static function notFound(string $catalogue, string $sentence = 'not_found'): JsonResponse
    {
        return response()->json([
            'message' => __("{$catalogue}.{$sentence}", locale: 'en'),
            'message_ar' => __("{$catalogue}.{$sentence}", locale: 'ar'),
        ], 404);
    }

    /**
     * @param  list<string>  $problems
     * @return list<array{code: string, en: string, ar: string}>
     */
    public static function sentences(array $problems, string $catalogue): array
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
            } elseif (isset(ApprovalWords::SENTENCES[$problem])) {
                [$english, $arabic] = ApprovalWords::SENTENCES[$problem];
                $sentences[] = ['code' => $problem, 'en' => $english, 'ar' => $arabic];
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
