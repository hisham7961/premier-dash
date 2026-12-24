<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Reading;

use App\Domain\Support\Reading\DatesInText;
use App\Domain\Support\Reading\Folded;

/**
 * The clauses worth a person's attention in a contract, and what an authority's letter asks for.
 *
 * Finds sentences by the words such clauses are written with and quotes them. It gives no view of
 * what a clause means or whether it is fair. Every kind that was looked for is answered: with the
 * passages found, or with one row that says no passage of that kind was found in the text that was
 * read. That is all it can say. A clause worded in a way these patterns do not know, or standing on
 * a page nothing could read, is not found either, and the screens put it in those words.
 */
final class ClauseReader
{
    public const METHOD = 'patterns';

    public const VERSION = '2';

    /** A contract states dozens of duties. The first this many of a kind are put forward. */
    private const MOST_OF_ONE_KIND = 12;

    /** @var array<string, list<string>> clause => folded patterns */
    private const PATTERNS = [
        Clause::OBLIGATION => [
            // Somebody named in the contract, and what they shall do. "This agreement shall remain in
            // force" is a term of the contract and nobody's duty.
            '\b(?:part(?:y|ies)|distributor|supplier|tenant|landlord|less(?:ee|or)|buyer|seller|purchaser|company|customer|client|contractor|agent|licens(?:ee|or)|employ(?:ee|er)|borrower|lender|guarantor|provider|manufacturer)\s+(?:\S+\s+){0,3}?(?:shall|must|undertakes?|agrees?\s+to|is\s+(?:obliged|required)\s+to)\b',
            '(?<!\p{L})(?:و)?(?:يلتزم|تلتزم|يتعهد|تتعهد|يتعين\s+علي|يجب\s+علي)(?!\p{L})',
        ],
        Clause::AUTO_RENEWAL => [
            '\b(?:automatically|tacitly)\s+(?:be\s+)?(?:renew|extend)', '\b(?:renew|extend)(?:s|ed)?\s+(?:automatically|for\s+successive)',
            '\bautomatic\s+(?:renewal|extension)\b',
            '(?:يتجدد|تتجدد|يجدد|تجدد|يمدد)\s+(?:\S+\s+){0,3}?تلقايي', 'تجديد\s+(?:ال)?تلقايي', '(?:يتجدد|تتجدد)\s+لمده\s+مماثله',
        ],
        Clause::TERMINATION => [
            '\bterminat(?:e|es|ed|ion)\b', '\bcancel(?:led|lation)?\s+(?:this|the)\s+(?:agreement|contract)',
            '(?<!\p{L})(?:ب|ل|و)?(?:انهاء|فسخ|الغاء)\s+(?:هذا\s+)?(?:ال)?(?:عقد|اتفاقيه)', '(?:ينتهي|يفسخ)\s+(?:هذا\s+)?(?:ال)?عقد',
        ],
        Clause::PENALTY => [
            '\b(?:penalt(?:y|ies)|liquidated\s+damages|late\s+(?:payment\s+)?(?:fee|charge|interest))\b',
            '(?<!\p{L})(?:ال)?(?:شرط\s+(?:ال)?جزايي|غرامه|غرامات)(?!\p{L})', 'تعويض\s+(?:ال)?اتفاقي',
        ],
        Clause::UNLIMITED_LIABILITY => [
            '\bunlimited\s+liabilit', '\bliabilit(?:y|ies)\s+(?:\S+\s+){0,6}?(?:shall\s+be\s+unlimited|without\s+(?:any\s+)?limit)',
            '\bwithout\s+limitation\s+of\s+liability', 'مسيوليه\s+(?:\S+\s+){0,4}?غير\s+(?:ال)?محدوده', 'دون\s+حد\s+اقصي\s+(?:لل)?مسيوليه',
        ],
        Clause::INDEMNITY => [
            '\bindemnif(?:y|ies|ied|ication)\b', '\bhold\s+harmless\b', '\bindemnity\b',
            '(?:يعوض|تعويض)\s+(?:\S+\s+){0,5}?(?:عن\s+(?:اي|كافه|جميع)|ويبري)', 'ابراء\s+ذمه',
        ],
        Clause::EXCLUSIVITY => [
            '\bexclusive(?:ly|ity)?\s+(?:right|distribut|agen|suppl|territor|deal)', '\bexclusivity\b', '\bnon-?compet',
            '(?<!\p{L})(?:ال)?(?:حصري|حصريه|حصرا)(?!\p{L})', 'عدم\s+(?:ال)?منافسه',
        ],
        Clause::UNILATERAL_CHANGE => [
            '\b(?:at|in)\s+its\s+(?:sole|absolute)\s+discretion', '\bmay\s+(?:\S+\s+){0,4}?(?:amend|change|vary|revise)\s+(?:\S+\s+){0,6}?without\s+(?:the\s+)?(?:prior\s+)?(?:consent|notice)',
            '\breserves?\s+the\s+right\s+to\s+(?:amend|change|vary|revise)',
            'وفق(?:ا)?\s+(?:ل)?تقديره\s+(?:ال)?(?:مطلق|منفرد)', 'باراد(?:ه|ته)\s+(?:ال)?منفرده',
        ],
        Clause::DEMAND => [
            '\byou\s+are\s+(?:\S+\s+)?(?:requested|required|asked|instructed)\s+to\b', '\b(?:please|kindly)\s+(?:provide|submit|furnish|send|supply|present|produce|confirm|attend|pay|settle|remit|file|complete|correct|rectify|update|renew|return)\b',
            '\bwe\s+(?:request|require)\s+(?:that\s+)?(?:you|the\s+company)\b', '\b(?:must|shall)\s+(?:be\s+)?(?:submit|provide|furnish|pay)',
            '(?<!\p{L})(?:يرجي|نرجو|نامل)\s+(?:\S+\s+){0,2}?(?:تزويد|موافا|تقديم|ارسال|مراجع|سداد|تسديد|تسويه|تصحيح|تحديث|تجديد|استكمال|احضار|ابراز|التكرم|الحضور|توفير)',
            '(?<!\p{L})(?:يتعين|يتوجب|يجب)\s+علي(?:كم|\s+(?:ال)?(?:شركه|منشاه))', 'نطلب\s+منكم|مطلوب\s+منكم',
        ],
    ];

