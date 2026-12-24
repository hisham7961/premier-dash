<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Reading;

use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Support\Reading\AmountsInText;
use App\Domain\Support\Reading\DatesInText;
use App\Domain\Support\Reading\Folded;

/**
 * The numbers, dates, names, periods and amounts a document states beside a label.
 *
 * Labels in English and Arabic, matched against folded text, and nothing else: no model is asked
 * and nothing is inferred. A figure with no label near it is not proposed, because the reader of a
 * proposal is told what it is and an unlabelled number is only a number.
 *
 * What comes out is a proposal with the line it was read from. The recorded facts are not touched.
 */
final class ValueReader
{
    /** More than this from one document is a register or a statement, not a set of details to check. */
    private const MOST = 60;

    /**
     * Kinds of number, each with the labels it is printed under. Order matters: a longer label comes
     * before a shorter one it contains.
     */
    private const IDENTIFIERS = [
        'tax_registration' => '(?:tax\s+registration|vat(?:\s+registration)?|tax\s+identification)\s*(?:no|number|#)|\btrn\b|رقم\s+(?:ال)?تسجيل\s+(?:ال)?ضريبي|(?:ال)?رقم\s+(?:ال)?ضريبي',
        'commercial_registration' => '(?:commercial\s+(?:registration|register|registry))\s*(?:no|number|#)|\bc\.?r\.?\s*(?:no|number|#)|رقم\s+(?:ال)?(?:سجل|قيد)\s+(?:ال)?تجاري|(?:ال)?سجل\s+(?:ال)?تجاري\s+رقم',
        'licence' => 'licen[cs]e\s*(?:no|number|#)|رقم\s+(?:ال)?(?:رخصه|ترخيص)|(?:ال)?(?:رخصه|ترخيص)\s+رقم',
        'certificate' => 'certificate\s*(?:no|number|#)|رقم\s+(?:ال)?شهاده',
        'approval' => '(?:approval|permit)\s*(?:no|number|#)|رقم\s+(?:ال)?(?:موافقه|تصريح)',
        'contract' => '(?:contract|agreement)\s*(?:no|number|#|ref)|رقم\s+(?:ال)?(?:عقد|اتفاقيه)',
        'letter' => '(?:our\s+)?(?:reference|ref)\s*(?:no|number|#)?|(?:letter|notice|circular)\s*(?:no|number|#)|رقم\s+(?:ال)?(?:كتاب|اشعار|مرجع|معامله|خطاب)|(?:ال)?رقم\s+(?:ال)?مرجعي|اشارتنا',
    ];

    /** What a sentence calls the paper it stands in when it says that it begins or ends. */
    private const THE_PAPER = '(?:agreement|contract|lease|tenancy|term|it)\s+(?:(?:shall|will)\s+)?';

    private const THE_PAPER_AR = '(?:(?:هذا|هذه|العمل|بهذا|بهذه|به|بها|مده|سريان|صلاحيه|(?:ال)?مفعول|(?:ال)?عقد|(?:ال)?اتفاقيه|(?:ال)?ايجار)\s+){0,4}';

    /** What else begins and ends in a contract. The day of it is not the contract's. */
    private const NOT_THE_PAPER = '/(?:(?:financial|fiscal|accounting|tax|reporting)\s+(?:year|period)|(?:trial|probation(?:ary)?|notice|grace|rent[\s\-]free)\s+period|(?:ال)?(?:سنه|فتره)\s+(?:ال)?(?:ماليه|ضريبيه|محاسبيه|تجريبيه)|(?:فتره|مده)\s+(?:ال)?(?:تجربه|سماح|اخطار|اشعار))(?![^.;!?؟؛]*[.;!?؟؛]\s)/ui';

