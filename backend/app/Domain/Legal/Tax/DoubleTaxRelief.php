<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * What a place does about a profit another country has taxed as well, as an approved rule states it.
 *
 * Two ways, and a treaty names one of them. The profit earned there is left out of the profit taxed
 * here, or it stays in and the tax paid there comes off the tax here. How much stays out, whether a
 * loss does too, whether the credit has a limit and what that limit is measured by are each the law's
 * to say, so each is a field of the rule and none has an answer of its own here.
 */
final readonly class DoubleTaxRelief
{
    public const CREDIT = 'credit';

    public const EXEMPTION = 'exemption';

    /** @var list<string> */
    public const METHODS = CrossBorderVocabulary::RELIEF_METHODS;

    /** All of the tax paid there comes off. */
    public const WITHOUT_LIMIT = 'none';

    /** No more than the tax here on the income from there: the tax here, times that income, over the taxable profit. */
    public const LIMITED = 'share_of_the_tax';

    /** @var list<string> */
    public const LIMITS = [self::WITHOUT_LIMIT, self::LIMITED];

    /** What the tax there was taken from, as it was paid. */
    public const BEFORE_COSTS = 'before_costs';

    /** What was earned there once its costs are taken off. */
    public const AFTER_COSTS = 'after_costs';

    /** @var list<string> */
    public const INCOMES = [self::BEFORE_COSTS, self::AFTER_COSTS];

    public const EACH_COUNTRY = 'each_country';

    public const ALL_COUNTRIES = 'all_countries';

    /** @var list<string> */
    public const REACHES = [self::EACH_COUNTRY, self::ALL_COUNTRIES];

    /** What is asked of one way and would be a second answer beside the other. */
    private const OF_AN_EXEMPTION = ['left_out_percent', 'losses_too'];

    private const OF_A_CREDIT = ['credit_limit', 'income_counted', 'limited_for'];

    /**
     * @param  BigDecimal|null  $leftOut  the percentage of what was earned there that stays out
     * @param  bool|null  $lossesToo  whether a loss stays out as well, or null where the rule does not say
     * @param  array{key: string, title: string, title_ar: string, version_id: int}  $rule
     */
    private function __construct(
        public string $method,
        public ?BigDecimal $leftOut,
        public ?bool $lossesToo,
        public bool $isLimited,
        public ?string $income,
        public ?string $reach,
        public bool $standsOverATreaty,
        public array $rule,
    ) {}

    /**
     * @param  array<string, mixed>  $outcome  the fields of the rule, each already right by itself
     * @return list<string>
     */
    public static function problemsWith(array $outcome): array
    {
        $problems = [];
        $has = static fn (string $field): bool => ($outcome[$field] ?? null) !== null;
        $method = $outcome['relief_method'] ?? null;

        if (is_string($outcome['tax'] ?? null) && in_array($outcome['tax'], TaxType::ALL, true) && ! TaxType::bearsLosses($outcome['tax'])) {
            $problems[] = 'only_a_tax_on_a_profit_is_relieved:double_tax_relief';
        }

        if ($method === self::EXEMPTION) {
            if (! $has('left_out_percent')) {
                $problems[] = 'an_exemption_says_how_much:double_tax_relief';
            } elseif (! self::isAPart($outcome['left_out_percent'])) {
                $problems[] = 'a_part_left_out_is_up_to_a_hundred:double_tax_relief';
            }

            if (array_filter(self::OF_A_CREDIT, $has) !== []) {
                $problems[] = 'this_is_asked_of_a_credit:double_tax_relief';
            }
        }

        if ($method === self::CREDIT) {
            if (! $has('credit_limit')) {
                $problems[] = 'a_credit_says_its_limit:double_tax_relief';
            }

            // A limit nobody can measure would be no limit, and one beside "none" a second answer.
            if ($has('income_counted') !== $has('limited_for') || $has('income_counted') !== (($outcome['credit_limit'] ?? null) === self::LIMITED)) {
                $problems[] = 'a_limit_says_how_it_is_measured:double_tax_relief';
            }

            if (array_filter(self::OF_AN_EXEMPTION, $has) !== []) {
                $problems[] = 'this_is_asked_of_an_exemption:double_tax_relief';
            }
        }

        return $problems;
    }

    /** What a version states, or null where its outcome is not one the registry would have accepted. */
    public static function statedBy(LegalRule $rule, LegalRuleVersion $version): ?self
    {
        $outcome = (array) $version->outcome;

        return RuleOutcome::problemsWith(RuleOutcome::DOUBLE_TAX_RELIEF, $outcome) !== [] ? null : new self(
            $outcome['relief_method'],
            isset($outcome['left_out_percent']) ? BigDecimal::of((string) $outcome['left_out_percent']) : null,
            $outcome['losses_too'] ?? null,
            ($outcome['credit_limit'] ?? null) === self::LIMITED,
            $outcome['income_counted'] ?? null,
            $outcome['limited_for'] ?? null,
            ($outcome['over_a_treaty'] ?? null) === true,
            [
                'key' => (string) $rule->key, 'title' => (string) $rule->title,
                'title_ar' => (string) ($rule->title_ar ?? $rule->title), 'version_id' => (int) $version->id,
            ],
        );
    }

    public function saysTheSameAs(self $other): bool
    {
        return $this->inTerms() === $other->inTerms();
    }

    /** Whether every part of what was earned there stays out of the profit taxed here. */
    public function leavesOutAll(): bool
    {
        return $this->leftOut?->isEqualTo(100) === true;
    }

    /** Whether it applies in spite of a treaty that names this method, or names none. */
    public function standsBeside(?string $treatyMethod): bool
    {
        return $treatyMethod === null || $treatyMethod === $this->method || $this->standsOverATreaty;
    }

    /**
     * What the rule says, for whoever records the figures it asks for.
     *
     * @return array{en: string, ar: string}
     */
    public function inWords(): array
    {
        $in = function (string $language): string {
            $say = static fn (string $key, array $with = []): string => (string) __('legal_tax_places.relief.'.$key, $with, $language);

            return implode(' ', $this->method === self::EXEMPTION ? array_filter([
                $this->leavesOutAll() ? $say('left_out') : $say('left_out_in_part', ['percent' => (string) $this->leftOut?->strippedOfTrailingZeros()]),
                $this->lossesToo === null ? null : $say($this->lossesToo ? 'losses_too' : 'losses_stay'),
            ]) : array_filter([
                $this->isLimited ? $say('credit_limited') : $say('credit'),
                $this->isLimited ? $say('measured.'.$this->income.'.'.$this->reach) : null,
            ]));
        };

        return ['en' => $in('en'), 'ar' => $in('ar')];
    }

    /**
     * The same of a wording that is only proposed, or nothing where it is not one that could be approved.
     *
     * @param  array<string, mixed>  $outcome
     * @return array{en: string, ar: string}
     */
    public static function said(array $outcome): array
    {
        return self::statedBy(new LegalRule, new LegalRuleVersion(['outcome' => $outcome]))?->inWords() ?? ['en' => '', 'ar' => ''];
    }

    private static function isAPart(mixed $percent): bool
    {
        try {
            $part = BigDecimal::of((string) $percent);
        } catch (MathException) {
            return false;
        }

        return $part->isPositive() && $part->isLessThanOrEqualTo(100);
    }

    /** @return list<mixed> */
    private function inTerms(): array
    {
        return [
            $this->method, $this->leftOut === null ? null : (string) $this->leftOut->strippedOfTrailingZeros(), $this->lossesToo,
            $this->isLimited, $this->income, $this->reach, $this->standsOverATreaty,
        ];
    }
}
