<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Legal\Rules\LawOfAPlace;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Rules\RuleWords;
use App\Domain\Legal\Rules\ShareOf;
use App\Domain\Legal\Simulation\ChargeBasis;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Brick\Math\BigDecimal;

/**
 * The approved percentage rates for one tax over a period, and the reliefs from it, cut where the law
 * changed inside it.
 *
 * Each stretch holds the rules that governed it from its first day to its last, so whatever happened
 * on a date is judged by the law of that date. A period the law did not move in has one stretch.
 *
 * A percentage and nothing else: a rate stated in days or in a count is a real rule about something
 * a tax figure is not. And of the tax asked about: {@see TaxType} says why a rule that names no tax
 * is left out of every estimate. A share of something other than what the tax is charged on is left
 * out too: {@see RateBasis}.
 *
 * @phpstan-type Clash array{rule_key: string, title: string, title_ar: string, rule_id: int, version_ids: list<int>}
 * @phpstan-type Might array{title: string, title_ar: string|null, rate: string|null} what a rule that has not answered would charge
 * @phpstan-type Stretch array{from: string, to: string, governing: list<array{0: LegalRule, 1: LegalRuleVersion}>, ambiguous: list<Clash>}
 */
final readonly class RatesInForce
{
    /** @param  non-empty-list<Stretch>  $stretches */
    private function __construct(public array $stretches) {}

    /**
     * The rates of the entity's place, read with those of everything the place is part of: a company
     * in an emirate charges the tax its country sets. Two of them that disagree about one sale are a
     * doubt like any other, and are refused where the sale is decided.
     */
    public static function over(RulesInForce $rules, LegalEntity $entity, string $tax, string $from, string $to): self
    {
        return $entity->jurisdiction_id === null
            ? new self([['from' => $from, 'to' => $to, 'governing' => [], 'ambiguous' => []]])
            : self::in($rules, LawOfAPlace::reaching((int) $entity->jurisdiction_id), $tax, $from, $to);
    }

    /**
     * The tax on value added under the name this entity's place gives it, and its rates.
     *
     * One country calls it VAT, another GST, and none charges both. Where no approved rule states
     * either, the answer is VAT with no rate.
     *
     * @return array{0: string, 1: self}
     */
    public static function onValueAdded(RulesInForce $rules, LegalEntity $entity, string $from, string $to): array
    {
        $found = [];

        foreach (TaxType::VALUE_ADDED as $tax) {
            $found[$tax] = self::over($rules, $entity, $tax, $from, $to);

            if ($found[$tax]->listed() !== [] || self::contestedRates($tax, $found[$tax]->ambiguous()) !== []) {
                return [$tax, $found[$tax]];
            }
        }

        return [TaxType::VAT, $found[TaxType::VAT]];
    }

    /**
     * The same for the places named and no other, whichever entity is asking.
     *
     * @param  int|list<int>  $jurisdiction
     */
    public static function in(RulesInForce $rules, int|array $jurisdiction, string $tax, string $from, string $to): self
    {
        $relieves = TaxRelief::from($tax);

        return new self($rules->stretchesOf(
            $jurisdiction,
            $from,
            $to,
            [RuleOutcome::RATE, RuleOutcome::EXEMPTION],
            static fn (LegalRule $rule, LegalRuleVersion $version): bool => $rule->kind === RuleOutcome::EXEMPTION
                ? $relieves($rule, $version)
                : self::isARateFor($tax, $rule, $version),
        ));
    }

    /**
     * Every rule that governed some part of the period, each once.
     *
     * @return list<array{0: LegalRule, 1: LegalRuleVersion}>
     */
    public function governing(): array
    {
        $found = [];

        foreach ($this->stretches as $stretch) {
            foreach ($stretch['governing'] as $pair) {
                $found[(int) $pair[1]->id] = $pair;
            }
        }

        return array_values($found);
    }

    /**
     * Whether a rule states what this tax is charged at.
     *
     * A sales tax is also charged on goods as they cross a border, on their declared value. That rate
     * is the same tax and not the one on a sale, and beside it no sale would have a rate that is
     * settled.
     */
    public static function isARateFor(string $tax, LegalRule $rule, LegalRuleVersion $version): bool
    {
        $outcome = (array) $version->outcome;

        return ($outcome['unit'] ?? null) === 'percent'
            && isset($outcome['rate'])
            && RateBasis::of($outcome) === null
            && ($tax === TaxType::CUSTOMS || ! ChargeBasis::isAtTheBorder($outcome['basis'] ?? null))
            && TaxType::of($outcome, (string) $rule->key) === $tax;
    }

    /**
     * Every rate the period was judged by, with the part of the period it governed.
     *
     * Named whether or not it decided anything, by its title and the label its pack was published
     * under as well as by its key and id: a figure worked out from a rule can be checked again only if
     * it says which reviewed text was read, and a person looks that up by the first two.
     *
     * One on a band of the profit says which, because it is not the rate on the rest.
     *
     * @return list<array{rule_key: string, title: string, title_ar: string, rule_version_id: int, pack_version: string, rate: string, from: string, to: string, charged_on?: array{en: string, ar: string}}>
     */
    public function listed(): array
    {
        $listed = [];

        foreach ($this->stretches as $stretch) {
            foreach ($stretch['governing'] as [$rule, $version]) {
                if ($rule->kind !== RuleOutcome::RATE) {
                    continue;
                }

                $id = (int) $version->id;
                $outcome = (array) $version->outcome;
                $band = ProfitBand::isNamedIn($outcome['basis'] ?? null) ? ProfitBand::read($outcome['basis'])?->inWords() : null;
                // Said beside the rate where it is a part of the profit, and where its rule names
                // something nobody here can read and the rate was taken as the one of the tax.
                $unread = ShareOf::unread(RuleOutcome::RATE, $outcome);
                $on = match (true) {
                    $band !== null => ['en' => $band[0], 'ar' => $band[1]],
                    $unread !== null => RuleWords::say('share.taken_as_the_base', ['words' => str_replace('_', ' ', $unread)]),
                    default => null,
                };

                $listed[$id] ??= [
                    'rule_key' => (string) $rule->key,
                    'title' => (string) $rule->title,
                    'title_ar' => (string) $rule->title_ar,
                    'rule_version_id' => $id,
                    'pack_version' => (string) $version->packVersion?->version_label,
                    'rate' => (string) $outcome['rate'],
                    'from' => $stretch['from'],
                    'to' => $stretch['to'],
                    ...($on === null ? [] : ['charged_on' => $on]),
                ];
                $listed[$id]['to'] = $stretch['to'];
            }
        }

        return array_values($listed);
    }

    /**
     * Every relief from the tax the period was judged by, with the part of it each governed.
     *
     * @return list<array<string, mixed>>
     */
    public function reliefs(): array
    {
        $listed = [];

        foreach ($this->stretches as $stretch) {
            foreach (TaxRelief::among($stretch['governing']) as $relief) {
                $listed[$relief->versionId] ??= [...$relief->toArray(), 'from' => $stretch['from'], 'to' => $stretch['to']];
                $listed[$relief->versionId]['to'] = $stretch['to'];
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
     * The dates inside the period on which a rate or a relief started, stopped or changed.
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
     * @return array<string, list<Might>>
     */
    public static function contestedRates(string $tax, array $clashes): array
    {
        return array_map(
            static fn (array $versions): array => array_values(array_map(
                static fn (LegalRuleVersion $version): array => self::might($version->rule, (string) ((array) $version->outcome)['rate']),
                array_filter($versions, static fn (LegalRuleVersion $version): bool => self::isARateFor($tax, $version->rule, $version)),
            )),
            self::contested($clashes, RuleOutcome::RATE),
        );
    }

    /**
     * What each version of a contested relief would leave, by rule key. A version that relieves a part
     * and does not say how much leaves null.
     *
     * @param  list<Clash>  $clashes
     * @return array<string, list<Might>>
     */
    public static function contestedReliefs(array $clashes): array
    {
        return array_map(
            static fn (array $versions): array => array_map(
                static fn (LegalRuleVersion $version): array => self::might($version->rule, TaxRelief::of($version->rule, $version)?->rate),
                $versions,
            ),
            self::contested($clashes, RuleOutcome::EXEMPTION),
        );
    }

    /** @return Might */
    private static function might(LegalRule $rule, ?string $rate): array
    {
        return ['title' => (string) $rule->title, 'title_ar' => $rule->title_ar, 'rate' => $rate];
    }

    /**
     * The versions that claim one date, by the key of their rule.
     *
     * @param  list<Clash>  $clashes
     * @return array<string, list<LegalRuleVersion>>
     */
    private static function contested(array $clashes, string $kind): array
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

        $found = [];

        foreach ($clashes as $clash) {
            foreach ($clash['version_ids'] as $id) {
                $version = $versions->get($id);

                if ($version?->rule !== null && $version->rule->kind === $kind) {
                    $found[$clash['rule_key']][] = $version;
                }
            }
        }

        return $found;
    }
}
