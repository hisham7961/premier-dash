<?php

declare(strict_types=1);

namespace App\Domain\Ai\Answer;

/**
 * Every sentence of an answer that settles a question of law, and every law it cites by number.
 *
 * {@see FigureCheck} does this for numbers. A model asked about a country it has read about will say
 * what its law requires whatever the instructions tell it, and it will name the article. Neither is
 * worth anything here unless an approved rule stands behind it, so the application looks for both
 * itself and does not ask the model whether it kept to the rules.
 *
 * It reads words and understands nothing. What it finds is a sentence with a word that settles
 * something ("must", "is exempt", "is due") and a word that says the matter is law ("tax", "licence"),
 * unless the sentence itself says that the thing is not known. A sentence it misses is still under the
 * statement every legal answer carries; one it finds wrongly is quoted, so it can be argued with.
 */
final class LegalClaims
{
    /** Words that settle something. One ending in `*` is the beginning of several. */
    private const SETTLES = [
        'must', 'shall', 'is required', 'are required', 'required to', 'required by', 'requires', 'require', 'obliged', 'obligated',
        'have to', 'has to', 'need to', 'needs to', 'mandatory', 'compulsory', 'is due', 'are due', 'due by', 'due on', 'falls due',
        'is compliant', 'are compliant', 'fully compliant', 'in compliance', 'complies', 'is exempt', 'are exempt', 'exempt from',
        'not required', 'no need', 'no obligation', 'not subject', 'is subject', 'are subject', 'is liable', 'are liable',
        'is permitted', 'is allowed', 'are allowed', 'not allowed', 'is prohibited', 'are prohibited', 'is forbidden', 'is illegal',
        'is legal', 'is lawful', 'the deadline is', 'the rate is', 'the penalty is', 'the fine is', 'owes', 'owe',
        'يجب', 'يتوجب', 'يتعين', 'يلزم', 'تلزم', 'ملزم', 'ملزمه', 'الزامي', 'الزاميه', 'مطلوب', 'مطلوبه', 'واجب', 'واجبه', 'لا بد', 'مستحق',
        'مستحقه', 'تستحق', 'يستحق', 'ممتثل', 'ممتثله', 'معفي', 'معفاه', 'لا حاجه', 'لا التزام', 'خاضع', 'خاضعه', 'تخضع', 'يخضع', 'مسموح',
        'محظور', 'ممنوع', 'غير قانوني', 'الموعد النهائي هو', 'النسبه هي', 'الغرامه هي',
    ];

    /** Words that say the matter is law and not the business. */
    private const OF_LAW = [
        'tax*', 'vat', 'gst', 'zakat', 'licen*', 'registration*', 'register*', 'filing*', 'tax return', 'law', 'laws', 'legislation',
        'regulation*', 'decree*', 'authority', 'ministry', 'permit*', 'compliance', 'compliant', 'complies', 'penalt*', 'fine', 'fines',
        'statut*', 'customs', 'withholding', 'court*', 'obligation*', 'legal*', 'article', 'audit report', 'beneficial owner*',
        'commercial register', 'trade licence', 'social security', 'municipality',
        'ضريب', 'زكاه', 'رخصه', 'ترخيص', 'تراخيص', 'تسجيل', 'اقرار', 'قانون', 'لائحه', 'لوائح', 'مرسوم', 'هيئه', 'وزاره', 'تصريح',
        'امتثال', 'ممتثل', 'غرام', 'عقوب', 'نظامي', 'جمارك', 'استقطاع', 'محكمه', 'التزام', 'سجل تجاري', 'التامينات', 'بلديه', 'المستفيد الحقيقي',
    ];

    /** A sentence with one of these says that the thing is open, or whom to ask, and settles nothing. */
    private const LEAVES_IT_OPEN = [
        'cannot', 'can not', "can't", 'could not', 'unknown', 'not known', 'no approved', 'not approved', 'not stated', 'does not state',
        'not established', 'not determined', 'whether', 'may be', 'might', 'not possible', 'unable', 'not on record', 'no record',
        'adviser', 'advisor', 'not available', 'unavailable', 'is not covered', 'not covered', 'nothing here', 'this platform does not',
        'لا يمكن', 'تعذر', 'يتعذر', 'غير معلوم', 'غير معلومه', 'غير معروف', 'لا توجد قاعده معتمده', 'لا قاعده معتمده', 'بلا قاعده', 'غير معتمد',
        'ما اذا', 'هل ', 'ربما', 'قد يكون', 'قد تكون', 'مستشار', 'غير متاح', 'غير متوفر', 'غير مغطي', 'لا يوجد سجل', 'لا يقرر', 'لم يحدد',
    ];

    private const DIGITS = ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'];

    /**
     * How a law, a decree or a decision is named by its number, once folded.
     *
     * Two groups: the number, and the year where one is written.
     */
    private const INSTRUMENT = '/(?:law|decree(?:[- ]law)?|act|regulation|resolution|decision|circular|order|قانون|مرسوم(?: بقانون)?|قرار|لائحه|تعميم)'
        .'(?: \p{L}+){0,3} (?:no\.?|number|nr\.?|#|رقم) ?\(?(\d{1,5})\)?(?:(?: of| for the year|\/| لسنه| لعام| سنه) ?\(?(\d{4})\)?)?/u';

    /** An article or a section by number. */
    private const ARTICLE = '/(?:article|articles|section|clause|art\.|الماده|ماده|المواد|البند) (?:no\.? ?|رقم )?\(?(\d{1,4})\)?/u';

