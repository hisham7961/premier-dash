<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\SaleAttribute;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;

/**
 * Goods and services crossing a border: selling into a place, supplying it digitally, importing.
 *
 * ## Each destination answers for itself
 *
 * Selling into three countries is three questions with three answers in possibly three currencies.
 * They are never added: a total would be one figure standing for one verdict in a place with a limit,
 * one in a place without, and one in a place nobody has written a rule for.
 *
 * A place somebody added to the scenario is not covered by having been added. With no approved rule
 * there, whether a registration is needed is unknown, and the line says so.
 */
final class TradeScenario implements ScenarioBlocks
{
    /** Subjects that bear on a seller who has nobody in the country. */
    private const SELLING = ['value_added_tax', 'corporate_tax', 'withholding_tax', 'customs_and_trade', 'licensing', 'data_and_privacy', 'sector_specific'];

    private const IMPORTING = ['customs_and_trade', 'value_added_tax', 'licensing', 'sector_specific'];

    /** What an import tax may be charged on, as a rule's `basis` names it. */
    private const ON_THE_VALUE = 'customs_value';

    private const ON_THE_VALUE_AND_DUTY = 'customs_value_plus_duty';

    public function __construct(private readonly ScenarioDuties $duties = new ScenarioDuties) {}

    public function blocks(ScenarioRun $run): array
    {
        return $run->definition->type === LegalScenarioType::IMPORT ? $this->import($run) : $this->selling($run);
    }

    /** @return array<string, mixed> */
    private function selling(ScenarioRun $run): array
    {
        $definition = $run->definition;
        $digital = $definition->type === LegalScenarioType::CROSS_BORDER_SAAS;
        $currency = $definition->currency();
        $answer = ['legal_impact' => [], 'ruled_out' => [], 'risks' => [], 'destinations' => []];
        $trace = [];

        foreach ($run->places() as $place) {
            $sales = $definition->amountFor('sales_by_jurisdiction', $place);
            $supposed = $this->saleInto($run, $place, $digital, $sales, $currency);

            $found = $this->duties->at($run, $place, $supposed, turnover: $sales, currency: $currency, topics: self::SELLING);
            $limits = array_values(array_filter(
                $found['entries'],
                static fn (array $entry): bool => $entry['kind'] === RuleOutcome::REGISTRATION_THRESHOLD,
            ));

            if ($limits === []) {
                $answer['legal_impact'][] = ScenarioEntries::unknown(
                    $place,
                    RuleOutcome::REGISTRATION_THRESHOLD,
                    'No approved rule here states when a seller must register. Whether these sales '
                        .'would require it on '.$run->asOf().' is unknown.',
                    'لا توجد هنا قاعدة معتمدة تنصّ على متى يجب على البائع أن يسجّل. وهل تستدعي هذه '
                        .'المبيعات ذلك في '.$run->asOf().' أمرٌ غير معروف.',
                    ScenarioEntries::REGISTRATION,
                );
            }

            $answer['legal_impact'] = [
                ...$answer['legal_impact'],
                ...$found['entries'],
                ...$this->duties->presence($run, $place, $found['asked']),
            ];
            $answer['ruled_out'] = [...$answer['ruled_out'], ...$found['ruled_out']];
            $answer['risks'] = [...$answer['risks'], ...$this->duties->risks($run, $place, $supposed, $found['entries'])];

            [$destination, $line] = $this->destination($run, $place, $supposed, $sales, $currency, $limits);
            $answer['destinations'][] = $destination;

            if ($line !== null) {
                $trace[] = $line;
            }
        }

        $only = count($answer['destinations']) === 1 ? $answer['destinations'][0] : null;

        return [
            ...$answer,
            'tax' => [
                'liability' => $only !== null ? $only['tax'] : SimulatedBasis::unavailable(
                    Unavailable::NOTHING_TO_COMPARE,
                    'Each destination has its own tax. They are listed one by one and not added together.',
                    'لكل وجهة ضريبتها. وهي مذكورة واحدةً واحدة ولا تُجمع.',
                ),
                'trace' => $trace,
            ],
        ];
    }

