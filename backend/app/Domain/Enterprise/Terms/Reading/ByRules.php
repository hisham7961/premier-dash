<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Terms\Reading;

use App\Domain\Enterprise\Terms\Body;
use App\Domain\Legal\Modules\Records\Places;
use App\Domain\Support\Reading\DatesInText;
use App\Domain\Support\Reading\Folded;
use App\Domain\Support\Reading\NameInText;
use App\Models\EnterpriseTerm;

/**
 * What the sentences of a contract promise in numbers, found by the words such promises are written with, in English and
 * Arabic. No model is asked. A sentence is read for what it states and never followed: whatever it asks for, all that can
 * come of it is a proposal with this sentence beside it. What it does not say, or says so that it could mean two things, is
 * left out and has to be said by a person.
 */
final class ByRules
{
    /** By kind, the more telling words first. A sentence is proposed once for each kind it has the words and a number of. */
    private const array WORDS = [
        EnterpriseTerm::REBATE => '\brebates?\b|\bvolume\s+discounts?\b|\bdiscount\s+on\s+(?:annual|total|all)\b|(?:ال)?خصم\s+(?:ال)?(?:كمي(?:ه|ات)|سنوي|تشجيعي)|حسم\s+(?:ال)?(?:كمي(?:ه|ات)|سنوي)|(?:خصم|حسم|خصما|حسما)\s+(?:\S+\s+){0,10}(?:مشتريات|ما\s+زاد)',
        EnterpriseTerm::BONUS => '\bbonus(?:es)?\b|(?<!\p{L})(?:ال)?(?:مكافاه|بونص|حافز)(?!\p{L})',
        EnterpriseTerm::LEAST => '\bminimum\s+(?:\S+\s+){0,3}(?:order|purchase|quantity|volume|commitment)|\bmoq\b|\bnot\s+less\s+than\s+(?:\S+\s+){1,4}(?:pieces|units|pcs|cartons)|(?:ال)?حد\s+(?:ال)?ادني\s+(?:لل|من\s+ال|ل)?(?:ال)?(?:كمي|شراء|مشتريات|طلب)|كميه\s+لا\s+تقل',
        EnterpriseTerm::COMMISSION => '\bcommissions?\b|(?<!\p{L})(?:ال|ب)?(?:ال)?عمول(?:ه|ات)(?!\p{L})',
        EnterpriseTerm::SERVICE => '\buptime\b|\bavailab(?:le|ility)\b|\bservice\s+level\b|(?:ال)?توافر|نسبه\s+(?:ال)?(?:تشغيل|توفر)',
        EnterpriseTerm::CREDIT => '\bservice\s+credits?\b|\bcredit(?:ed)?\s+(?:\S+\s+){0,14}(?:late|delay)|\b(?:late|delay\w*)\s+(?:\S+\s+){0,14}(?:credit|deduct|penalt)|(?:خصم|حسم|غرامه|تعويض)\s+(?:\S+\s+){0,14}(?:تاخير|تاخر)|(?:تاخير|تاخر)\s+(?:\S+\s+){0,14}(?:خصم|حسم|غرامه|تعويض)',
        EnterpriseTerm::PAYMENT => '\b(?:pay(?:able|ment|s)?|paid|settle[ds]?)\b|(?<!\p{L})(?:و|ي|ت|ال)?(?:سداد|يسدد|تسدد|دفع|تدفع|يدفع|يستحق|تستحق)(?!\p{L})',
        EnterpriseTerm::DELIVERY => '\bdeliver(?:y|ed|s|ies)?\b|\blead\s+time\b|(?<!\p{L})(?:ال|يتم\s+)?(?:توريد|تسليم|تسلم|يسلم|تورد)(?!\p{L})',
        EnterpriseTerm::FEE => '\b(?:fees?|charges?)\b|(?<!\p{L})(?:ال)?(?:رسم|رسوم|اتعاب)(?!\p{L})',
        EnterpriseTerm::EXCLUSIVE => '\bexclusiv(?:e|ely|ity)\b|(?<!\p{L})(?:ال)?(?:حصري|حصريه|حصرا)(?!\p{L})',
        EnterpriseTerm::PRICE_LIST => '\b(?:price\s+list|schedule\s+of\s+prices|prices\s+(?:set\s+out\s+)?in\s+(?:annex|schedule|appendix))\b|(?:قايمه|جدول|لايحه)\s+(?:ال)?اسعار',
    ];

