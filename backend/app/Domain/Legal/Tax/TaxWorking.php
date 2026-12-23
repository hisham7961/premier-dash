<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Rules\RatesForEntity;
use App\Domain\Legal\Rules\RuleName;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;
use App\Domain\Money\MoneySum;
use App\Domain\Support\Figures;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;
use JsonSerializable;

/**
 * How one modelled amount of tax was reached, as steps a person can do again.
 *
 * The figure is worked out from these steps and from nothing else: {@see self::again()} takes what
 * is written here and does the sums, and the figure on the screen is what it gave. So a working that
 * was kept gives the same digits years later, whatever has become of the books, the exchange rates
 * and the rules since, and a figure cannot say one thing while its working says another.
 *
 * Records are named by number. No name, address or tax number of anybody is in a working.
 */
final readonly class TaxWorking implements JsonSerializable
{
    /** What the shape of a kept working is called. A different shape gets a number of its own. */
    public const SHAPE = 1;

    /** One where each part of the amount has a rate of its own, in place of one rate on all of it. */
    public const IN_BANDS = 2;

    /** The decimals an amount keeps after it is divided by an exchange rate, as `CurrencyConverter` does. */
    private const DIVIDED_TO = Money::SCALE + 6;

    /** @param  array<string, mixed>  $steps */
    private function __construct(
        public array $steps,
        public Money $price,
        public Money $base,
        public Money $tax,
    ) {}

    /**
     * Work an amount out, and keep how.
     *
     * @param  list<array{amount: string, code: string, date: string, company_id?: int|null}>  $amounts
     * @param  array{kind: string, count: int, kind_not_said?: int, ids?: list<int>}  $records  what was read, by number
     * @param  string|null  $rate  the percentage, as the rule writes it, or null where a relief leaves no tax
     * @param  array<string, mixed>|null  $rule  the rule the rate is from
     * @param  list<array<string, mixed>>  $reliefs  each by name
     */
    public static function of(
        array $amounts,
        array $records,
        TaxCurrency $in,
        RateTerms $terms,
        ?string $rate,
        ?array $rule,
        array $reliefs = [],
        ?CurrencyConverter $converter = null,
    ): self|Metric {
        $read = self::readInto($in, $amounts, $converter);

        if ($read instanceof Metric) {
            return $read;
        }

        return self::fromSteps([
            'shape' => self::SHAPE,
            'currency' => $in->jsonSerialize(),
            'records' => $records,
            'amounts' => $read,
            'charged_on' => $terms->base,
            'price_treatment' => $terms->treatment,
            'stated' => $terms->stated,
            'rule' => $rule,
            'reliefs' => $reliefs,
            'rate' => $rate,
            'rounding' => ['places' => CurrencyPrecision::for($in->code), 'mode' => 'half_up'],
        ]);
    }

    /**
     * Lines of sale as a working counts them. One of which Odoo has not said what kind it is may be the
     * cost of a sale, so how many of them there are is said wherever there is one.
     *
     * @param  list<int>  $ids
     * @return array{kind: string, count: int, kind_not_said?: int, ids?: list<int>}
     */
    public static function linesOfSale(int $lines, int $kindNotSaid, array $ids = []): array
    {
        return [
            'kind' => 'sale_lines',
            'count' => $lines,
            ...($kindNotSaid === 0 ? [] : ['kind_not_said' => $kindNotSaid]),
            ...($ids === [] ? [] : ['ids' => $ids]),
        ];
    }

    /**
     * A working at the percentage {@see RatesForEntity} settled, or under the relief that covers the
     * entity in place of one.
     *
     * @param  list<array{amount: string, code: string, date: string, company_id?: int|null}>  $amounts
     * @param  array{kind: string, count: int, kind_not_said?: int, ids?: list<int>}  $records
     * @param  array{rate: string|null, rule_key: string, rule_version_id: int, pack_version: string, title: string, title_ar: string, terms: RateTerms, relief: array<string, mixed>|null}  $settled
     */
    public static function at(array $amounts, array $records, TaxCurrency $in, array $settled): self|Metric
    {
        return self::of(
            $amounts, $records, $in, $settled['terms'], $settled['rate'],
            $settled['rate'] === null ? null : self::citing($settled),
            $settled['relief'] === null ? [] : [$settled['relief']],
        );
    }

    /**
     * A working where each band of a profit is charged at the rate of its own rule.
     *
     * @param  list<array{amount: string, code: string, date: string, company_id?: int|null}>  $amounts
     * @param  array{kind: string, count: int, kind_not_said?: int, ids?: list<int>}  $records
     */
    public static function inBands(array $amounts, array $records, TaxCurrency $in, ProfitBands $bands): self|Metric
    {
        $read = self::readInto($in, $amounts);

        return $read instanceof Metric ? $read : self::fromSteps([
            'shape' => self::IN_BANDS,
            'currency' => $in->jsonSerialize(),
            'records' => $records,
            'amounts' => $read,
            'charged_on' => RateTerms::TAXABLE_PROFIT,
            'price_treatment' => RateTerms::EXCLUSIVE,
            'stated' => [],
            'rule' => null,
            'reliefs' => [],
            'rate' => null,
            'bands' => array_map(static fn (array $rate): array => [
                ...$rate['terms']->band->toArray(), 'rate' => $rate['rate'], ...self::citing($rate),
            ], $bands->rates),
            'rounding' => ['places' => CurrencyPrecision::for($in->code), 'mode' => 'half_up'],
        ]);
    }

    /**
     * An approved rule as a working names it.
     *
     * @param  array{rule_key: string, rule_version_id: int, pack_version: string, title: string, title_ar: string}  $rate
     * @return array<string, mixed>
     */
    public static function citing(array $rate): array
    {
        return array_intersect_key($rate, array_flip(['rule_key', 'rule_version_id', 'pack_version', 'title', 'title_ar']));
    }

    /**
     * Do a working again from what was kept of it.
     *
     * @param  array<string, mixed>  $steps
     */
    public static function again(array $steps): self
    {
        $isKnown = in_array($steps['shape'] ?? null, [self::SHAPE, self::IN_BANDS], true)
            && isset($steps['bands']) === ($steps['shape'] === self::IN_BANDS);

        if (! $isKnown || ($steps['rounding']['mode'] ?? null) !== 'half_up') {
            throw new InvalidArgumentException('This working was kept in a shape that is not known here.');
        }

        return self::fromSteps(array_diff_key($steps, ['price' => true, 'base' => true, 'tax' => true]));
    }

    /** Whether the figures kept beside a working are the ones it gives when it is done again. */
    public static function stillGivesItsFigures(array $steps): bool
    {
        $again = self::again($steps)->steps;

        return $again['price'] === ($steps['price'] ?? null)
            && $again['base'] === ($steps['base'] ?? null)
            && $again['tax'] === ($steps['tax'] ?? null);
    }

    /**
     * The working for a screen: how many records were read, and not which. The list belongs to the
     * copy that is kept, and may run to thousands.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        [$words, $wordsAr] = $this->inWords();

        return [
            ...$this->steps,
            'records' => array_diff_key($this->steps['records'], ['ids' => true]),
            'in_words' => $words,
            'in_words_ar' => $wordsAr,
        ];
    }

    /**
     * What was done, in a sentence somebody can check with a pencil.
     *
     * @return array{0: string, 1: string}
     */
    public function inWords(): array
    {
        $price = Figures::money($this->steps['price'], $this->price->currency);
        $relief = $this->steps['reliefs'][0] ?? null;

        if (isset($this->steps['bands'])) {
            return self::bandsInWords($price, $this->steps['bands']);
        }

        if (($relief['scope'] ?? null) === 'treaty') {
            [$treaty, $treatyAr] = RuleName::of($relief);
            [$instead, $insteadAr] = self::named($relief['in_place_of']);

            return [
                $price.' at '.$this->steps['rate'].'%, the rate of '.$treaty.', in place of '.$relief['in_place_of']['rate'].'% by '.$instead.'.',
                $price.' بنسبة '.$this->steps['rate'].'%، وهي نسبة '.$treatyAr.'، بدلاً من '.$relief['in_place_of']['rate'].'% وفق '.$insteadAr.'.',
            ];
        }

        if ($relief !== null) {
            [$named, $namedAr] = self::named($relief);

            return $this->steps['rate'] === null
                ? [
                    $price.', on which the approved relief '.$named.' leaves no tax.',
                    $price.'، ولا يترك عليه الإعفاء المعتمد '.$namedAr.' أي ضريبة.',
                ]
                : [
                    $price.' at '.$this->steps['rate'].'%, the rate the approved relief '.$named.' leaves.',
                    $price.' بنسبة '.$this->steps['rate'].'%، وهي النسبة التي يتركها الإعفاء المعتمد '.$namedAr.'.',
                ];
        }

        [$rule, $ruleAr] = self::named($this->steps['rule']);
        $holdsTheTax = $this->steps['price_treatment'] === RateTerms::INCLUSIVE;

        return [
            $price.($holdsTheTax ? ' with the tax in it, at ' : ' at ').$this->steps['rate'].'% by '.$rule.'.',
            $price.($holdsTheTax ? ' شاملاً الضريبة، بنسبة ' : ' بنسبة ').$this->steps['rate'].'% وفق '.$ruleAr.'.',
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $bands
     * @return array{0: string, 1: string}
     */
    private static function bandsInWords(string $price, array $bands): array
    {
        $said = array_map(static function (array $band): array {
            [$part, $partAr] = ProfitBand::kept($band)->inWords();

            return [$part.' at '.$band['rate'].'%', $partAr.' بنسبة '.$band['rate'].'%'];
        }, $bands);

        return [
            $price.', each part of it at its own approved rate: '.implode(', ', array_column($said, 0)).'. The parts are added up before the tax is rounded.',
            $price.'، وكل جزء منه بنسبته المعتمدة: '.implode('، ', array_column($said, 1)).'. وتُجمع الأجزاء قبل تقريب الضريبة.',
        ];
    }

    /** Whether it is a rate on top of an amount and no more, so a table with both has said it all. */
    public function isPlain(): bool
    {
        return $this->steps['reliefs'] === [] && $this->steps['price_treatment'] !== RateTerms::INCLUSIVE && ! isset($this->steps['bands']);
    }

    /**
     * That some of the amount was recorded in another currency, and the day whose rate brought it
     * in. Null where nothing had to be.
     *
     * @return array{0: string, 1: string}|null
     */
    public function broughtIn(): ?array
    {
        $foreign = array_filter($this->steps['amounts'], static fn (array $amount): bool => $amount['rates'] !== []);
        $from = array_values(array_unique(array_column($foreign, 'currency')));

        if ($from === []) {
            return null;
        }

        sort($from);
        $into = $this->price->currency;
        $conversion = (string) $this->steps['currency']['conversion'];
        $atTheEnd = in_array($conversion, RateTerms::ON_THE_LAST_DAY, true);
        [$at, $atAr] = in_array($conversion, RateTerms::BY_THE_AUTHORITY, true)
            ? [' at the exchange rate the authority publishes for ', ' بسعر الصرف الذي تنشره الجهة الضريبية ل']
            : [' at the exchange rate of ', ' بسعر صرف '];
        $last = array_pop($from);

        return [
            'Amounts in '.($from === [] ? '' : implode(', ', $from).' and ').$last.' were brought into '.$into
                .$at.($atTheEnd ? 'the last day of the period.' : 'their own day.'),
            'حُوِّلت إلى '.$into.' المبالغ المسجَّلة بعملة '.implode(' و', [...$from, $last])
                .$atAr.($atTheEnd ? 'آخر يوم في الفترة.' : 'يوم كل منها.'),
        ];
    }

    /**
     * An approved rule with the version that was read, by the number a kept paper has beside it. A
     * working kept before the title was written into it has the key.
     *
     * @param  array<string, mixed>  $rule
     * @return array{0: string, 1: string}
     */
    private static function named(array $rule): array
    {
        return RuleName::of($rule, $rule['rule_version_id']);
    }

    /**
     * The sums. Everything above only gathers what goes into them.
     *
     * Rounded twice and no more: the price once it is added up, and the tax once it is worked out,
     * each to the places its currency is written in.
     *
     * @param  array<string, mixed>  $steps
     */
    private static function fromSteps(array $steps): self
    {
        $currency = (string) $steps['currency']['code'];
        $places = (int) $steps['rounding']['places'];
        $added = BigDecimal::zero();

        foreach ($steps['amounts'] as $at => $amount) {
            $into = self::brought($amount);
            $steps['amounts'][$at]['comes_to'] = (string) $into;
            $added = $added->plus($into);
        }

        $price = $added->toScale($places, RoundingMode::HalfUp);

        if (isset($steps['bands'])) {
            return self::fromBands($steps, $price, $currency, $places);
        }

        $rate = BigDecimal::of((string) ($steps['rate'] ?? '0'));
        $holdsTheTax = $steps['price_treatment'] === RateTerms::INCLUSIVE;

        // On top of the price, so many hundredths of it. Inside it, so many parts of a hundred and
        // that many.
        $tax = $price->multipliedBy($rate)
            ->dividedBy($holdsTheTax ? $rate->plus(100) : 100, $places, RoundingMode::HalfUp);
        $base = $holdsTheTax ? $price->minus($tax) : $price;

        return new self(
            [...$steps, 'price' => (string) $price, 'base' => (string) $base, 'tax' => (string) $tax],
            Money::of($price, $currency),
            Money::of($base, $currency),
            Money::of($tax, $currency),
        );
    }

    /** @param  array<string, mixed>  $steps */
    private static function fromBands(array $steps, BigDecimal $price, string $currency, int $places): self
    {
        [$parts, $sum] = ProfitBands::charging(
            array_map(static fn (array $band): array => [ProfitBand::kept($band), (string) $band['rate']], $steps['bands']), $price,
        );
        $tax = $sum->dividedBy(100, $places, RoundingMode::HalfUp);

        foreach ($parts as $at => $part) {
            $steps['bands'][$at]['part'] = (string) $part;
        }

        return new self(
            [...$steps, 'price' => (string) $price, 'base' => (string) $price, 'tax' => (string) $tax],
            Money::of($price, $currency), Money::of($price, $currency), Money::of($tax, $currency),
        );
    }

    /** One amount in the currency of the tax, through the rates written beside it. */
    private static function brought(array $amount): BigDecimal
    {
        $into = BigDecimal::of((string) $amount['amount']);

        foreach ($amount['rates'] as $leg) {
            // A published rate may be for a hundred of a currency and not for one of it.
            $units = (string) ($leg['units'] ?? '1');
            $into = $leg['does'] === 'divides'
                ? $into->multipliedBy($units)->dividedBy((string) $leg['rate'], self::DIVIDED_TO, RoundingMode::HalfUp)
                : $into->multipliedBy((string) $leg['rate']);
            $into = $leg['does'] === 'divides' || $units === '1' ? $into : $into->dividedBy($units, self::DIVIDED_TO, RoundingMode::HalfUp);
        }

        return $into->toScale(Money::SCALE, RoundingMode::HalfUp);
    }

    /**
     * The amounts with the exchange rates each is brought in at, or the rates that are missing.
     *
     * Amounts already in the currency need no rate and are added into one. The rest stay one for
     * each day, because each day has a rate of its own.
     *
     * @param  list<array{amount: string, code: string, date: string, company_id?: int|null}>  $amounts
     * @return list<array{amount: string, currency: string, day: string|null, rates: list<array<string, string>>}>|Metric
     */
    private static function readInto(TaxCurrency $in, array $amounts, ?CurrencyConverter $converter = null): array|Metric
    {
        $rates = $in->rates($converter);
        $refused = $in->refusal(array_column($amounts, 'code'));

        if ($refused !== null) {
            return $refused;
        }

        $already = BigDecimal::zero();
        $brought = [];
        $sum = new MoneySum($in->code, $rates);

        foreach ($amounts as $row) {
            $code = strtoupper(trim($row['code']));
            $company = $row['company_id'] ?? null;
            $day = $in->dayFor($row['date']);
            $sum->add($row['amount'], $code, $day, $company);

            if ($code === $in->code || trim($row['amount']) === '' || BigDecimal::of($row['amount'])->isZero()) {
                $already = $already->plus(trim($row['amount']) === '' ? 0 : $row['amount']);

                continue;
            }

            $brought[] = [
                'amount' => $row['amount'],
                'currency' => $code,
                'day' => $day->toDateString(),
                'rates' => $rates->legs($code, $in->code, $day, $company) ?? [],
            ];
        }

        if (! $sum->isComplete()) {
            return Metric::summed($sum);
        }

        return $already->isZero() && $brought !== []
            ? $brought
            : [['amount' => (string) $already, 'currency' => $in->code, 'day' => null, 'rates' => []], ...$brought];
    }
}