    /** @return list<Finding> */
    public function read(DocumentText $text, string $category): array
    {
        $looked = Clause::lookedForIn($category);

        if ($looked === [] || ! $text->hasWords()) {
            // Nothing was looked for, or there were no words to look in. Neither is "not found".
            return [];
        }

        $sentences = array_map(
            static fn (Passage $passage): array => [$passage, preg_replace('/\s+/u', ' ', Folded::text($passage->words)) ?? ''],
            Passages::sentences((string) $text->text, $text->paged),
        );

        $matched = array_fill_keys($looked, []);
        $said = [];

        // Duties last: a promise to indemnify is a duty as well, and is put forward once, as the
        // thing it most needs to be read as.
        $order = [...array_diff($looked, [Clause::OBLIGATION]), ...array_intersect($looked, [Clause::OBLIGATION])];

        foreach ($order as $clause) {
            $pattern = '/(?:'.implode('|', self::PATTERNS[$clause]).')/ui';

            foreach ($sentences as $index => [$passage, $folded]) {
                if (count($matched[$clause]) >= self::MOST_OF_ONE_KIND) {
                    break;
                }

                if (($clause === Clause::OBLIGATION && isset($said[$index])) || preg_match($pattern, $folded) !== 1) {
                    continue;
                }

                $said[$index] = true;
                $matched[$clause][] = Finding::found($clause, $passage, self::statedOn($folded), self::statedDays($folded));
            }
        }

        $findings = [];

        foreach ($matched as $clause => $found) {
            array_push($findings, ...($found === [] ? [Finding::notFound($clause)] : $found));
        }

        return $findings;
    }

    /**
     * The one date the passage states. Two dates in one sentence are two dates, and neither is picked.
     * A figure in it that could not be read may be the second.
     */
    private static function statedOn(string $folded): ?string
    {
        $dates = DatesInText::in($folded);

        return count($dates) === 1 && ! $dates[0]['ambiguous'] && ! str_contains($folded, DocumentText::LEFT_OUT) ? $dates[0]['date'] : null;
    }

    /** The one length of time, in days, that the passage states, on the same terms. */
    private static function statedDays(string $folded): ?int
    {
        $found = preg_match_all('/(?<!\d)(\d{1,3})\s*\)?\s*(?:calendar\s+|working\s+|business\s+)?(?:days?\b|days?\'|يوما?(?!\p{L})|ايام)/ui', $folded, $m);

        return $found === 1 && (int) $m[1][0] > 0 && ! str_contains($folded, DocumentText::LEFT_OUT) ? (int) $m[1][0] : null;
    }
}
