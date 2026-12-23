<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Obligations\EntityVerdict;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\LegalEntity;

/**
 * The taxes that are not the sales tax — V4 §10's *"other tax types"*.
 *
 * {@see TaxPosition} answers the sales tax. This answers withholding, digital services, payroll,
 * customs and corporate income, and most of what it does is decline to answer them — which is the
 * requirement, not a shortfall.
 *
 * ## The question this class exists to answer honestly
 *
 * §10 asks for the other tax types. The obvious implementation computes all four from whatever
 * the mirror happens to hold, and it would be wrong about three of them:
 *
 * - **Payroll** is measured on wages. This platform mirrors no employees and no payroll runs. The
 *   nearest thing available is a wage expense account in the ledger, and reading that as a
 *   payroll base is reading an accounting entry as a commercial fact — which §35 forbids and
 *   which the owner forbade again in his own words about `account.move.line`.
 * - **Customs** is measured on the customs value of imported goods, by tariff code. The mirror
 *   holds neither. `inventory_movements` records quantity, and the owner's instruction is
 *   explicit that a movement is not a sale and quantities from different sources are not added.
 *   A customs estimate from quantity alone would be a figure invented and then presented as tax.
 * - **Corporate income** is charged on taxable profit. The books hold accounting profit, which is
 *   where taxable profit starts and not what it is: the law's own adjustments come between the two,
 *   and no approved rule here states them.
 *
 * So all three answer `Unavailable::BASE_NOT_MIRRORED`, by name, with a sentence saying what is
 * missing and what would be needed. The rate rules for them are still READ, reported and counted
 * — the owner can see that his pack states a payroll rate and that this platform cannot apply it
 * — because "we hold no rule" and "we hold a rule and cannot measure its base" are different
 * answers and a reader deciding whether to chase an accountant needs the right one.
 *
 * ## Withholding, which can be answered, partly
 *
 * Withholding is deducted from amounts payable to somebody else, and the mirror holds those. The
 * figures here are what {@see WithholdingSchedule} comes to over the period, so the total and the
 * list of documents behind it are one answer.
 *
 * ## What is never done
 *
 * No rate is guessed. Where a jurisdiction's approved rules state no rate for a tax, or state
 * several that disagree about the same payment, the estimate is unavailable for that tax and
 * says which of the two it was. A standard regional rate is never substituted, and neither is
 * the rate the business happens to have been deducting.
 *
 * Nothing is stored, for {@see TaxPosition}'s reason: a figure about a mirror that has moved is
 * two numbers with no way to tell which is the business.
 */
final class OtherTaxPosition
{
    public function __construct(
        private readonly RulesInForce $rules = new RulesInForce,
        private readonly CreditsApplied $credits = new CreditsApplied,
    ) {}

    /**
     * Every tax but the sales tax, over one period.
     *
     * @return array<string, mixed>
     */
    public function for(LegalEntity $entity, string $from, string $to, TaxDisclosure $disclosure): array
    {
        $companies = EntityBooks::verifiedCompanies($entity);
        $currency = EntityBooks::currencyFor($entity, $companies);

        $taxes = [];

        foreach (TaxType::ALL as $tax) {
            if (in_array($tax, TaxType::ON_SALES, true)) {
                // Answered by `TaxPosition` and `SalesTaxByPlace`, which have a sale base and a rate
                // decision per kind of sale. Naming the first here and pointing at that endpoint is
                // better than a second, thinner answer to the same question.
                continue;
            }

            $taxes[$tax] = $this->one($tax, $entity, $companies, $from, $to, $currency, $disclosure);
        }

        return [
            'entity' => [
                'id' => (int) $entity->id,
                'name' => (string) $entity->name,
                'country_code' => (string) $entity->country_code,
            ],
            'period' => ['from' => $from, 'to' => $to],
            'currency' => $currency,
            'taxes' => $taxes,

            // Said once, at the top: the sales tax is a different endpoint rather than a tax this
            // payload forgot.
            'sales_tax_is_elsewhere' => [
                'tax' => TaxType::VAT,
                'note' => 'The sales tax has its own position, with a recorded figure to compare the estimate against.',
                'note_ar' => 'لضريبة المبيعات موقفها الخاص، ومعه رقم مسجَّل يُقارن به التقدير.',
            ],
        ];
    }

