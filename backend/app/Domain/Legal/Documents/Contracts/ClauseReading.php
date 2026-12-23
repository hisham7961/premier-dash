<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Contracts;

/**
 * What is held against the words a model gave for a clause before anybody is shown them.
 *
 * A figure in them is one it made up, and so is a law: nobody told it either. Such an answer is thrown
 * away whole, because a clause with a hole cut in it is nobody's sentence.
 */
final class ClauseReading
{
    /** Numbers written out, from the ones a period or a share is agreed in, in the letters `Folded` leaves. "One" and "two" are words of any sentence. */
    private const IN_WORDS = '/\b(?:three|four|five|six|seven|eight|nine|ten|eleven|twelve|(?:thir|four|fif|six|seven|eigh|nine)teen|(?:twen|thir|for|fif|six|seven|eigh|nine)ty|hundred|thousand|million|per\s?cent)\b'
        .'|(?<!\p{L})[وبل]?(?:ال)?(?:ثلاثه?|اربعه?|خمسه?|سته?|سبعه?|ثمان(?:ي|يه)?|تسعه?|عشره?|(?:عشر|ثلاث|اربع|خمس|ست|سبع|ثمان|تسع)(?:ون|ين)|(?:ما|م)يه|مايتين|ميتين|الفا?|مليون)(?!\p{L})/iu';

    /** A law, a decree or a court by name. What governs a contract is for the people who sign it. */
    private const A_LAW = '/\b(?:civil|commercial|companies|labou?r|arbitration)\s+(?:code|law|act)\b|\b(?:decree|legislative|federal\s+law)\b'
        .'|(?<!\p{L})(?:ال)?(?:مرسوم|مجله الاحكام|القانون المدني|قانون التجاره|قانون الشركات|قانون العمل|قانون التحكيم)(?!\p{L})/iu';

    /** @param  list<string>  $languages */
    public static function problemWith(ClauseWorded $said, array $languages): ?string
    {
        $words = array_filter([
            in_array(ContractVocabulary::ENGLISH, $languages, true) ? (string) $said->text : null,
            in_array(ContractVocabulary::ARABIC, $languages, true) ? (string) $said->textAr : null,
        ], is_string(...));

        foreach ($words as $text) {
            if (trim($text) === '' || mb_strlen($text) > ContractVocabulary::LONGEST_CLAUSE) {
                return ClauseWorded::UNREADABLE;
            }

            $plain = ContractPlaces::plain($text);

            if (preg_match('/\p{N}/u', $plain) === 1 || preg_match(self::IN_WORDS, $plain) === 1) {
                return 'model_gave_a_figure';
            }

            if (preg_match(self::A_LAW, $plain) === 1) {
                return 'model_named_a_law';
            }
        }

        return null;
    }
}