    /** Dates that are named by what stands before them. */
    private const DATES = [
        'expires' => ['(?:expiry|expiration)\s+date|date\s+of\s+expiry|(?:valid|effective|in\s+(?:full\s+)?(?:force|effect)(?:\s+and\s+effect)?|continues?|remains?)\s+(?:until|till|to|through|up\s+to)|expir(?:e|es|ing)\s+on|'.self::THE_PAPER.'(?:ends?|terminates?)\s+on|and\s+(?:(?:shall|will)\s+)?ends?\s+on'
            .'|تاريخ\s+(?:ال)?انتهاء|(?:صالح|ساري|سار|سريان|[يت]سري)[هت]?\s+'.self::THE_PAPER_AR.'(?:حتي|لغايه)|و?[يت]نتهي\s+'.self::THE_PAPER_AR.'(?:في|بتاريخ|يوم|العمل\s+به)', ProposedValue::CLEAR],
        'issued' => ['date\s+of\s+issue|issue\s+date|issued\s+on|تاريخ\s+(?:ال)?اصدار|صدر[ت]?\s+(?:في|بتاريخ)', ProposedValue::CLEAR],
        'effective' => ['effective\s+(?:date|from|as\s+of|on)|commenc(?:es?|ing)\s+on|commencement\s+date|'.self::THE_PAPER.'(?:begins?|starts?)\s+(?:on|from)|تاريخ\s+(?:ال)?(?:سريان|بدء|بدايه|نفاذ)|اعتبارا\s+من|و?[يت]بدا\s+'.self::THE_PAPER_AR.'(?:في|من|بتاريخ)', ProposedValue::CLEAR],
        'response_due' => ['(?:deadline|due\s+date|last\s+date|final\s+date)|(?:no|not)\s+later\s+than|on\s+or\s+before|(?:respond|reply|submit|submitted|provide|provided|received)\s+(?:\S+\s+){0,8}?by|(?:في\s+)?موعد\s+(?:نهايي\s+)?اقصاه|(?:ال)?موعد\s+(?:ال)?نهايي|اخر\s+موعد|قبل\s+(?:يوم|تاريخ)', ProposedValue::CLEAR],
        'dated' => ['^\s*(?:date|dated|التاريخ|تاريخ|تحريرا\s+في)', ProposedValue::LIKELY],
    ];

    private const NUMBERS_IN_WORDS = [
        'ten' => 10, 'fourteen' => 14, 'fifteen' => 15, 'twenty' => 20, 'thirty' => 30,
        'forty-five' => 45, 'sixty' => 60, 'ninety' => 90,
        'عشره' => 10, 'خمسه عشر' => 15, 'عشرين' => 20, 'عشرون' => 20, 'ثلاثين' => 30, 'ثلاثون' => 30,
        'ستين' => 60, 'ستون' => 60, 'تسعين' => 90, 'تسعون' => 90,
    ];

    private const ROLES = [
        'licensee' => 'licensee(?:\s+name)?|name\s+of\s+(?:the\s+)?licensee|اسم\s+(?:ال)?مرخص\s+له|(?:ال)?مرخص\s+له',
        'trade_name' => 'trade\s+name|company\s+name|(?:ال)?اسم\s+(?:ال)?تجاري|اسم\s+(?:ال)?(?:شركه|منشاه)',
        'first_party' => 'first\s+party|(?:ال)?طرف\s+(?:ال)?اول',
        'second_party' => 'second\s+party|(?:ال)?طرف\s+(?:ال)?ثاني',
        'landlord' => 'landlord|lessor|(?:ال)?موجر',
        'tenant' => 'tenant|lessee|(?:ال)?مستاجر',
        'supplier' => 'supplier|seller|(?:ال)?مورد|(?:ال)?بايع',
        'buyer' => 'buyer|purchaser|(?:ال)?مشتري',
        'distributor' => 'distributor|(?:ال)?موزع',
    ];

    /** More amounts than this are the lines of an invoice or an account, and nobody confirms those here. */
    private const MOST_AMOUNTS = 12;

    /** How far from its label a date or an amount can stand and still be what the label speaks of. */
    private const NEAR = 60;

