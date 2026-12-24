<?php

declare(strict_types=1);

namespace App\Domain\Legal\Discovery;

use App\Domain\Support\Reading\DatesInText;
use App\Domain\Support\Reading\Folded;

/**
 * The day a text says it takes effect, with the words that say so.
 *
 * Kept only where a sentence names one day and nothing but words of link stand between it and the words on taking
 * effect. Any other day near such words is one of publication, of an exception, of another rule or of a refusal,
 * and is a question for a person, who is given the sentence and why no day was taken from it.
 */
final readonly class ObservedDays
{
    public const SEVERAL = 'several_days';

    public const DAY_OR_MONTH = 'day_or_month';

    public const COUNTED = 'counted_from_another_day';

    public const NOT_PLAIN = 'not_said_plainly';

    private const SAYS_IT = '/(?:effective (?:from|as of|on|date)|(?:come|comes|coming|enter|enters)\s+into\s+(?:force|effect)|in\s+force\s+(?:from|as of|on)|with effect from|takes? effect (?:from|on)'
        .'|(?<!\p{L})[وف]?(?:(?:يعمل|العمل) (?:به(?:ا|ذا|ذه)?|باحكام\p{L}*)|يسري|تسري|نافذ[اه]?|تاريخ (?:السريان|النفاذ)|دخول\p{L}* حيز (?:النفاذ|التنفيذ))(?!\p{L}))/ui';

    /** What may stand between the words and their day. */
    private const LINKS = '/^(?:[\s:,،()-]|(?<!\p{L})(?:on|from|as|of|the|is|be|date|day|this|in|full|monday|tuesday|wednesday|thursday|friday|saturday|sunday'
        .'|اعتبارا|ابتداء|بدءا|من|في|هو|تاريخ|بتاريخ|يوم|اليوم|الموافق|هذا|هذه|القانون|القرار|النظام|المرسوم|اللائحه|التعميم|احكام|احكامه|احكامها|السبت|الاحد|الاثنين|الثلاثاء|الاربعاء|الخميس|الجمعه|م)(?!\p{L}))*$/ui';

    /** The same day by the other calendar, where the one kept here follows it. */
    private const OTHER_CALENDAR = '/\d{1,2}\s+\p{L}+(?:\s+\p{L}+)?\s+\d{4}\s*(?:ه|هجري\p{L}*)?\s*(?=[(،,]?\s*الموافق)/u';

    private const COUNTS = '/(?<!\p{L})(?:after|following|later|within|days?|weeks?|months?|years?|periods?|publi\p{L}*|gazett\p{L}*|issu\p{L}*|sign\p{L}*|promulgat\p{L}*|approv\p{L}*'
        .'|بعد|التالي|خلال|يوما|ايام|اشهر|شهر|شهرين|سنه|(?:\p{L}{0,3})?(?:نشر|صدور|اصدار|توقيع)\p{L}*|\p{L}*الجريده)(?!\p{L})/ui';

    /** Before the words: they are denied, or tell of a time that is over. */
    private const DENIED = '/(?<!\p{L})(?:not|never|no longer|nor|cannot|was|were|had|been|[وف]?(?:لا|لن|لم|ليس\p{L}*|غير|كان\p{L}*))(?!\p{L})/ui';

    /** After the day: it is an end, hangs on something, or belongs to a rule that is over. */
    private const TAKEN_BACK = '/(?<!\p{L})(?:was|were|until|till|if|unless|subject to|provided|repeal\p{L}*|replac\p{L}*|abolish\p{L}*|ceas\p{L}*|supersed\p{L}*|no longer'
        .'|[وف]?(?:كان\p{L}*|حتي|اذا|بشرط|ما لم|الغي\p{L}*|يلغي|تلغي|ملغي|استبدل\p{L}*|يستبدل))(?!\p{L})/ui';

    private const EXCEPTS = '/(?<!\p{L})(?:except\p{L}*|other than|save for|save that|with the exception|باستثناء|عدا|ما عدا|فيما عدا|ويستثني|يستثني|الا)(?!\p{L})/ui';

    /** Without these before them, the words tell of a state and not of a beginning. */
    private const IN_FORCE = '/^in\s+force/i';

    /** Letters between the words and a day they may speak of. */
    private const WITHIN = 90;

    private function __construct(public ?string $day, public ?string $quote, public ?string $doubt) {}

    public static function in(?string $words): self
    {
        $found = [];
        $doubt = null;

        foreach (self::sentences((string) $words) as $sentence) {
            [$day, $why] = self::of(Folded::text($sentence));
            $quote = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $sentence)), 0, 400);

            if ($why !== null) {
                $doubt ??= [$why, $quote];
            } elseif ($day !== null) {
                $found[$day] ??= $quote;
            }
        }

        return match (true) {
            count($found) > 1 => new self(null, reset($found), self::SEVERAL),
            $doubt !== null => new self(null, $doubt[1], $doubt[0]),
            default => new self(array_key_first($found), $found === [] ? null : reset($found), null),
        };
    }

    /** @return array{0: ?string, 1: ?string} the day, or why the one that is named is not taken */
    private static function of(string $sentence): array
    {
        $dates = DatesInText::in($sentence);
        $said = $dates === [] || preg_match_all(self::SAYS_IT, $sentence, $all, PREG_OFFSET_CAPTURE) < 1 ? [] : $all[0];
        $near = array_filter($said, static fn (array $one): bool => array_any($dates, static fn (array $date): bool => $date['at'] >= $one[1]
            ? self::WITHIN * 2 >= $date['at'] - $one[1] - strlen($one[0]) : self::WITHIN * 2 >= $one[1] - $date['at'] - $date['length']));

        if ($near === []) {
            return [null, null];
        }

        if (count(array_unique(array_column($dates, 'date'))) > 1) {
            return [null, self::SEVERAL];
        }

        $why = self::NOT_PLAIN;

        foreach ($near as [$words, $at]) {
            $end = $at + strlen($words);
            $date = array_find($dates, static fn (array $one): bool => $one['at'] >= $end);
            // Without a day of their own the words are followed by what it is counted from.
            $between = substr($sentence, $end, $date === null ? null : $date['at'] - $end);

            if ($date === null || preg_match(self::LINKS, (string) preg_replace(self::OTHER_CALENDAR, '', $between)) !== 1) {
                $why = preg_match(self::COUNTS, $between) === 1 ? self::COUNTED : $why;

                continue;
            }

            $before = substr($sentence, 0, $at);
            $after = substr($sentence, $date['at'] + $date['length']);
            // The same words once more, after the day: something takes effect on another one.
            $isSaidAgain = array_any($said, static fn (array $one): bool => $one[1] > $date['at']);
            $isAState = preg_match(self::IN_FORCE, $words) === 1 && preg_match('/\b(?:be|is|are)\s+(?:brought\s+)?$/i', $before) !== 1;

            return match (true) {
                $isAState, preg_match(self::DENIED, self::clause($before)) === 1, preg_match('/\bnot\s*,/i', $before) === 1, preg_match(self::TAKEN_BACK, $after) === 1 => [null, self::NOT_PLAIN],
                $isSaidAgain, preg_match(self::EXCEPTS, $sentence) === 1 => [null, self::SEVERAL],
                $date['ambiguous'] => [null, self::DAY_OR_MONTH],
                default => [$date['date'], null],
            };
        }

        return [null, $why];
    }

    /**
     * Sentences, also where a paper broke them into lines: a line that goes on in small letters, or in a script that
     * has none, belongs to the one before it unless that one had come to its end or this one is a label of its own.
     *
     * @return list<string>
     */
    private static function sentences(string $words): array
    {
        $joined = (string) preg_replace('/(?<![.:؛;!?؟\s])[^\S\r\n]*\R[^\S\r\n]*(?=[\p{Ll}\p{Lo}\d])(?!\p{L}[^:\r\n]{0,30}:)/u', ' ', $words);

        return array_values(array_filter(preg_split('/\R+|(?<=[.؛;])\s+/u', $joined) ?: [], static fn (string $one): bool => trim($one) !== ''));
    }

    /** The part of a sentence the words stand in. What was said of something else before it is not said of them. */
    private static function clause(string $before): string
    {
        $parts = preg_split('/[,،](?=\s)|\s(?=and\s)|\s(?=و(?:يعمل|يسري|تسري))/u', $before) ?: [$before];

        return (string) end($parts);
    }
}
