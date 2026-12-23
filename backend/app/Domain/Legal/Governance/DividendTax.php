<?php

declare(strict_types=1);

namespace App\Domain\Legal\Governance;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\CrossBorder\Withholding;
use App\Domain\Legal\FactField;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RecordAttribute;
use App\Domain\Legal\Rules\RuleName;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Tax\RateTerms;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Legal\Tax\WithholdingRates;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\TaxTreaty;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * What the company's own country has it hold back from what an owner is due.
 *
 * The rate is the one an approved rule states for a dividend on the day it is paid, asked of the same
 * rules a payment to a supplier abroad is asked of. Where no rule states one for this owner the tax is
 * unknown: that nothing is held back is an answer only a rule can give.
 *
 * A treaty is never taken off here. What has to be shown for its rate is settled on a payment between
 * related parties, and a relief nobody proved is a tax the company still owes.
 */
final class DividendTax
{
    /** @var array<string, bool> whether a treaty with a country is in force that day, looked up once for each */
    private array $treaties = [];

    private function __construct(
        private readonly LegalEntity $entity,
        private readonly WithholdingRates $rates,
        private readonly string $day,
        private readonly string $home,
    ) {}

    public static function over(RulesInForce $rules, LegalEntity $entity, string $day): self
    {
        return new self($entity, WithholdingRates::over($rules, $entity, $day, $day), $day, strtoupper(trim((string) $entity->country_code)));
    }

    /**
     * @return array{tax: Metric, rule: array{title: string, title_ar: string, rule_key: string, rule_version_id: int, rate: ?string}|null, treaty: bool}
     */
    public function from(LegalEntityFact $holding, Money $due): array
    {
        $country = self::countryOf($holding);

        if ($this->entity->jurisdiction_id === null) {
            return self::unknown(Unavailable::NOBODY_RECORDED_IT, [
                'Where this company is registered is not on record, so no rule on tax held back from a dividend can be looked for.',
                'مكان تسجيل هذه الشركة غير مدوَّن، فلا يمكن البحث عن قاعدة للضريبة المستقطعة من الأرباح.',
            ]);
        }

        if ($country === null) {
            return self::unknown(Unavailable::NOBODY_RECORDED_IT, [
                'The country of this owner is not on record, so which rule applies cannot be told.',
                'دولة هذا المالك غير مدوَّنة، فلا يُعرف أي قاعدة تنطبق.',
            ]);
        }

        // A rule that does not speak of who is paid is about those abroad, which is what withholding reaches.
        if ($country === $this->home && ! $this->rates->readTheCountry()) {
            return self::unknown(Unavailable::NO_RATE_RULE_IN_FORCE, [
                'This owner is in the company\'s own country, and no approved rule says whether tax is held back from an owner there.',
                'هذا المالك في دولة الشركة نفسها، ولا توجد قاعدة معتمدة تبيّن هل تُستقطع ضريبة من مالك فيها.',
            ]);
        }

        $asked = $this->rates->on($this->rates->stretchOf($this->day), $country, CrossBorderVocabulary::DIVIDEND, self::known($holding));
        $settled = $asked['settled'];

        if ($settled === null) {
            $in = $this->rates->rates;
            $isOpen = $asked['covered'] && ($in->listed() !== [] || $in->ambiguous() !== [] || $in->reliefs() !== []);

            return self::unknown($isOpen ? Unavailable::RATE_NOT_SETTLED : Unavailable::NO_RATE_RULE_IN_FORCE, $asked['why'], $this->hasTreaty($country));
        }

        $rule = array_intersect_key($settled, array_flip(['title', 'title_ar', 'rule_key', 'rule_version_id', 'rate']));

        /** @var RateTerms $terms */
        $terms = $settled['terms'];

        if ($settled['rate'] !== null && ! $terms->isOnTheUsualBase(TaxType::WITHHOLDING)) {
            return ['rule' => $rule] + self::unknown(Unavailable::RATE_NOT_SETTLED, $terms->whyNotApplied(RuleName::of($settled)), $this->hasTreaty($country));
        }

        [$tax, $basis] = $settled['rate'] === null ? [Money::zero($due->currency), self::nothing($settled)] : [
            // Multiplied first and divided once, to the smallest coin of the currency it is paid in.
            Money::of($due->amount->multipliedBy($settled['rate'])->dividedBy(100, CurrencyPrecision::for($due->currency), RoundingMode::HalfUp), $due->currency),
            self::worked($settled),
        ];

        return ['tax' => Metric::estimated($tax, $basis[0], [], $basis[1]), 'rule' => $rule, 'treaty' => ! $tax->isZero() && $this->hasTreaty($country)];
    }

    /**
     * What a rule may ask of an owner. Only what somebody checked counts, as on any other payment.
     *
     * @return array<string, mixed>
     */
    private static function known(LegalEntityFact $holding): array
    {
        $share = FactField::decimal($holding->value['percentage'] ?? null);

        return $holding->provenance !== LegalFactKey::VERIFIED || $share === null ? [] : [RecordAttribute::RECIPIENT_SHAREHOLDING => (string) $share];
    }

    /** The country on the holding, or that of the company behind it where the reader reaches that company. */
    private static function countryOf(LegalEntityFact $holding): ?string
    {
        $said = strtoupper(trim((string) ($holding->value['country'] ?? '')));

        if ($said === '' && isset($holding->value['holder_entity_id'])) {
            $said = strtoupper(trim((string) LegalEntity::query()->whereKey($holding->value['holder_entity_id'])->value('country_code')));
        }

        return $said === '' ? null : $said;
    }

    private function hasTreaty(string $country): bool
    {
        return $this->home !== '' && $country !== $this->home && ($this->treaties[$country] ??= Withholding::treatiesBetween($this->home, $country)
            ->contains(fn (TaxTreaty $treaty): bool => $treaty->versions()->governingOn(CarbonImmutable::parse($this->day))->exists()));
    }

    /**
     * @param  array<string, mixed>  $settled
     * @return array{0: string, 1: string}
     */
    private static function worked(array $settled): array
    {
        [$rule, $ruleAr] = RuleName::of($settled);

        return [
            $settled['rate'].'% of what this owner is due, by the approved rule '.$rule.'.',
            $settled['rate'].'% مما يستحقه هذا المالك، بالقاعدة المعتمدة '.$ruleAr.'.',
        ];
    }

    /**
     * @param  array<string, mixed>  $settled
     * @return array{0: string, 1: string}
     */
    private static function nothing(array $settled): array
    {
        [$rule, $ruleAr] = RuleName::of($settled);

        return [
            'The approved rule '.$rule.' leaves no tax to hold back from this owner.',
            'القاعدة المعتمدة '.$ruleAr.' لا تترك ضريبة تُستقطع من هذا المالك.',
        ];
    }

    /**
     * @param  array{0: string, 1: string}  $why
     * @return array{tax: Metric, rule: null, treaty: bool}
     */
    private static function unknown(string $reason, array $why, bool $treaty = false): array
    {
        return ['tax' => Metric::missing($reason, $why[0], $why[1]), 'rule' => null, 'treaty' => $treaty];
    }
}
