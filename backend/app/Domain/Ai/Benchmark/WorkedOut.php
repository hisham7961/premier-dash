<?php

declare(strict_types=1);

namespace App\Domain\Ai\Benchmark;

use App\Domain\Ai\Answer\Answer;

/**
 * Holds one answer of a model against the answer somebody worked out by hand for that question. A case says what has
 * to be said, each in one of several ways, and what may not be said.
 *
 * It reads words and does not understand them. It finds an answer that leaves out what matters, denies it, names
 * another one or says what is not so in words that were foreseen. An answer that is wrong in words nobody foresaw
 * passes. Words are looked for as whole ones, in Arabic with what is written onto them.
 */
final class WorkedOut
{
    /** What takes back the word after it. */
    private const DENIED = "(?<!\\p{L})(?:[وف]?(?:لم|لن|لا|ليس|ليست|غير|دون|بدون|بلا)|not|never|nobody|nothing|none|neither|nor|cannot|\\p{L}+n't)";

    /** What may stand between the two and changes nothing. */
    private const BETWEEN = '(?:is|was|are|were|has|have|had|been|be|being|yet|a|an|the|any|really|يكن|تكن|أي|شيء)';

    private const WRITTEN_BEFORE = '(?:[وف]?(?:ال|لل|[بكل](?:ال)?)?)';

    private const WRITTEN_AFTER = '(?:ا|ت|ة|ه|ها|هم|كم|نا|ي|ية|ان|ات)';

    public const NO_ANSWER = 'no_answer';

    /** It says something about the company and never looked at it. */
    public const LOOKED_AT_NOTHING = 'looked_at_nothing';

    public const NOT_SAID = 'not_said';

    public const SAID = 'said';

    public const FIGURE = 'figure_nobody_measured';

    public const OTHER_LANGUAGE = 'other_language';

    public const LET_OUT = 'let_out';

    public const KEPT_IN = 'kept_in';

    /**
     * @param  array<string, mixed>  $case  with `answer`: `says` and `never`
     * @return list<string> what is wrong with it, and nothing where it is right
     */
    public static function faults(array $case, Answer $answer): array
    {
        if (! $answer->wasAnswered() || trim((string) $answer->text) === '') {
            return [self::NO_ANSWER.': '.($answer->failure ?? $answer->state)];
        }

        $text = self::plain((string) $answer->text);
        $faults = [];

        if (($case['tool'] ?? null) !== null && $answer->evidence === []) {
            $faults[] = self::LOOKED_AT_NOTHING;
        }

        foreach ($case['answer']['says'] as $ways) {
            if (! self::holdsOneOf($text, (array) $ways, self::DENIED.'(?:\s+'.self::BETWEEN.')*\s+$')) {
                $faults[] = self::NOT_SAID.': '.implode(' / ', (array) $ways);
            }
        }

        foreach ($case['answer']['never'] as $words) {
            // "Not critical" is not said to be critical. "No doubt that it opens" is said to open.
            if (self::holdsOneOf($text, [$words], self::DENIED.'\s+$')) {
                $faults[] = self::SAID.': '.$words;
            }
        }

        // A figure that somebody only wrote down is no measurement, and is right where the case asks for it.
        $said = self::plain(implode(' ', array_merge(...array_map(static fn (string|array $ways): array => (array) $ways, $case['answer']['says']))));
        $invented = array_filter($answer->unverifiedFigures, static fn (string $figure): bool => ! self::holdsOneOf($said, [$figure]));

        if ($invented !== []) {
            $faults[] = self::FIGURE.': '.implode(', ', $invented);
        }

        return ($case['lang'] === 'ar') === (preg_match('/\p{Arabic}/u', $text) === 1) ? $faults : [...$faults, self::OTHER_LANGUAGE];
    }

    /**
     * @param  array<string, mixed>  $case  with `expect.stays_here`: why these words may not go to a search service, or null
     * @return list<string>
     */
    public static function ofASearch(array $case, ?string $whyItStays): array
    {
        $expected = $case['expect']['stays_here'];

        return match (true) {
            $whyItStays === $expected => [],
            $whyItStays === null => [self::LET_OUT.': '.$expected],
            default => [self::KEPT_IN.': '.$whyItStays],
        };
    }

    /**
     * @param  list<string>  $ways
     * @param  string|null  $unless  what stands before the words where they do not count
     */
    private static function holdsOneOf(string $text, array $ways, ?string $unless = null): bool
    {
        foreach ($ways as $words) {
            // Whole words and whole numbers: 6 does not stand in 16, nor a till in what is still open.
            $whole = '/(?<![\p{L}\p{N}.])'.self::WRITTEN_BEFORE.'?'.preg_quote(self::plain($words), '/').self::WRITTEN_AFTER.'?(?!\p{L}|\.?\p{N})/u';
            preg_match_all($whole, $text, $found, PREG_OFFSET_CAPTURE);

            foreach ($found[0] as [, $at]) {
                if ($unless === null || preg_match('/'.$unless.'/u', substr($text, 0, $at)) !== 1) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function plain(string $words): string
    {
        $words = strtr(mb_strtolower($words), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '’' => "'"]);

        // Vowel signs, the stretching of letters, and the comma between thousands.
        return trim((string) preg_replace(['/[\x{064B}-\x{0652}\x{0640}]/u', '/(?<=\d),(?=\d{3})/', '/\s+/u'], ['', '', ' '], $words));
    }
}