    /**
     * One place's verdict: whether to register, at what rate, and what it would come to.
     *
     * @param  list<array<string, mixed>>  $limits
     * @return array{0: array<string, mixed>, 1: array<string, mixed>|null}
     */
    private function destination(
        ScenarioRun $run,
        int $place,
        Supposition $supposed,
        ?string $sales,
        ?string $currency,
        array $limits,
    ): array {
        $decision = ScenarioRates::decide(ScenarioRates::ofTax($run->read($place, [RuleOutcome::RATE], $supposed), TaxType::VAT));
        $line = null;

        if ($decision['reading'] === null || $sales === null || $currency === null) {
            [$en, $ar] = $decision['reading'] === null
                ? ScenarioRates::whyNone($decision['status'], 'tax on sales', 'ضريبة المبيعات', $run->asOf(), count($decision['applying']))
                : ['The rate is known. The sales it would apply to are not stated for this destination.', 'النسبة معروفة. أما المبيعات التي تنطبق عليها فغير مذكورة لهذه الوجهة.'];
            $tax = SimulatedBasis::unavailable(
                $decision['status'] === ScenarioRates::NOBODY_WROTE_ONE ? Unavailable::NO_LEGAL_COVERAGE
                    : ($decision['reading'] === null ? Unavailable::RATE_NOT_SETTLED : Unavailable::DATA_NOT_AVAILABLE),
                $en,
                $ar,
            );
        } else {
            $amount = ScenarioRates::percentOf($sales, (string) $decision['rate']);
            $tax = $run->disclosure->modelled(SimulatedBasis::estimated(Money::of($amount, $currency), [
                'base' => $sales,
                'rate_percent' => $decision['rate'],
                'rule_version_id' => (int) $decision['reading']->version->id,
                // Collected from the customer and handed on, so it is not a cost of selling there.
                'reading' => 'Charged to customers and paid on, once registered. Not a cost of the sale.',
                'reading_ar' => 'تُحصَّل من العملاء وتُورَّد بعد التسجيل. وليست تكلفة على البيع.',
            ]));
            $line = [
                ...ScenarioEntries::cite($decision['reading']),
                'component' => 'sales_tax',
                'label' => 'Tax on these sales',
                'label_ar' => 'الضريبة على هذه المبيعات',
                'base' => $sales,
                'base_currency' => $currency,
                'rate_percent' => $decision['rate'],
                'amount' => $run->disclosure->text((string) $amount),
                'base_is_an_assumption' => true,
                'rate_is_from_an_approved_rule' => true,
            ];
        }

        return [[
            'jurisdiction_id' => $place,
            'sales' => $sales,
            'currency' => $currency,
            'registration' => self::anyOf(array_column($limits, 'applies')),
            'registration_rule_version_ids' => array_column($limits, 'rule_version_id'),
            'rate_status' => $decision['status'],
            'rate_percent' => $decision['rate'],
            'rate_rules' => array_map(ScenarioEntries::cite(...), $decision['applying'] === [] ? $decision['undecided'] : $decision['applying']),
            'tax' => $tax,
        ], $line];
    }

    /** @return array<string, mixed> */
    private function import(ScenarioRun $run): array
    {
        $definition = $run->definition;
        $value = (string) $definition->decimal('customs_value');
        $currency = (string) $definition->currency();
        $answer = ['legal_impact' => [], 'ruled_out' => [], 'risks' => []];
        $components = [];
        $trace = [];
        $total = null;

        foreach ($run->places() as $place) {
            $supposed = $this->consignment($run, $place, $value, $currency);
            $found = $this->duties->at($run, $place, $supposed, topics: self::IMPORTING);

            $answer['legal_impact'] = [
                ...$answer['legal_impact'],
                ...$found['entries'],
                ...$this->duties->silences($run, $place, $found['readings'], ['customs_and_trade' => ScenarioEntries::CUSTOMS]),
            ];
            $answer['ruled_out'] = [...$answer['ruled_out'], ...$found['ruled_out']];
            $answer['risks'] = [...$answer['risks'], ...$this->duties->risks($run, $place, $supposed, $found['entries'])];

            $rates = $run->read($place, [RuleOutcome::RATE], $supposed, asks: $definition->text('classification_code') !== null);
            [$duty, $dutyAmount] = $this->duty($run, $place, $rates, $value, $currency);
            [$tax, $taxAmount] = $this->importTax($run, $place, $rates, $value, $dutyAmount, $currency);

            $components = [...$components, $duty, $tax];

            foreach ([$duty, $tax] as $component) {
                if ($component['trace'] !== null) {
                    $trace[] = $component['trace'];
                }
            }

            $total = $dutyAmount === null || $taxAmount === null ? null : $dutyAmount->plus($taxAmount);
        }

        $only = count($run->places()) === 1;

        return [
            ...$answer,
            'tax' => [
                'liability' => match (true) {
                    ! $only => SimulatedBasis::unavailable(
                        Unavailable::NOTHING_TO_COMPARE,
                        'The same goods brought into two places are two different imports. Each is listed by itself.',
                        'إدخال البضاعة نفسها إلى مكانين استيرادان مختلفان. وكلٌّ منهما مذكور على حدة.',
                    ),
                    $total === null => SimulatedBasis::unavailable(
                        Unavailable::DATA_NOT_AVAILABLE,
                        'Part of what would be charged at the border is not known, so no total is given.',
                        'جزء مما يُحصَّل عند الحدود غير معروف، فلا يُعطى إجمالي.',
                    ),
                    default => $run->disclosure->modelled(SimulatedBasis::estimated(Money::of($total, $currency), [
                        'base' => $value,
                        'components' => 2,
                    ])),
                },
                'components' => array_map(static function (array $component): array {
                    unset($component['trace']);

                    return $component;
                }, $components),
                'trace' => $trace,
            ],
        ];
    }

