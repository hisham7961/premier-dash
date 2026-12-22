<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Brick\Math\BigDecimal;

/**
 * An approved relief from a tax on sales, and what it does to a sale it covers.
 *
 * A sale taxed at nought and a sale that is exempt both bear no tax, and they are not the same. The
 * first is a taxable sale and counts as one everywhere taxable sales are counted; the second is not.
 * Which of the two a law means is for its rule to say. Where a rule takes the tax off and does not
 * say, the tax is nought either way and the sale is kept apart from both.
 */
final readonly class TaxRelief
{
    /** Taxed at nought, and still a taxable sale. */
    public const ZERO_RATED = 'zero_rated';

    /** Not taxed, and not a taxable sale. */
    public const EXEMPT = 'exempt';

    /** Not something the tax is about at all. */
    public const OUTSIDE_SCOPE = 'outside_scope';

    /** Taxed at a lower rate the rule states. */
    public const REDUCED = 'reduced';

    /** @var list<string> */
    public const TREATMENTS = [self::ZERO_RATED, self::EXEMPT, self::OUTSIDE_SCOPE, self::REDUCED];

    /** @param  array<string, mixed>  $outcome  of an approved exemption */
    public static function takesAllOfIt(array $outcome): bool
    {
        return ($outcome['full'] ?? null) === true
            || in_array($outcome['treatment'] ?? null, [self::ZERO_RATED, self::EXEMPT, self::OUTSIDE_SCOPE], true);
    }

    /**
     * What a sale or a profit becomes under each, as a reader is told it.
     *
     * @return array{en: string, ar: string}|null
     */
    public static function called(?string $treatment): ?array
    {
        return match ($treatment) {
            self::ZERO_RATED => ['en' => 'Taxed at nought', 'ar' => 'خاضع بنسبة صفر'],
            self::EXEMPT => ['en' => 'Exempt', 'ar' => 'معفى'],
            self::OUTSIDE_SCOPE => ['en' => 'Outside the tax', 'ar' => 'خارج نطاق الضريبة'],
            self::REDUCED => ['en' => 'Taxed at a lower rate', 'ar' => 'خاضع بنسبة مخفّضة'],
            default => null,
        };
    }

    /**
     * @param  string|null  $treatment  null where the rule does not say what becomes of the sale
     * @param  string|null  $rate  the percentage left on the sale, or null where a rule that relieves
     *                             a part does not say which
     * @param  bool  $leavesARate  whether the sale is still taxed, at that percentage
     */
    private function __construct(
        public string $key,
        public int $versionId,
        public string $packVersion,
        public string $title,
        public string $titleAr,
        public string $scope,
        public ?string $treatment,
        public ?string $rate,
        public bool $leavesARate,
        public mixed $expression,
        /** @var array<string, mixed> */
        public array $inputs,
    ) {}

    /** The relief this rule gives on a sale, or null where it is an exemption from something else. */
    public static function of(LegalRule $rule, LegalRuleVersion $version): ?self
    {
        $outcome = (array) $version->outcome;
        $inputs = is_array($version->inputs) ? $version->inputs : [];

        if ($rule->kind !== RuleOutcome::EXEMPTION || ! self::isAboutTheCharge($outcome, $inputs)) {
            return null;
        }

        $treatment = isset($outcome['treatment']) ? (string) $outcome['treatment'] : null;

        return new self(
            (string) $rule->key,
            (int) $version->id,
            (string) $version->packVersion?->version_label,
            (string) $rule->title,
            (string) $rule->title_ar,
            (string) ($outcome['scope'] ?? ''),
            $treatment,
            match (true) {
                isset($outcome['rate']) => (string) $outcome['rate'],
                $treatment === self::REDUCED, ($outcome['full'] ?? null) === false => null,
                default => '0',
            },
            in_array($treatment, [self::ZERO_RATED, self::REDUCED], true) || ($treatment === null && isset($outcome['rate'])),
            $version->expression,
            $inputs,
        );
    }

    /**
     * The reliefs from one tax that these governing rules give.
     *
     * @param  list<array{0: LegalRule, 1: LegalRuleVersion}>  $governing
     * @return list<self>
     */
    public static function among(array $governing): array
    {
        return array_values(array_filter(array_map(
            static fn (array $pair): ?self => self::of(...$pair),
            $governing,
        )));
    }

    /** @return callable(LegalRule, LegalRuleVersion): bool whether a rule relieves a sale from this tax */
    public static function from(string $tax): callable
    {
        return static fn (LegalRule $rule, LegalRuleVersion $version): bool => $rule->kind === RuleOutcome::EXEMPTION
            && TaxType::of((array) $version->outcome, (string) $rule->key) === $tax
            && self::isAboutTheCharge((array) $version->outcome, is_array($version->inputs) ? $version->inputs : []);
    }

    /**
     * Whether an exemption takes tax off a sale.
     *
     * An exemption from a duty is a rule of the same kind. One that names what it does to the sale,
     * or the rate it leaves, or that turns on something about the sale, is about the charge. One that
     * does none of the three is left to the duties, and never read as taking every sale out of tax.
     *
     * @param  array<string, mixed>  $outcome
     * @param  array<string, mixed>  $inputs
     */
    private static function isAboutTheCharge(array $outcome, array $inputs): bool
    {
        return isset($outcome['treatment'])
            || (isset($outcome['rate']) && ($outcome['unit'] ?? null) === 'percent')
            || SaleEvidence::readsASale($inputs);
    }

    /**
     * The relief as a working names it.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'rule_key' => $this->key,
            'rule_version_id' => $this->versionId,
            'pack_version' => $this->packVersion,
            'title' => $this->title,
            'title_ar' => $this->titleAr,
            'scope' => $this->scope,
            'treatment' => $this->treatment,
            'rate' => $this->rate,
        ];
    }

    /**
     * What is wrong with what an exemption says it does, or an empty list.
     *
     * @param  array<string, mixed>  $outcome
     * @return list<string>
     */
    public static function problemsWith(array $outcome): array
    {
        $treatment = $outcome['treatment'] ?? null;

        if (! is_string($treatment) || ! in_array($treatment, self::TREATMENTS, true)) {
            return [];
        }

        $problems = [];
        $rate = $outcome['rate'] ?? null;
        $readable = $rate !== null && RuleInputs::problemsWithValue(RuleInputs::DECIMAL, $rate, 'rate') === [];

        if ($treatment === self::REDUCED) {
            if ($rate === null) {
                $problems[] = 'a_reduced_rate_has_to_be_stated:exemption';
            }

            if (($outcome['full'] ?? null) === true) {
                $problems[] = 'a_reduced_rate_is_not_a_full_exemption:exemption';
            }
        } elseif ($readable && ! BigDecimal::of($rate)->isZero()) {
            $problems[] = 'this_treatment_leaves_no_rate:exemption';
        }

        if ($treatment !== self::REDUCED && ($outcome['full'] ?? null) === false) {
            $problems[] = 'this_treatment_takes_all_of_the_tax:exemption';
        }

        if ($rate !== null && ($outcome['unit'] ?? null) !== null && $outcome['unit'] !== 'percent') {
            $problems[] = 'what_is_left_is_a_percentage:exemption';
        }

        return $problems;
    }
}