    /**
     * One tax.
     *
     * @param  list<int>  $companies
     * @return array<string, mixed>
     */
    private function one(
        string $tax,
        LegalEntity $entity,
        array $companies,
        string $from,
        string $to,
        ?string $currency,
        TaxDisclosure $disclosure,
    ): array {
        if ($tax === TaxType::DIGITAL_SERVICES) {
            return $this->onDigitalServices($entity, $companies, $from, $to, $currency, $disclosure);
        }

        $schedule = $tax === TaxType::WITHHOLDING ? WithholdingSchedule::of($this->rules, $entity, $companies, $from, $to, $currency) : null;
        $rates = $schedule->rates->rates ?? RatesInForce::over($this->rules, $entity, $tax, $from, $to);
        $applies = $schedule?->rates->applyTo() ?? self::whomEachCovers($entity, $rates);

        // The rules are reported whether or not the base can be measured. "No rule is in force"
        // and "a rule is in force and its base is not mirrored" are different answers, and the
        // reader deciding whether to call an accountant needs the right one.
        $rules = [
            'rules_in_force' => array_map(static fn (array $rate): array => [
                'key' => $rate['rule_key'],
                'title' => $rate['title'],
                'title_ar' => $rate['title_ar'],
                'rule_version_id' => $rate['rule_version_id'],
                'pack_version' => $rate['pack_version'],
                'rate' => $rate['rate'],
                'from' => $rate['from'],
                'to' => $rate['to'],
                'applies' => $applies[$rate['rule_version_id']],
                ...array_intersect_key($rate, ['charged_on' => true]),
            ], $rates->listed()),
            'rules_ambiguous' => $rates->ambiguous(),
            'rate_changed_on' => $rates->changedOn(),
        ];

        if ($schedule === null) {
            $notEstimable = TaxType::whyNotEstimable($tax);
            $unmeasured = Metric::unavailable(
                Unavailable::BASE_NOT_MIRRORED,
                $notEstimable['reason'],
                ['tax' => $tax],
                $notEstimable['reason_ar'],
            );

            return [
                'tax' => $tax,
                'base' => $unmeasured,
                'estimated' => $unmeasured,

                // Still asked. A credit recorded against a tax this platform cannot estimate has
                // nothing to be taken from, and is listed rather than lost.
                'credits' => $this->credits->against($entity, $tax, $from, $to, $unmeasured, $currency, $disclosure),
                ...$rules,
                'excluded_for_unknown_residence' => null,
                'missing_source' => $notEstimable['source'] === null ? null : [
                    'label' => $notEstimable['source'], 'label_ar' => $notEstimable['source_ar'],
                ],
            ];
        }

        [$base, $estimated, $excluded] = [$schedule->base(), $schedule->estimated(), $schedule->excluded()];

        // Before anything is withheld: what a reader may see of the credits is settled there.
        $credits = $this->credits->against($entity, $tax, $from, $to, $estimated, $currency, $disclosure);

        if (! $disclosure->recorded) {
            // Whoever may not see what was bought may not see it through the estimate's own working
            // either, nor through the part that was left out of it.
            $base = $disclosure->withheldFromTheRecord();
            $estimated = isset($estimated->meta['parts'])
                ? $estimated->withMeta(['parts' => array_map(
                    static fn (array $part): array => array_diff_key($part, ['base' => true]),
                    $estimated->meta['parts'],
                )])
                : $estimated;
            $excluded = $excluded === null ? null : [...$excluded, 'amount' => $disclosure->withheldFromTheRecord()];
        }

        if (! $disclosure->modelled) {
            $estimated = $disclosure->withheldFromTheEstimate();
        }

        return [
            'tax' => $tax,
            'base' => $base,
            'estimated' => $estimated,
            'credits' => $credits,
            ...$rules,
            'excluded_for_unknown_residence' => $excluded,
        ];
    }

    /**
     * The one of these taxes that is charged where the customers are, so it is read place by place.
     *
     * @param  list<int>  $companies
     * @return array<string, mixed>
     */
    private function onDigitalServices(LegalEntity $entity, array $companies, string $from, string $to, ?string $currency, TaxDisclosure $disclosure): array
    {
        $read = (new DigitalServices($this->rules))->of($entity, $companies, $from, $to, $currency);
        [$base, $estimated, $places] = [$read['base'], $read['estimated'], $read['places']];
        $credits = $this->credits->against($entity, TaxType::DIGITAL_SERVICES, $from, $to, $estimated, $currency, $disclosure);
        [$sales, $modelled] = [$disclosure->withheldFromTheRecord(), $disclosure->withheldFromTheEstimate()];

        foreach ($places as $at => $place) {
            $places[$at]['base'] = $disclosure->recorded ? $place['base'] : $sales;
            $places[$at]['parts'] = array_map(static fn (array $part): array => [
                ...$part,
                'base' => $disclosure->recorded ? $part['base'] : $sales,
                'estimated' => $disclosure->modelled ? $part['estimated'] : $modelled,
                // The steps hold both the sale and the tax on it.
                'working' => $disclosure->recorded && $disclosure->modelled ? $part['working'] : null,
            ], $place['parts']);
        }

        return [
            'tax' => TaxType::DIGITAL_SERVICES,
            'base' => $disclosure->recorded ? $base : $sales,
            'estimated' => $disclosure->modelled ? $estimated : $modelled,
            'credits' => $credits,
            'rules_in_force' => $read['rules'],
            'rules_ambiguous' => $read['ambiguous'],
            'rate_changed_on' => array_values(array_unique(array_filter(
                array_column($read['rules'], 'from'), static fn (string $day): bool => $day > $from,
            ))),
            'excluded_for_unknown_residence' => null,
            'places' => $places,
            'waiting_for' => $read['waiting_for'],
        ];
    }

    /**
     * What each rate's own rule says about this entity, by what was on record on the last day of the
     * period it governed.
     *
     * @return array<int, string>
     */
    private static function whomEachCovers(LegalEntity $entity, RatesInForce $rates): array
    {
        $until = array_column($rates->listed(), 'to', 'rule_version_id');
        $said = [];

        foreach ($rates->stretches as $stretch) {
            foreach ($stretch['governing'] as [, $version]) {
                $id = (int) $version->id;

                if (isset($until[$id])) {
                    $said[$id] ??= EntityVerdict::of($entity, $version, $until[$id])->answer;
                }
            }
        }

        return $said;
    }
}