    /**
     * What an amount is for, each with the words that say so. Order matters: "the fine payable" is a fine.
     */
    private const AMOUNTS = [
        'penalty' => ['penalt(?:y|ies)|fines?|surcharges?|(?:ال)?غرام(?:ه|ات)|(?:ال)?مخالف(?:ه|ات)\s+(?:ال)?ماليه|(?:ال)?جزاءات?\s+(?:ال)?ماليه?', ProposedValue::CLEAR],
        'contract_value' => ['(?:contract|agreement)\s+(?:value|price|sum|amount)|(?:value|price)\s+of\s+(?:the|this)\s+(?:contract|agreement)|purchase\s+price|قيمه\s+(?:هذا\s+|هذه\s+)?(?:ال)?(?:عقد|اتفاقيه)|ثمن\s+(?:ال)?(?:شراء|بيع)', ProposedValue::CLEAR],
        'rent' => ['rent(?:al)?|(?:ال)?ايجار|(?:ال)?اجره', ProposedValue::CLEAR],
        'capital' => ['(?:share|paid[\s\-]up|authori[sz]ed|issued|subscribed)\s+capital|راس\s*(?:ال)?مال', ProposedValue::CLEAR],
        'fee' => ['fees?|(?:ال)?رسوم|(?:ال)?رسم|(?:ال)?اتعاب', ProposedValue::CLEAR],
        'to_pay' => ['(?:amount|sum|balance|total|tax(?:es)?|duty|duties)\s+(?:\S+\s+){0,3}?(?:due|payable|owed|owing|outstanding|assessed|claimed)|pay|settle|remit|payment\s+of|(?:ال)?مستحق(?:ه|ات)?|(?:ال)?مطلوب\s+(?:سداده|دفعه)|سداد|دفع', ProposedValue::CLEAR],
        'amount' => ['amount|sum|value|total|(?:ال)?مبلغ|(?:ال)?قيمه|(?:ال)?اجمالي', ProposedValue::LIKELY],
    ];

    /** What an authority's letter wants to be paid. What a company's capital or its rent is, a letter only mentions. */
    public const OWED = ['penalty', 'to_pay', 'fee', 'amount'];

    /** @return list<string> what an amount read off a paper can be for */
    public static function amountKinds(): array
    {
        return array_keys(self::AMOUNTS);
    }

    /**
     * @param  string|null  $home  the currency of the place or the company the paper belongs to
     * @return list<ProposedValue>
     */
    public function read(DocumentText $text, string $category, ?string $home = null): array
    {
        if (! $text->hasWords()) {
            return [];
        }

        $lines = Passages::lines((string) $text->text, $text->paged);
        $found = [];

        // Only a letter waits for an answer. "Within 45 days" in a contract is a clause, and the
        // clause reader quotes it whole.
        $awaitsAnAnswer = in_array($category, [DocumentCategory::GOVERNMENT_CORRESPONDENCE, DocumentCategory::UNCLASSIFIED], true);
        // Statements are made of amounts. The figures of a year come from the books and not from here.
        $statesAmounts = ! in_array($category, [DocumentCategory::FINANCIAL_STATEMENT, DocumentCategory::AUDIT_REPORT], true);
        $amounts = 0;

        foreach ($lines as $index => $line) {
            $here = Folded::of($line->words);
            $next = isset($lines[$index + 1]) ? Folded::of($lines[$index + 1]->words) : null;
            $money = $statesAmounts && $amounts < self::MOST_AMOUNTS
                ? array_slice($this->amounts($here, $next, $line, $lines[$index + 1] ?? null, $home), 0, self::MOST_AMOUNTS - $amounts)
                : [];
            $amounts += count($money);

            foreach ([
                ...$this->identifiers($here, $next, $line, $lines[$index + 1] ?? null),
                ...$this->dates($here, $next, $line, $lines[$index + 1] ?? null, $awaitsAnAnswer),
                ...($awaitsAnAnswer ? $this->periods($here, $line) : []),
                ...$this->parties($here, $next, $line, $lines[$index + 1] ?? null),
                ...$money,
            ] as $value) {
                $found[$value->identity()] ??= $value->noSurerThan($text->ceilingOn($line->page));
            }

            if (count($found) >= self::MOST) {
                break;
            }
        }

        return array_values($found);
    }

    /** The label and the value on the line under it, quoted as the two lines they are. */
    private static function withNext(Passage $line, Passage $below): Passage
    {
        return new Passage($line->words."\n".$below->words, $line->line, $line->page, $line->section);
    }

