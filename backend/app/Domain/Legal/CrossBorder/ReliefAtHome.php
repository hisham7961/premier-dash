<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RatesForEntity;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Tax\DoubleTaxRelief;
use App\Domain\Legal\Tax\ProfitBands;
use App\Domain\Legal\Tax\RateBasis;
use App\Domain\Legal\Tax\ReliefInForce;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;

/**
 * What this business's own country does about the tax another country held back on a payment it receives.
 *
 * The rate on the profit and the rule of relief are the ones the tax page reads for that day, and the
 * case keeps which version each was. What a party abroad is given back is that party's own tax and comes
 * out of its own profit, which nobody here knows, so it is never worked out.
 *
 * One payment is taken as part of a profit that is taxed at one rate. Where the rate turns on how large
 * the whole profit is, or the rule counts what is left after costs nobody has given, the amounts that
 * need it are left out and the reason stands in their place.
 */
final readonly class ReliefAtHome
{
    /** What {@see self::decide()} works out, each an amount in the currency of the payment or null. */
    public const FIGURES = ['tax_here', 'most', 'given_back', 'still_due', 'off_the_rest', 'not_given_back'];

    public function __construct(
        private RatesForEntity $rates = new RatesForEntity,
        private ReliefInForce $relief = new ReliefInForce,
    ) {}

    /**
     * Which rules of the country speak to it, to be kept with the case.
     *
     * @return array{jurisdiction_id: int, relief: array{rule_version_id: int|null, why: string|null}, rate: array{percent: string|null, rule_version_id: int|null, why: string|null}, left_out: list<int>}
     */
    public function put(LegalEntity $entity, Jurisdiction $home, string $on): array
    {
        $rule = $this->relief->for($entity, $home, DoubleTaxRelief::CREDIT, $on, $on);

        return [
            'jurisdiction_id' => (int) $home->id,
            'relief' => [
                'rule_version_id' => $rule instanceof DoubleTaxRelief ? $rule->rule['version_id'] : null,
                'why' => match (true) {
                    $rule === null => 'no_approved_rule_gives_it_back',
                    $rule instanceof Metric => 'what_is_given_back_is_not_settled',
                    default => null,
                },
            ],
            'rate' => $this->rateOn($entity, $home, $on),
            // Rules that keep some income out of the profit. Whether one covers this payment is for a person.
            'left_out' => array_values(array_filter(array_map(
                static fn (array $row): ?int => $row['verdict'] === RuleEvaluator::NO ? null : $row['version_id'],
                $this->rates->all($entity, (int) $home->id, $on, TaxType::CORPORATE_INCOME, RateBasis::LEFT_OUT),
            ))),
        ];
    }

    /**
     * The rule versions a case names here.
     *
     * @param  array<string, mixed>  $case
     * @return list<int>
     */
    public static function versionsIn(array $case): array
    {
        $here = $case['at_home'] ?? [];

        return array_values(array_filter([$here['relief']['rule_version_id'] ?? null, $here['rate']['rule_version_id'] ?? null, ...($here['left_out'] ?? [])]));
    }

    /**
     * What comes back of the tax that was held back, and what is left to pay here.
     *
     * Each tax is multiplied out in full and rounded once.
     *
     * @param  array<string, mixed>  $case
     * @param  Collection<int, LegalRuleVersion>  $versions  keyed by id
     * @param  string|null  $treatyMethod  the way the treaty between the two names, where there is one
     * @return array<string, mixed>
     */
    public static function decide(array $case, Money $gross, Money $withheld, Collection $versions, ?string $treatyMethod): array
    {
        ['jurisdiction_id' => $home, 'relief' => $relief, 'rate' => $rate, 'left_out' => $leftOut] = $case['at_home'];
        $costs = isset($case['costs']) ? Money::of((string) $case['costs'], $gross->currency)->rounded() : null;
        $gross = $gross->rounded();
        $left = $costs === null ? $gross : $gross->minus($costs);
        $version = $versions->get($relief['rule_version_id'] ?? 0);
        $rule = $version instanceof LegalRuleVersion ? DoubleTaxRelief::statedBy(new LegalRule, $version) : null;
        $reasons = array_filter([
            $rate['why'],
            $relief['why'] === 'no_approved_rule_gives_it_back' && $treatyMethod === DoubleTaxRelief::EXEMPTION
                ? 'the_treaty_leaves_it_out_and_no_rule_says_how' : $relief['why'],
            $rule !== null && $treatyMethod === DoubleTaxRelief::EXEMPTION && ! $rule->standsOverATreaty
                ? 'the_treaty_names_an_exemption_and_the_rule_a_credit' : null,
        ]);

        $taxOn = static fn (Money $income): ?Money => $rate['percent'] === null ? null : ($income->isPositive() ? Money::of(
            $income->amount->multipliedBy($rate['percent'])->dividedBy(100, CurrencyPrecision::for($income->currency), RoundingMode::HalfUp), $income->currency,
        ) : Money::zero($income->currency));

        $here = $taxOn($left);
        $most = $given = null;

        if ($rule?->isLimited === true) {
            $counted = $rule->income === DoubleTaxRelief::BEFORE_COSTS ? $gross : ($costs === null ? null : $left);
            $most = $counted === null ? null : $taxOn($counted);
            $given = $most === null ? null : self::smaller($withheld, $most);
            $reasons[] = $counted === null ? 'the_costs_of_earning_it_are_not_given' : null;
        } elseif ($rule !== null) {
            // Nothing comes off where there is no tax for it to come off.
            $given = $rate['percent'] !== null && BigDecimal::of($rate['percent'])->isZero() ? Money::zero($gross->currency) : $withheld;
        }

        $above = static fn (?Money $one, ?Money $other): ?Money => $one === null || $other === null ? null
            : ($one->compareTo($other) > 0 ? $one->minus($other) : Money::zero($one->currency));

        return [
            'jurisdiction_id' => $home,
            'relief_version_id' => $relief['rule_version_id'],
            'rate_version_id' => $rate['rule_version_id'],
            'percent' => $rate['percent'],
            'costs' => $costs?->toDecimalString(),
            ...array_map(static fn (?Money $amount): ?string => $amount?->toDecimalString(), [
                'tax_here' => $here,
                'most' => $most,
                'given_back' => $given,
                'still_due' => $above($here, $given),
                'off_the_rest' => $above($given, $here),
                'not_given_back' => $above($withheld, $given),
            ]),
            'reasons' => [
                ...array_map(static fn (string $key): array => ['key' => $key], array_values(array_unique(array_filter($reasons)))),
                ...($leftOut === [] ? [] : [['key' => 'a_rule_keeps_some_income_out', 'names' => array_map(strval(...), $leftOut)]]),
            ],
        ];
    }

    /** @return array{percent: string|null, rule_version_id: int|null, why: string|null} */
    private function rateOn(LegalEntity $entity, Jurisdiction $home, string $on): array
    {
        $found = $this->rates->onProfit($entity, (int) $home->id, $on, ['', '']);

        if ($found instanceof ProfitBands) {
            $found = count($found->rates) === 1 && $found->rates[0]['terms']->isOnTheWholeProfit() ? $found->rates[0] : null;
        }

        return match (true) {
            $found === null => ['percent' => null, 'rule_version_id' => null, 'why' => 'the_rate_turns_on_the_whole_profit'],
            $found instanceof Metric => [
                'percent' => null, 'rule_version_id' => null,
                'why' => $found->reason === Unavailable::NO_RATE_RULE_IN_FORCE ? 'no_approved_rate_on_profit_at_home' : 'the_rate_on_profit_is_not_settled',
            ],
            // A relief that leaves the business out of the tax altogether leaves no percentage of it.
            default => ['percent' => (string) ($found['rate'] ?? '0'), 'rule_version_id' => (int) $found['rule_version_id'], 'why' => null],
        };
    }

    private static function smaller(Money $one, Money $other): Money
    {
        return $one->compareTo($other) > 0 ? $other : $one;
    }
}