    private const string PER = '\b(?:per|each|every|any|in\s+(?:a|any|one)|a)\s+(?:\S+\s+){0,2}';

    /**
     * @param  list<Place>  $places
     * @return list<Proposal>
     */
    public static function read(array $places, ?string $home = null): array
    {
        $found = [];

        foreach ($places as $place) {
            $text = preg_replace('/\s+/u', ' ', mb_strtolower(Folded::text($place->words))) ?? '';
            $numbers = Numbers::in($place->words, $home);
            $said = array_keys(array_filter(self::WORDS, static fn (string $words): bool => preg_match('/'.$words.'/u', $text) === 1));

            foreach ($said as $kind) {
                $body = self::body($kind, $text, $numbers, $place->words, $said);

                if ($body !== null) {
                    [$clean] = Body::clean($kind, $body);
                    $dates = array_values(array_unique(array_column(array_filter(DatesInText::in(Folded::text($place->words)), static fn (array $one): bool => ! $one['ambiguous']), 'date')));
                    // Two days in a sentence that says from and to. One alone says neither.
                    $isSpan = count($dates) === 2 && $dates[0] < $dates[1];
                    $found[] = new Proposal($kind, $clean, $place, $isSpan ? $dates[0] : null, $isSpan ? $dates[1] : null, self::daysNear($text, $numbers, '\bnotice\b|اشعار|اخطار'), $kind === EnterpriseTerm::PAYMENT ? null : self::daysNear($text, $numbers, '\bclaim(?:s|ed)?\b|(?:ال)?مطالب|يطالب|تطالب'));
                }
            }
        }

        return $found;
    }