    /** @return list<ProposedValue> */
    private function identifiers(Folded $here, ?Folded $next, Passage $line, ?Passage $below): array
    {
        $out = [];
        $taken = [];

        foreach (self::IDENTIFIERS as $kind => $label) {
            if (preg_match('/(?<!\p{L})(?:'.$label.')/ui', $here->text, $m, PREG_OFFSET_CAPTURE) !== 1) {
                continue;
            }

            $after = substr($here->text, $m[0][1] + strlen($m[0][0]));
            $number = self::number($after);
            $passage = $line;

            // Printed as a table: the label on one line and its value alone on the next.
            if ($number === null && trim($after, " \t:.#-") === '' && $next !== null && $below !== null) {
                $number = self::number($next->text);
                $passage = self::withNext($line, $below);
            }

            // One number on a line has one kind, the first and most specific label that claims it.
            if ($number === null || isset($taken[$number])) {
                continue;
            }

            $taken[$number] = true;
            $out[] = new ProposedValue(
                LegalFactKey::DOCUMENT_IDENTIFIER,
                ['kind' => $kind, 'number' => $number],
                $passage,
                $kind === 'letter' ? ProposedValue::LIKELY : ProposedValue::CLEAR,
            );
        }

        return $out;
    }

    /** A number after a label: letters, digits and separators, with at least one digit. */
    private static function number(string $after): ?string
    {
        if (preg_match('/^[\s.:#\-]*((?=[A-Z0-9\/\-.]*\d)[A-Z0-9][A-Z0-9\/\-.]{2,39})(?![\p{L}\d])/ui', $after, $m) !== 1) {
            return null;
        }

        $number = rtrim($m[1], '.-/');

        // A date after "Notice" or "Ref" is a date, and what stands beside a figure that could not be
        // read is a part of a number.
        return DatesInText::first($number) === null && ! str_starts_with(ltrim(substr($after, strlen($m[0]))), DocumentText::LEFT_OUT) ? $number : null;
    }

    /** @return list<ProposedValue> */
    private function dates(Folded $here, ?Folded $next, Passage $line, ?Passage $below, bool $awaitsAnAnswer): array
    {
        $dates = DatesInText::in($here->text);
        $out = [];
        $used = [];

        foreach (self::DATES as $kind => [$label, $confidence]) {
            if ($kind === 'response_due' && ! $awaitsAnAnswer) {
                continue;
            }

            if (preg_match_all('/(?<!\p{L})(?:'.$label.')/ui', $here->text, $labels, PREG_OFFSET_CAPTURE) === false) {
                continue;
            }

            foreach ($labels[0] as [$words, $at]) {
                $end = $at + strlen($words);
                $date = null;
                $passage = $line;

                if (preg_match(self::NOT_THE_PAPER, substr($here->text, 0, $at)) === 1) {
                    continue;
                }

                // The nearest date after the label, and near enough to belong to it.
                foreach ($dates as $candidate) {
                    if ($candidate['at'] >= $end && ! isset($used[$candidate['at']])) {
                        $date = self::isSpokenOf(substr($here->text, $end, $candidate['at'] - $end)) ? $candidate : null;

                        break;
                    }
                }

                if ($date === null && $next !== null && $below !== null && $dates === [] && trim(substr($here->text, $end), " \t:.-") === '') {
                    $date = DatesInText::first($next->text);
                    $date = $date !== null && self::isSpokenOf(substr($next->text, 0, $date['at'])) ? $date : null;
                    $passage = self::withNext($line, $below);
                } elseif ($date !== null) {
                    $used[$date['at']] = true;
                }

                if ($date === null) {
                    continue;
                }

                $out[] = new ProposedValue(
                    LegalFactKey::DOCUMENT_DATE,
                    ['kind' => $kind, 'date' => $date['date']],
                    $passage,
                    $date['ambiguous'] ? ProposedValue::UNSURE : $confidence,
                );
            }
        }

        return $out;
    }

    /** Whether a label speaks of what comes after these words: near enough, and with no figure in between that could not be read. */
    private static function isSpokenOf(string $between): bool
    {
        return mb_strlen($between) <= self::NEAR && ! str_contains($between, DocumentText::LEFT_OUT);
    }