    /**
     * Duty on the goods, which nothing states until the goods are classified.
     *
     * @param  list<RuleReading>  $rates
     * @return array{0: array<string, mixed>, 1: BigDecimal|null}
     */
    private function duty(ScenarioRun $run, int $place, array $rates, string $value, string $currency): array
    {
        $label = ['en' => 'Customs duty', 'ar' => 'الرسوم الجمركية'];

        if ($run->definition->text('classification_code') === null) {
            return [$this->component($place, 'duty', $label, SimulatedBasis::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                'The goods have no tariff classification, so no duty rate can be read for them. That is not a duty of nought.',
                'ليس للبضاعة تصنيف جمركي، فلا يمكن قراءة نسبة رسم لها. وهذا ليس رسماً بصفر.',
            )), null];
        }

        $decision = ScenarioRates::decide(ScenarioRates::ofTax($rates, TaxType::CUSTOMS));

        if ($decision['reading'] === null) {
            return [$this->component($place, 'duty', $label, $this->unsettled($decision, 'duty', 'الرسوم الجمركية', $run->asOf())), null];
        }

        $amount = ScenarioRates::percentOf($value, (string) $decision['rate']);

        return [$this->charged($run, $place, 'duty', $label, $decision['reading'], $value, $amount, $currency, (string) $decision['rate']), $amount];
    }

    /**
     * Tax on importing, from the rates that say they are charged on an import and from no other.
     *
     * The ordinary rate on sales is not read as an import rate. Whether the two are the same is what
     * the law decides, and what the tax is charged on is stated by the rule or not known.
     *
     * @param  list<RuleReading>  $rates
     * @return array{0: array<string, mixed>, 1: BigDecimal|null}
     */
    private function importTax(ScenarioRun $run, int $place, array $rates, string $value, ?BigDecimal $duty, string $currency): array
    {
        $label = ['en' => 'Tax on importing', 'ar' => 'ضريبة الاستيراد'];
        $onImports = array_values(array_filter(
            ScenarioRates::ofTax($rates, TaxType::VAT),
            static fn (RuleReading $r): bool => $r->isAbout('import')
                || in_array($r->outcome()['basis'] ?? null, [self::ON_THE_VALUE, self::ON_THE_VALUE_AND_DUTY], true),
        ));

        $decision = ScenarioRates::decide($onImports);

        if ($decision['reading'] === null) {
            return [$this->component($place, 'import_tax', $label, $this->unsettled($decision, 'tax on importing', 'ضريبة الاستيراد', $run->asOf())), null];
        }

        $on = $decision['reading']->outcome()['basis'] ?? null;

        if ($on === self::ON_THE_VALUE_AND_DUTY && $duty === null) {
            return [$this->component($place, 'import_tax', $label, SimulatedBasis::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                'This tax is charged on the customs value with the duty added, and the duty is not known.',
                'تُفرض هذه الضريبة على القيمة الجمركية مضافاً إليها الرسم، والرسم غير معروف.',
            )), null];
        }

        if (! in_array($on, [self::ON_THE_VALUE, self::ON_THE_VALUE_AND_DUTY], true)) {
            return [$this->component($place, 'import_tax', $label, SimulatedBasis::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                'The rule states a rate and not what it is charged on, so no amount is worked out.',
                'تنصّ القاعدة على نسبة ولا تذكر ما تُفرض عليه، فلا يُحتسب مبلغ.',
            )), null];
        }

        $base = $on === self::ON_THE_VALUE_AND_DUTY ? BigDecimal::of($value)->plus($duty ?? 0) : BigDecimal::of($value);
        $amount = ScenarioRates::percentOf($base, (string) $decision['rate']);

        return [
            $this->charged($run, $place, 'import_tax', $label, $decision['reading'], (string) $base, $amount, $currency, (string) $decision['rate']),
            $amount,
        ];
    }

    /** @param  array{status: string, applying: list<RuleReading>, undecided: list<RuleReading>, rate: string|null, reading: RuleReading|null}  $decision */
    private function unsettled(array $decision, string $en, string $ar, string $asOf): Metric
    {
        [$why, $whyAr] = ScenarioRates::whyNone($decision['status'], $en, $ar, $asOf, count($decision['applying']));

        return SimulatedBasis::unavailable(
            $decision['status'] === ScenarioRates::NOBODY_WROTE_ONE ? Unavailable::NO_LEGAL_COVERAGE : Unavailable::RATE_NOT_SETTLED,
            $why,
            $whyAr,
        );
    }

    /**
     * @param  array{en: string, ar: string}  $label
     * @return array<string, mixed>
     */
    private function component(int $place, string $component, array $label, Metric $amount): array
    {
        return [
            'jurisdiction_id' => $place,
            'component' => $component,
            'label' => $label['en'],
            'label_ar' => $label['ar'],
            'amount' => $amount,
            'rate_percent' => null,
            'trace' => null,
        ];
    }

    /**
     * @param  array{en: string, ar: string}  $label
     * @return array<string, mixed>
     */
    private function charged(
        ScenarioRun $run,
        int $place,
        string $component,
        array $label,
        RuleReading $reading,
        string $base,
        BigDecimal $amount,
        string $currency,
        string $rate,
    ): array {
        return [
            ...$this->component($place, $component, $label, $run->disclosure->modelled(SimulatedBasis::estimated(
                Money::of($amount, $currency),
                ['base' => $run->disclosure->text($base), 'rate_percent' => $rate, 'rule_version_id' => (int) $reading->version->id],
            ))),
            'rate_percent' => $rate,
            'trace' => [
                ...ScenarioEntries::cite($reading),
                'component' => $component,
                'label' => $label['en'],
                'label_ar' => $label['ar'],
                'base' => $run->disclosure->text($base),
                'base_currency' => $currency,
                'rate_percent' => $rate,
                'amount' => $run->disclosure->text((string) $amount),
                'base_is_an_assumption' => true,
                'rate_is_from_an_approved_rule' => true,
            ],
        ];
    }

    /** What a sale into this place looks like to a rule. */
    private function saleInto(ScenarioRun $run, int $place, bool $digital, ?string $sales, ?string $currency): Supposition
    {
        $definition = $run->definition;
        $destination = $run->countryOf($place);
        $from = $definition->text('supply_country');
        $kind = $digital ? SaleAttribute::KIND_SERVICE : $definition->text('product_kind');
        $business = $definition->boolean('customers_are_businesses');

        $supposed = new Supposition(
            named: array_filter([
                SuppositionName::DESTINATION_COUNTRY => $destination,
                SuppositionName::SUPPLY_COUNTRY => $from,
                SuppositionName::PRODUCT_KIND => $kind,
                SuppositionName::CUSTOMER_IS_A_BUSINESS => $business,
                SuppositionName::IS_A_DIGITAL_SERVICE => $digital ? true : null,
                SuppositionName::IS_ESTABLISHED_HERE => false,
            ], static fn (mixed $value): bool => $value !== null),
            sale: array_filter([
                SaleAttribute::CUSTOMER_COUNTRY => $destination,
                SaleAttribute::SUPPLY_COUNTRY => $from,
                SaleAttribute::PRODUCT_KIND => $kind,
                SaleAttribute::CUSTOMER_IS_A_BUSINESS => $business,
            ], static fn (mixed $value): bool => $value !== null),
        );

        return $sales !== null && $currency !== null
            ? $supposed->with(EstablishmentScenario::selling($run, $sales, $currency))
            : $supposed;
    }

    /** What a consignment looks like to a rule. */
    private function consignment(ScenarioRun $run, int $place, string $value, string $currency): Supposition
    {
        return new Supposition(named: array_filter([
            SuppositionName::CUSTOMS_VALUE => Supposition::money($value, $currency),
            SuppositionName::CLASSIFICATION_CODE => $run->definition->text('classification_code'),
            SuppositionName::ORIGIN_COUNTRY => $run->definition->text('origin_country'),
            SuppositionName::DESTINATION_COUNTRY => $run->countryOf($place),
        ], static fn (mixed $value): bool => $value !== null));
    }

    /**
     * One verdict from several limits: required if any is, unknown if any is, and no only when all
     * of them say no.
     *
     * @param  list<string>  $answers
     */
    private static function anyOf(array $answers): string
    {
        return match (true) {
            $answers === [] => RuleEvaluator::UNKNOWN,
            in_array(RuleEvaluator::YES, $answers, true) => RuleEvaluator::YES,
            in_array(RuleEvaluator::UNKNOWN, $answers, true) => RuleEvaluator::UNKNOWN,
            default => RuleEvaluator::NO,
        };
    }
}