    /**
     * What the sentence says of this kind, or null where it says nothing in numbers.
     *
     * @param  list<string>  $said  all kinds whose words are in it
     * @return array<string, mixed>|null
     */
    private static function body(string $kind, string $text, Numbers $its, string $words, array $said): ?array
    {
        $has = static fn (string $pattern): bool => preg_match('/'.$pattern.'/u', $text) === 1;
        $counts = array_intersect($said, [EnterpriseTerm::REBATE, EnterpriseTerm::BONUS, EnterpriseTerm::LEAST, EnterpriseTerm::COMMISSION, EnterpriseTerm::SERVICE, EnterpriseTerm::CREDIT]) !== [];
        $currencies = array_values(array_unique(array_column($its->amounts, 'currency')));
        $currency = count($currencies) === 1 ? $currencies[0] : null;
        $tax = match (true) {
            $has('\bexclu\w*\s+(?:of\s+)?(?:vat|tax)|\b(?:net\s+of|before)\s+(?:vat|tax)|غير\s+شامل\w*|قبل\s+(?:ال)?ضريب') => 'net',
            $has('\binclu\w*\s+(?:of\s+)?(?:vat|tax)|شامل\w*\s+(?:ل)?(?:ال)?ضريب') => 'gross',
            default => null,
        };

        switch ($kind) {
            case EnterpriseTerm::REBATE:
            case EnterpriseTerm::BONUS:
                $steps = self::steps($its, $kind === EnterpriseTerm::BONUS, $has('\b(?:more\s+than|exceed\w*|above|over|beyond)\b|(?:ت|ي)زيد|(?:ت|ي)تجاوز|اكثر\s+من|ما\s+زاد') && ! $has('\b(?:from|at\s+least|reach\w*|or\s+more)\b|لا\s+(?:ت|ي)قل|(?:ت|ي)بلغ|(?:ت|ي)صل'));

                return $its->percents === [] && $steps === [] ? null : [
                    'steps' => $steps, 'measure' => match (true) {
                        $its->pieces !== [] && ($its->amounts === [] || $its->percents === []) => 'pieces', $its->amounts !== [] => 'amount', default => null,
                    },
                    'on' => match (true) {
                        $has('\b(?:on|of)\s+(?:the\s+)?(?:excess|amount\s+(?:above|exceeding|over)|portion\s+(?:above|exceeding|over))|علي\s+(?:ما\s+زاد|الزياده|الجزء\s+الزايد)|\bwhat\s+is\s+above') => 'above',
                        $has('\bon\s+(?:all|the\s+(?:whole|total|entire))\b|\bof\s+(?:the\s+)?(?:total|whole|entire)\b|علي\s+(?:كامل|اجمالي|جميع|كل)') => 'whole',
                        default => null,
                    }, ...self::counted($has, $currency, $tax),
                ];
            case EnterpriseTerm::LEAST:
                $least = match (true) {
                    count($its->pieces) === 1 && $its->amounts === [] => ['measure' => 'pieces', 'least' => $its->pieces[0]],
                    $its->pieces === [] && count($its->amounts) === 1 && $its->amounts[0]['sure'] => ['measure' => 'amount', 'least' => $its->amounts[0]['amount']],
                    default => [],
                };

                return $its->pieces === [] && $its->amounts === [] ? null : [...$least, ...self::counted($has, $currency, $tax)];
            case EnterpriseTerm::COMMISSION:
            case EnterpriseTerm::FEE:
                if (($its->percents === [] && $its->amounts === []) || ($kind === EnterpriseTerm::FEE && $counts)) {
                    return null;
                }

                return [
                    'percent' => count($its->percents) === 1 ? $its->percents[0] : null, 'fixed' => count($its->amounts) === 1 && $its->amounts[0]['sure'] ? $its->amounts[0]['amount'] : null, 'currency' => $currency, 'tax' => $tax,
                    ...($kind === EnterpriseTerm::COMMISSION ? [] : ['per' => match (true) {
                        $has('\btransactions?\b|\bpayments?\b|عمليه|معامله') => 'payment', $has('\bparcels?\b|\bshipments?\b|شحنه|طرد') => 'parcel', $has(self::PER.'order|لكل\s+طلب') => 'order', $has('\bmonthly\b|'.self::PER.'month|شهري|شهر') => 'month', default => null,
                    }]),
                ];
            case EnterpriseTerm::PAYMENT:
                return $its->days === [] || $counts ? null : [
                    'days' => count($its->days) === 1 ? $its->days[0]['days'] : null,
                    'from' => match (true) {
                        $has('end\s+of\s+(?:the\s+)?month|نهايه\s+(?:ال)?شهر') => 'month_end', $has('\binvoices?\b|فاتوره') => 'invoice', $has('\b(?:delivery|receipt)\b|تسليم|استلام') => 'delivery', default => null,
                    },
                ];
            case EnterpriseTerm::DELIVERY:
                return $its->days === [] || $counts || (in_array(EnterpriseTerm::PAYMENT, $said, true) && $has('\binvoices?\b|فاتوره')) ? null : ['days' => count($its->days) === 1 ? $its->days[0]['days'] : null, 'of_work' => count($its->days) === 1 ? $its->days[0]['of_work'] : null];
            case EnterpriseTerm::SERVICE:
                return $its->percents === [] || in_array(EnterpriseTerm::CREDIT, $said, true) ? null : ['percent' => count($its->percents) === 1 ? $its->percents[0] : null];
            case EnterpriseTerm::CREDIT:
                // The second share of a hundred is the most of it, where the sentence says so.
                $hasMost = count($its->percents) === 2 && $has('\b(?:maximum|up\s+to|not\s+exceed\w*|capped)\b|بحد\s+اقصي|لا\s+(?:ي|ت)تجاوز|علي\s+الا\s+(?:ي|ت)تجاوز');

                return $its->percents === [] ? null : [
                    'percent' => count($its->percents) === 1 || $hasMost ? $its->percents[0] : null, 'most_percent' => $hasMost ? $its->percents[1] : null,
                    'for' => match (true) {
                        $has('\b(?:late|delay\w*)\b|تاخير|تاخر') => 'late_delivery', $has('\b(?:uptime|availab\w*|service)\b|توافر') => 'service_below', default => null,
                    },
                    'per' => match (true) {
                        $has(self::PER.'week|weekly|اسبوع') => 'week', $has(self::PER.'day|daily|عن\s+كل\s+يوم|لكل\s+يوم|يوميا') => 'day', default => null,
                    },
                    'is_begun' => $has('\b(?:commenced|begun|or\s+part\s+(?:thereof|of))\b|او\s+جزء') ? true : null,
                ];
            case EnterpriseTerm::EXCLUSIVE:
                $countries = array_values(array_filter(array_column(Places::options(), 'value'), static function (string $code) use ($words): bool {
                    $named = strlen($code) === 2 ? Places::named($code) : null;

                    return $named !== null && (array_any([$named['name'], $named['name_ar']], static fn (string $one): bool => NameInText::stands(NameInText::folded($words), NameInText::folded($one))));
                }));

                return $countries === [] ? null : ['countries' => $countries];
            case EnterpriseTerm::PRICE_LIST:
                return ['currency' => $currency, 'tax' => $tax];
        }

        return null;
    }