    /**
     * "Within thirty (30) days of receipt", kept as a period and not turned into a date.
     *
     * What it runs from is recorded only where the sentence says so. The date it produces depends on
     * a day the paper cannot know, so working it out is left to whoever knows when it arrived.
     *
     * @return list<ProposedValue>
     */
    private function periods(Folded $here, Passage $line): array
    {
        $words = implode('|', array_map(preg_quote(...), array_keys(self::NUMBERS_IN_WORDS)));

        $pattern = '/(?:within|خلال)\s+(?:a\s+period\s+of\s+|فتره\s+|مده\s+)?(?:(?:لا\s+تتجاوز|اقصاها)\s+)?'
            .'(?:(?<word>'.$words.')\s*)?\(?\s*(?<digits>\d{1,3})?\s*\)?\s*'
            .'(?<type>calendar|working|business)?\s*(?:days?|يوما?|ايام)(?:\s+(?<typeAr>عمل|تقويمي))?'
            .'(?<rest>.{0,60})/ui';

        if (preg_match_all($pattern, $here->text, $matches, PREG_SET_ORDER) === false) {
            return [];
        }

        $out = [];

        foreach ($matches as $m) {
            $word = mb_strtolower($m['word'] ?? '');
            $digits = $m['digits'] ?? '';
            $days = $digits !== '' ? (int) $digits : (self::NUMBERS_IN_WORDS[$word] ?? 0);

            // "Thirty (15) days" contradicts itself, and picking one of the two would be a guess.
            if ($days === 0 || ($digits !== '' && $word !== '' && self::NUMBERS_IN_WORDS[$word] !== $days)) {
                continue;
            }

            $type = mb_strtolower($m['type'] ?? '');
            $typeAr = $m['typeAr'] ?? '';
            $rest = $m['rest'] ?? '';

            $out[] = new ProposedValue(LegalFactKey::DOCUMENT_PERIOD, [
                'kind' => 'response',
                'days' => $days,
                'day_type' => match (true) {
                    $type === 'working' || $type === 'business' || $typeAr === 'عمل' => 'working',
                    $type === 'calendar' || $typeAr === 'تقويمي' => 'calendar',
                    default => 'unstated',
                },
                'runs_from' => match (true) {
                    preg_match('/receipt|receiving|استلام|تسلم/ui', $rest) === 1 => 'receipt',
                    preg_match('/(?:date\s+of\s+(?:this|the)|تاريخ\s+(?:هذا|الاشعار|الكتاب|صدور))/ui', $rest) === 1 => 'issue',
                    default => 'unstated',
                },
            ], $line, ProposedValue::CLEAR);
        }

        return $out;
    }

    /**
     * Amounts of money, each with what the words beside it say it is for.
     *
     * An amount that is a limit ("not more than"), a share of something or so much for each day is not
     * what anybody owes, and is left in its sentence.
     *
     * @return list<ProposedValue>
     */
    private function amounts(Folded $here, ?Folded $next, Passage $line, ?Passage $below, ?string $home): array
    {
        $written = AmountsInText::in($here, $home);
        $explained = [];
        $out = [];

        foreach (self::AMOUNTS as $kind => [$label, $confidence]) {
            if (preg_match_all('/(?<!\p{L})(?:'.$label.')(?!\p{L})/ui', $here->text, $labels, PREG_OFFSET_CAPTURE) === false) {
                continue;
            }

            foreach ($labels[0] as [$words, $at]) {
                $end = $at + strlen($words);

                // "Including penalties" says what else is in an amount, and "the maximum fine" how high one can be.
                if (preg_match('/(?:including|inclusive\s+of|excluding|plus|maximum|minimum|highest|lowest|شامل(?:ه|ا)?|متضمن(?:ه|ا)?|بما\s+في(?:ها|\s+ذلك)|(?:ال)?حد\s+(?:ال)?(?:اقصي|ادني)|(?:اقصي|ادني))\s+(?:(?:the|any|all)\s+)?$/ui', substr($here->text, 0, $at)) === 1) {
                    continue;
                }

                [$found, $passage] = [self::nearest($here->text, $written, $explained, $at, $end, $kind), $line];

                // Printed as a table: what it is on one line, and the amount alone on the next.
                if ($found === null && $written === [] && $next !== null && $below !== null && trim(substr($here->text, $end), " \t:.-") === '') {
                    $under = AmountsInText::in($next, $home)[0] ?? null;

                    if ($under !== null && trim(substr($next->text, 0, $under['at']), " \t:.-") === '') {
                        [$found, $passage] = [$under, self::withNext($line, $below)];
                    }
                }

                // One amount is for one thing, the most particular that claims it.
                if ($found === null) {
                    continue;
                }

                $explained[$found['at']] = true;
                $out[] = new ProposedValue(
                    LegalFactKey::DOCUMENT_AMOUNT,
                    ['kind' => $kind, 'amount' => $found['amount'], 'currency' => $found['currency']],
                    $passage,
                    $found['sure'] ? $confidence : ProposedValue::UNSURE,
                );
            }
        }

        return $out;
    }

