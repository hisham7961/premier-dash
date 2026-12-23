<?php

declare(strict_types=1);

namespace App\Domain\Legal\Audit;

use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Tax\PostedTax;
use App\Domain\Legal\Tax\RatesInForce;
use App\Domain\Legal\Tax\RegisteredPlace;
use App\Domain\Legal\Tax\RegisteredPlaces;
use App\Domain\Legal\Tax\TaxRelief;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MoneySum;
use App\Domain\Support\PeriodName;
use App\Models\LegalAuditRun;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use stdClass;

/**
 * The tax suppliers charged, beside the rates in force on the day of each document.
 *
 * A document is held against every rate that could have been meant: those of the company's own place, the
 * lower ones that a relief leaves, and those of every place abroad it was registered in, because a branch
 * buys where it is. What is at none of them is put in front of somebody and is not called wrong.
 *
 * What a purchase should have borne is not worked out. The rules say what a sale is taxed at, and the
 * books do not say of a purchase what kind of sale it was to the one who made it.
 */
final readonly class PurchaseTaxOfThen implements PeriodCheck
{
    /** How many documents a finding names. The rest are counted. */
    private const NAMED = 50;

    public function __construct(private RulesInForce $rules) {}

    public function of(LegalAuditRun $run, LegalEntity $entity, AuditPeriod $period, array $scope): PeriodOutcome
    {
        $companies = $run->companyIds();
        [$from, $to] = [$period->start->toDateString(), $period->end->toDateString()];
        $refused = EntityBooks::whyNothingCanBeAdded($companies, $run->currency_code, $from, of: $entity);

        if ($refused !== null) {
            return PeriodOutcome::because($refused);
        }

        [$tax, $atHome] = RatesInForce::onValueAdded($this->rules, $entity, $from, $to);

        if ($atHome->ambiguous() !== []) {
            return self::contested($atHome, $period, $scope);
        }

        if ($atHome->listed() === []) {
            return PeriodOutcome::notChecked(Unavailable::NO_RATE_RULE_IN_FORCE, [
                'en' => 'No approved rule states a rate of tax on value added for this place over this period, so there is nothing to hold the tax that suppliers charged against. This is not a clean period.',
                'ar' => 'لا تنص أي قاعدة معتمَدة على نسبة لضريبة القيمة المضافة في هذا المكان في هذه الفترة، فلا شيء تُقاس عليه الضريبة التي تقاضاها المورّدون. وهذه ليست فترة سليمة.',
            ]);
        }

        $incomplete = PostedTax::whyIncomplete($companies, $from, $to, false);

        if ($incomplete !== null) {
            return PeriodOutcome::because($incomplete);
        }

        $laws = [$atHome, ...array_map(
            fn (RegisteredPlace $place): RatesInForce => RatesInForce::onValueAdded($this->rules, $place->seen($entity), $place->from, $place->to)[1],
            RegisteredPlaces::abroad($entity, $tax, $from, $to),
        )];
        $outside = [];

        foreach (self::parts($laws, $from, $to) as $part) {
            $rows = PostedTax::chargedAtRates($companies, $part['from'], $part['to'], $part['rates'])
                ->reject(static fn (stdClass $row): bool => (bool) $row->is_at_one)->values()->all();

            if ($rows === []) {
                continue;
            }

            if ($part['rates'] === [] || ! $part['is_settled']) {
                return self::notSettled($part);
            }

            $outside[] = [$part, $rows];
        }

        $listed = array_merge(...array_map(static fn (RatesInForce $law): array => $law->listed(), $laws));

        return PeriodOutcome::examined(
            array_column($listed, 'rule_version_id'),
            $outside === [] ? [] : [self::finding($run, $period, $scope, $outside, $listed)],
        );
    }

    /**
     * The period cut wherever one of these laws changed, each part with every rate that could have been
     * charged in it, and whether that is all of them.
     *
     * @param  list<RatesInForce>  $laws
     * @return list<array{from: string, to: string, rates: list<string>, is_settled: bool}>
     */
    private static function parts(array $laws, string $from, string $to): array
    {
        $begins = [$from];

        foreach ($laws as $law) {
            foreach ($law->stretches as $stretch) {
                $begins = [...$begins, $stretch['from'], self::after($stretch['to'], 1)];
            }
        }

        $begins = array_values(array_filter(array_unique($begins), static fn (string $day): bool => $day >= $from && $day <= $to));
        sort($begins);
        $parts = [];

        foreach ($begins as $at => $first) {
            $last = isset($begins[$at + 1]) ? self::after($begins[$at + 1], -1) : $to;
            $rates = [];
            $isSettled = true;

            foreach ($laws as $law) {
                foreach ($law->stretches as $stretch) {
                    if ($stretch['from'] > $first || $stretch['to'] < $last) {
                        continue;
                    }

                    [$stated, $isAllOfThem] = self::statedIn($stretch);
                    $rates = [...$rates, ...$stated];
                    $isSettled = $isSettled && $isAllOfThem;
                }
            }

            $parts[] = ['from' => $first, 'to' => $last, 'rates' => array_values(array_unique($rates)), 'is_settled' => $isSettled];
        }

        return $parts;
    }

    /**
     * @param  array{governing: list<array{0: LegalRule, 1: LegalRuleVersion}>, ambiguous: list<mixed>}  $stretch
     * @return array{0: list<string>, 1: bool} the rates, and whether there is no other nobody could name
     */
    private static function statedIn(array $stretch): array
    {
        $rates = [];
        $isAllOfThem = $stretch['ambiguous'] === [];

        foreach ($stretch['governing'] as [$rule, $version]) {
            if ($rule->kind === RuleOutcome::RATE) {
                $rates[] = (string) ((array) $version->outcome)['rate'];
            }
        }

        foreach (TaxRelief::among($stretch['governing']) as $relief) {
            if ($relief->rate === null) {
                $isAllOfThem = false;
            } elseif (! BigDecimal::of($relief->rate)->isZero()) {
                $rates[] = $relief->rate;
            }
        }

        return [$rates, $isAllOfThem];
    }

    /** @param  array{from: string, to: string, rates: list<string>, is_settled: bool}  $part */
    private static function notSettled(array $part): PeriodOutcome
    {
        [$en, $ar] = [PeriodName::between($part['from'], $part['to'], 'en'), PeriodName::between($part['from'], $part['to'], 'ar')];

        return $part['rates'] === []
            ? PeriodOutcome::notChecked(Unavailable::NO_RATE_RULE_IN_FORCE, [
                'en' => $en.': suppliers charged tax, and no approved rule states a rate for these days.',
                'ar' => $ar.': تقاضى مورّدون ضريبة، ولا تنص أي قاعدة معتمَدة على نسبة لهذه الأيام.',
            ])
            : PeriodOutcome::notChecked(Unavailable::RATE_NOT_SETTLED, [
                'en' => $en.': suppliers charged tax at none of the rates stated for these days. An approved rule of then lowers the rate and does not say to what, or two versions of one rule claim these days, so it cannot be said whether what was charged is one of them.',
                'ar' => $ar.': تقاضى مورّدون ضريبة ليست بأي من النسب المنصوص عليها لهذه الأيام. وتخفّض قاعدة معتمَدة حينها النسبة دون أن تذكر إلى كم، أو تتنازع نسختان من قاعدة واحدة هذه الأيام، فلا يمكن القول هل ما تقاضوه واحدة منها.',
            ]);
    }

    /**
     * @param  non-empty-list<array{0: array{from: string, to: string, rates: list<string>, is_settled: bool}, 1: list<stdClass>}>  $outside
     * @param  list<array<string, mixed>>  $listed  every rate of the period, with the days it governed
     * @param  array<string, mixed>  $scope
     */
    private static function finding(LegalAuditRun $run, AuditPeriod $period, array $scope, array $outside, array $listed): AuditFinding
    {
        $rows = array_merge(...array_column($outside, 1));
        $documents = array_values(array_unique(array_merge(...array_map(
            static fn (stdClass $row): array => array_map(intval(...), (array) json_decode((string) $row->ids, true)), $rows,
        ))));

        return new AuditFinding(
            type: FindingType::PURCHASE_TAX_AT_NO_RATE_IN_FORCE,
            scope: $scope,
            evidence: [[
                'kind' => 'suppliers_tax_at_no_rate',
                'period_key' => $period->key,
                'documents' => count($documents),
                'document_ids' => array_slice($documents, 0, self::NAMED),
                'rates_in_force' => array_values(array_unique(array_merge(...array_map(static fn (array $one): array => $one[0]['rates'], $outside)))),
                'rule_version_ids' => array_column($listed, 'rule_version_id'),
                'rules' => HistoricalAudit::whenEachGoverned($listed),
            ]],
            methodologyByLocale: FindingType::describe(FindingType::PURCHASE_TAX_AT_NO_RATE_IN_FORCE),
            confidence: FindingConfidence::RULE_APPLIED,
            affectedPeriods: [$period->key],
            remediation: [
                'en' => 'Open the documents named here and look at the tax the supplier printed on each. Where the supplier charged the tax of another country, say under the tax settings that it cannot be recovered. Where the rate is a mistake, ask the supplier for a corrected document. Where the rate is right, a rule for it is missing here.',
                'ar' => 'افتح المستندات المذكورة هنا وانظر إلى الضريبة التي طبعها المورّد على كل منها. فإن تقاضى المورّد ضريبة بلد آخر فاذكر في إعدادات الضريبة أنها غير قابلة للاسترداد. وإن كانت النسبة خطأً فاطلب من المورّد مستنداً مصحَّحاً. وإن كانت النسبة صحيحة فالقاعدة الخاصة بها ناقصة هنا.',
            ],
            figures: self::figures($outside, (string) $run->currency_code),
            ruleVersionIds: array_values(array_unique(array_column($listed, 'rule_version_id'))),
            currency: (string) $run->currency_code,
        );
    }

    /**
     * What was charged and on what, and what one rate would have come to where only one was in force.
     *
     * None at all where part of it is in a currency with no rate on record for its day: a sum that left
     * something out would be read as the whole.
     *
     * @param  list<array{0: array{from: string, to: string, rates: list<string>, is_settled: bool}, 1: list<stdClass>}>  $outside
     * @return array<string, string>
     */
    private static function figures(array $outside, string $currency): array
    {
        $rates = [];

        foreach ($outside as [$part]) {
            foreach ($part['rates'] as $rate) {
                $rates[(string) BigDecimal::of($rate)->strippedOfTrailingZeros()] = $rate;
            }
        }

        $tax = new MoneySum($currency, CurrencyConverter::make());
        $base = new MoneySum($currency, CurrencyConverter::make());

        foreach ($outside as [, $rows]) {
            foreach ($rows as $row) {
                $day = CarbonImmutable::parse((string) $row->date);
                $tax->add((string) $row->tax, (string) $row->code, $day, (int) $row->company_id);
                $base->add((string) $row->base, (string) $row->code, $day, (int) $row->company_id);
            }
        }

        if (! $tax->isComplete() || ! $base->isComplete()) {
            return [];
        }

        $charged = $tax->total();
        $figures = ['tax_recorded' => $charged->toDecimalString(), 'purchases_base' => $base->total()->toDecimalString()];

        if (count($rates) !== 1) {
            return $figures;
        }

        $atTheRate = $base->total()->multipliedBy(BigDecimal::of(array_values($rates)[0]))->dividedBy('100');

        return [
            ...$figures,
            'tax_estimated' => $atTheRate->toDecimalString(),
            'difference' => $charged->minus($atTheRate)->toDecimalString(),
        ];
    }

    /** @param  array<string, mixed>  $scope */
    private static function contested(RatesInForce $rates, AuditPeriod $period, array $scope): PeriodOutcome
    {
        $clashes = $rates->ambiguous();
        $competing = array_values(array_unique(array_merge(...array_column($clashes, 'version_ids'))));

        return PeriodOutcome::examined($competing, [new AuditFinding(
            type: FindingType::SEVERAL_RULE_VERSIONS_COVER_THE_PERIOD,
            scope: $scope,
            evidence: array_map(static fn (array $clash): array => [
                'kind' => 'rule_versions_competing', 'rule_key' => $clash['rule_key'], 'rule_version_ids' => $clash['version_ids'],
            ], $clashes),
            methodologyByLocale: FindingType::describe(FindingType::SEVERAL_RULE_VERSIONS_COVER_THE_PERIOD),
            confidence: FindingConfidence::ARITHMETIC,
            affectedPeriods: [$period->key],
            remediation: [
                'en' => 'Record and activate a version of this rule that supersedes the ones named here, so that one version answers for these dates. What suppliers charged was not held against any rate for this period.',
                'ar' => 'سجِّل نسخة من هذه القاعدة تَحلّ محل النسخ المذكورة هنا وفعِّلها، حتى تجيب نسخة واحدة عن هذه التواريخ. ولم يُقَس ما تقاضاه المورّدون على أي نسبة لهذه الفترة.',
            ],
            ruleVersionIds: $competing,
        )]);
    }

    private static function after(string $day, int $days): string
    {
        return CarbonImmutable::parse($day)->addDays($days)->toDateString();
    }
}