    /** A form by its code: a number, with or without letters before it. */
    private const FORM = '/(?:form|forms|النموذج|نموذج|الاستماره|استماره) (?:no\.? ?|number |رقم )?["“«(]?((?:(?!(?:of|to|in|for|and|or|at|on|by|with|within) )[a-z]{1,6}[- ]?)?\d{1,4}(?:[-.\/][a-z0-9]{1,6})?)(?![a-z0-9])/u';

    /**
     * The sentences that settle a question of law, as they were written.
     *
     * @return list<string>
     */
    public static function in(?string $text): array
    {
        $out = [];

        foreach (self::sentences((string) $text) as $sentence) {
            $folded = self::fold($sentence);

            if (self::asks($sentence)) {
                continue;
            }

            if (self::holds($folded, self::SETTLES) && self::holds($folded, self::OF_LAW) && ! self::holds($folded, self::LEAVES_IT_OPEN)) {
                $out[] = trim($sentence);
            }
        }

        return $out;
    }

    /**
     * The laws and articles the text cites that nothing given to the model names.
     *
     * Compared by number and year and not by words: a law held under its English title is the same law
     * in an Arabic answer.
     *
     * @param  string  $given  everything the tools handed over, as text
     * @return list<string> each citation as it was written
     */
    public static function unresolvedCitations(?string $text, string $given): array
    {
        $known = [];

        foreach (self::citationsIn(self::fold($given)) as $citation) {
            $known[$citation['kind'].':'.$citation['number']] = true;
            $known[$citation['kind'].':'.$citation['number'].'/'.$citation['year']] = true;
        }

        $out = [];

        foreach (self::citationsIn(self::fold((string) $text)) as $citation) {
            $key = $citation['kind'].':'.$citation['number'].($citation['year'] === null ? '' : '/'.$citation['year']);

            if (! isset($known[$key])) {
                $out[$citation['words']] = true;
            }
        }

        return array_map(strval(...), array_keys($out));
    }

    /**
     * The forms the text tells somebody to use, by code, that nothing given to the model names.
     *
     * A sentence that says a form is not known here sends nobody to fill one in, and is left alone.
     *
     * @param  string  $given  everything the tools handed over, as text
     * @return list<string> each form as it was written
     */
    public static function unknownForms(?string $text, string $given): array
    {
        $known = str_replace('\/', '/', self::fold($given));
        $out = [];

        foreach (self::sentences((string) $text) as $sentence) {
            $folded = self::fold($sentence);

            if (self::asks($sentence) || self::holds($folded, self::LEAVES_IT_OPEN)) {
                continue;
            }

            preg_match_all(self::FORM, $folded, $found, PREG_SET_ORDER);

            foreach ($found as $match) {
                if (preg_match('/(?<![a-z0-9])'.preg_quote($match[1], '/').'(?![a-z0-9])/u', $known) !== 1) {
                    $out[trim($match[0], ' "“«(')] = true;
                }
            }
        }

        return array_map(strval(...), array_keys($out));
    }

    /** @return list<array{kind: string, number: string, year: ?string, words: string}> */
    private static function citationsIn(string $folded): array
    {
        $out = [];

        foreach (['instrument' => self::INSTRUMENT, 'article' => self::ARTICLE] as $kind => $pattern) {
            preg_match_all($pattern, $folded, $found, PREG_SET_ORDER);

            foreach ($found as $match) {
                $out[] = [
                    'kind' => $kind,
                    'number' => ltrim($match[1], '0'),
                    'year' => ($match[2] ?? '') === '' ? null : $match[2],
                    'words' => trim($match[0]),
                ];
            }
        }

        return $out;
    }

    private static function asks(string $sentence): bool
    {
        return str_ends_with(trim($sentence), '?') || str_ends_with(trim($sentence), '؟');
    }

    /**
     * One sentence at a time. A full stop inside a figure or after "No" does not end one.
     *
     * @return list<string>
     */
    public static function sentences(string $text): array
    {
        $parts = preg_split('/(?<=[.!?؟؛;])(?<!\b[Nn]o\.)(?<!\b[Aa]rt\.)\s+|\R+/u', $text) ?: [];

        return array_values(array_filter(array_map(trim(...), $parts), static fn (string $part): bool => $part !== ''));
    }

    /**
     * Whether one of these words is in the sentence.
     *
     * A Latin word is matched whole. An Arabic one is not, because the article and the conjunction are
     * written onto the front of it.
     *
     * @param  list<string>  $words  each folded already
     */
    public static function holds(string $sentence, array $words): bool
    {
        foreach ($words as $word) {
            if (preg_match('/^[a-z\']/', $word) !== 1) {
                if (str_contains($sentence, $word)) {
                    return true;
                }

                continue;
            }

            $open = str_ends_with($word, '*');
            $pattern = '/(?<![a-z])'.preg_quote(rtrim($word, '*'), '/').($open ? '' : '(?![a-z])').'/u';

            if (preg_match($pattern, $sentence) === 1) {
                return true;
            }
        }

        return false;
    }

    /** Lower case, plain Arabic letters, Western digits and single spaces. */
    public static function fold(string $text): string
    {
        $text = strtr(mb_strtolower($text), self::DIGITS);
        $text = preg_replace('/[\x{064B}-\x{0652}\x{0640}\x{200E}\x{200F}\x{2066}-\x{2069}]/u', '', $text) ?? $text;
        $text = strtr($text, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ة' => 'ه', '’' => "'"]);

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }
}