    /**
     * The amount a label speaks of: one that stands right before it, or the first after it.
     *
     * @param  list<array{amount: string, currency: string, at: int, length: int, sure: bool}>  $written
     * @param  array<int, true>  $explained  where the amounts stand that another label claimed
     * @return array{amount: string, currency: string, at: int, length: int, sure: bool}|null
     */
    private static function nearest(string $text, array $written, array $explained, int $at, int $end, string $kind): ?array
    {
        foreach ($written as $one) {
            $from = $one['at'] + $one['length'];

            // "AED 5,000 as a fine", and never "AED 5,000, fees".
            if ($from <= $at && ! isset($explained[$one['at']])
                && preg_match('/^[\s(\-]{1,3}(?:(?:as|being|for|in|of|عن|بصفه|قيمه|ك)\s+)?(?:(?:a|an|the|its)\s+)?$/ui', substr($text, $from, $at - $from)) === 1
                && self::isOwed($text, '', $one, $kind)) {
                return $one;
            }

            if ($one['at'] >= $end) {
                $between = substr($text, $end, $one['at'] - $end);

                return ! isset($explained[$one['at']]) && self::isSpokenOf($between)
                    && preg_match('/[.!?؟;]\s/u', $between) !== 1 && self::isOwed($text, $between, $one, $kind) ? $one : null;
            }
        }

        return null;
    }

    /** @param  array{at: int, length: int}  $one */
    private static function isOwed(string $text, string $between, array $one, string $kind): bool
    {
        $limit = '/(?:between|(?:not\s+)?(?:less|more)\s+than|not\s+exceed(?:ing)?|up\s+to|at\s+(?:least|most)|(?:maximum|minimum)(?:\s+of)?|(?:لا\s+)?(?:يقل|تقل|يزيد|تزيد|يتجاوز|تتجاوز)(?:\s+(?:عن|علي))?|بحد\s+(?:ادني|اقصي)|ما\s+بين|حتي)\s*(?:\S+\s+){0,2}$/ui';
        $each = '/^\W{0,3}(?:per|a|an|each|every|for\s+(?:each|every)|عن\s+كل|لكل|في)\s+(?:\S+\s+)?(?:day|week|month|unit|item|kilo|يوم|اسبوع|شهر|وحده|قطعه)|^\W{0,3}(?:daily|weekly|يوميا|اسبوعيا)/ui';

        // A rent or a fee is told by the month or the year, and its passage says which.
        return preg_match($limit, $between) !== 1
            && (in_array($kind, ['rent', 'fee'], true) || preg_match($each, substr($text, $one['at'] + $one['length'], 60)) !== 1);
    }

    /** @return list<ProposedValue> */
    private function parties(Folded $here, ?Folded $next, Passage $line, ?Passage $below): array
    {
        $out = [];

        foreach (self::ROLES as $role => $label) {
            // The label opens the line and a separator follows it. "The tenant shall pay" is a
            // sentence about a tenant and not a statement of who the tenant is.
            if (preg_match('/^\s*(?:the\s+)?(?:'.$label.')\s*(?:[:\/]|-\s)\s*/ui', $here->text, $m) !== 1) {
                continue;
            }

            $name = trim($here->cut(strlen($m[0]), strlen($here->text) - strlen($m[0])));
            $passage = $line;

            if ($name === '' && $next !== null && $below !== null && ! str_contains($next->text, ':')) {
                $name = trim($next->original);
                $passage = self::withNext($line, $below);
            }

            if (mb_strlen($name) < 3 || mb_strlen($name) > 160 || preg_match('/\p{L}{2}/u', $name) !== 1) {
                continue;
            }

            $out[] = new ProposedValue(
                LegalFactKey::DOCUMENT_PARTY,
                ['role' => $role, 'name' => $name],
                $passage,
                ProposedValue::CLEAR,
            );
        }

        return $out;
    }
}