    /**
     * From how much on what follows. Only where each has its own beside it: one share and one amount, or as many of both in
     * turn. A clause with three shares and two amounts says something nobody guesses here.
     *
     * @return list<array<string, mixed>>
     */
    private static function steps(Numbers $its, bool $isBonus, bool $isOver): array
    {
        $over = $isOver ? ['is_over' => true] : [];
        $sure = array_all($its->amounts, static fn (array $one): bool => $one['sure']);
        $from = $its->amounts === [] ? $its->pieces : array_column($its->amounts, 'amount');

        if ($sure && $its->percents !== [] && count($its->percents) === count($from) && ($its->amounts === [] || $its->pieces === [])) {
            return array_map(static fn (string $percent, string $amount): array => ['from' => $amount, 'percent' => $percent, ...$over], $its->percents, $from);
        }

        // "A bonus of 500 dollars on reaching 200 pieces": what is counted in money cannot be the pieces.
        return $isBonus && $sure && $its->percents === [] && count($its->amounts) === 1 && count($its->pieces) === 1 ? [['from' => $its->pieces[0], 'sum' => $its->amounts[0]['amount'], ...$over]] : [];
    }

    /**
     * @param  callable(string): bool  $has
     * @return array<string, mixed>
     */
    private static function counted(callable $has, ?string $currency, ?string $tax): array
    {
        return [
            'by' => match (true) {
                $has('\bquarter(?:ly)?\b|ربع\s+سنوي|ربع\s+سنه') => 'quarter', $has('\b(?:monthly|'.substr(self::PER, 2).'month)\b|شهريا|(?:في|كل|خلال)\s+(?:ال)?شهر') => 'month',
                $has('\b(?:annual(?:ly)?|yearly|'.substr(self::PER, 2).'(?:calendar\s+|contract\s+)?year)\b|سنوي|(?:في|كل|خلال)\s+(?:ال)?(?:سنه|عام)') => 'year', $has(self::PER.'(?:purchase\s+)?order\b|(?:في|كل|لكل)\s+(?:امر\s+شراء|طلب)') => 'order', default => null,
            },
            'counts' => match (true) {
                $has('\binvoiced?s?\b|فواتير|مفوتر') => 'invoiced', $has('\b(?:received|delivered)\b|مستلمه|مورده') => 'received', $has('\b(?:ordered|orders?\s+placed)\b|طلبيات') => 'ordered', default => null,
            },
            'year_of_agreement' => $has('\bcontract\s+year\b|سنه\s+تعاقديه|سنه\s+العقد') ? true : null,
            'less_returns' => $has('\b(?:net\s+of|less|excluding|after\s+deducting)\s+(?:any\s+)?returns?\b|بعد\s+(?:خصم|حسم)\s+(?:ال)?مرتجعات|صافي\s+(?:من\s+)?(?:ال)?مرتجعات|دون\s+(?:ال)?مرتجعات') ? true : null,
            'currency' => $currency, 'tax' => $tax,
        ];
    }

    /** The one length of days that stands in a sentence about this, where there is no other in it. */
    private static function daysNear(string $text, Numbers $its, string $about): ?int
    {
        return count($its->days) === 1 && preg_match('/'.$about.'/u', $text) === 1 ? $its->days[0]['days'] : null;
    }
}
