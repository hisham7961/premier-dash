<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Brick\Math\BigDecimal;

/**
 * The approved percentage rates for one tax over a period, cut where the law changed inside it.
 *
 * Each stretch holds the rates that governed it from its first day to its last, so whatever happened
 * on a date is judged by the rate of that date. A period the law did not move in has one stretch.
 *
 * A percentage and nothing else: a rate stated in days or in a count is a real rule about something
 * a tax figure is not. And of the tax asked about: {@see TaxType} says why a rule that names no tax
 * is left out of every estimate. A share of something other than what the tax is charged on is left
 * out too: {@see RateBasis}.
 *
 * @phpstan-type Clash array{rule_key: string, rule_id: int, version_ids: list<int>}
 * @phpstan-type Stretch array{from: string, to: string, governing: list<array{0: LegalRule, 1: LegalRuleVersion}>, ambiguous: list<Clash>}
 */
final readonly class RatesInForce
{
    /** @param  non-empty-list<Stretch>  $stretches */
    private function __construct(public array $stretches) {}

    public static function over(RulesInForce $rules, LegalEntity $entity, string $tax, string $from, string $to): self
    {
        if ($entity->jurisdiction_id === null) {
            return new self([['from' => $from, 'to' => $to, 'governing' => [], 'ambiguous' => []]]);
        }

        return new self($rules->stretchesOf(
            (int) $entity->jurisdiction_id,
            $from,
            $to,
            [RuleOutcome::RATE],
            static fn (LegalRule $rule, LegalRuleVersion $version): bool => self::isARateFor($tax, $rule, $version),
        ));
    }

    public static function isARateFor(string $tax, LegalRule $rule, LegalRuleVersion $version): bool
    {
        $outcome = (array) $version->outcome;

        return ($outcome['unit'] ?? null) === 'percent'
            && isset($outcome['rate'])
            && RateBasis::of($outcome) === null
            && TaxType::of($outcome, (string) $rule->key) === $tax;
    }

    /**
     * Every rate the period was judged by, with the part of the period it governed.
     *
     * Named whether or not it decided anything, by its title and the label its pack was published
     * under as well as by its key and id: a figure worked out from a rule can be checked again only if
     * it says which reviewed text was read, and a person looks that up by the first two.
     *
     * @return list<array{rule_key: string, title: string, title_ar: string, rule_version_id: int, pack_version: string, rate: string, from: string, to: string}>
     */
    public function listed(): array
    {
        $listed = [];

        foreach ($this->stretches as $stretch) {
            foreach ($stretch['governing'] as [$rule, $version]) {
                $id = (int) $version->id;

                $listed[$id] ??= [
                    'rule_key' => (string) $rule->key,
                    'title' => (string) $rule->title,
                    'title_ar' => (string) $rule->title_ar,
                    'rule_version_id' => $id,
                    'pack_version' => (string) $version->packVersion?->version_label,
                    'rate' => (string) ((array) $version->outcome)['rate'],
                    'from' => $stretch['from'],
                    'to' => $stretch['to'],
                ];
                $listed[$id]['to'] = $stretch['to'];
            }
        }

        return array_values($listed);
    }

    /**
     * Rules two approved versions of which claim the same date, neither having replaced the other.
     *
     * @return list<Clash>
     */
    public function ambiguous(): array
    {
        $clashes = [];

        foreach ($this->stretches as $stretch) {
            foreach ($stretch['ambiguous'] as $clash) {
                $clashes[$clash['rule_id'].':'.implode(',', $clash['version_ids'])] = $clash;
            }
        }

        return array_values($clashes);
    }

    /**
     * The dates inside the period on which a rate started, stopped or changed.
     *
     * @return list<string>
     */
    public function changedOn(): array
    {
        return array_slice(array_column($this->stretches, 'from'), 1);
    }

    /** `5` and `5.0` are one rate written twice. */
    public static function isTheSameRate(string $one, string $other): bool
    {
        return BigDecimal::of($one)->isEqualTo(BigDecimal::of($other));
    }

    /**
     * What each version of a contested rule would charge, by rule key.
     *
     * A version that is not a rate for this tax at all states nothing here: were it the one that
     * stands, the rule would put no rate on these goods.
     *
     * @param  list<Clash>  $clashes
     * @return array<string, list<string>>
     */
    public static function contestedRates(string $tax, array $clashes): array
    {
        if ($clashes === []) {
            return [];
        }

        $versions = LegalRuleVersion::query()
            ->whereIn('id', array_merge(...array_column($clashes, 'version_ids')))
            ->with('rule')
            ->orderBy('id')
            ->get()
            ->keyBy('id');

        $rates = [];

        foreach ($clashes as $clash) {
            $rates[$clash['rule_key']] ??= [];

            foreach ($clash['version_ids'] as $id) {
                $version = $versions->get($id);

                if ($version?->rule !== null && self::isARateFor($tax, $version->rule, $version)) {
                    $rates[$clash['rule_key']][] = (string) ((array) $version->outcome)['rate'];
                }
            }
        }

        return $rates;
    }
}
