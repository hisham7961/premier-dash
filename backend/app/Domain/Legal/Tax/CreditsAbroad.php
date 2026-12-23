<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Rules\RuleName;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;
use App\Domain\Support\Figures;
use App\Models\Jurisdiction;
use App\Models\LegalTaxCredit;
use Brick\Math\RoundingMode;

/**
 * How much of the tax paid in other countries comes off the tax on a profit here.
 *
 * A credit that names the country it was paid in is held against the approved rule for it. The rule may
 * state a limit, which is the tax here times the income from there over the taxable profit: multiplied
 * first and divided once. Where no rule speaks of it, a credit counts as it was approved on the
 * register, and the line says that no limit was looked at because none is known.
 */
final readonly class CreditsAbroad
{
    /** What the line of a limit is called in the working, before the country's code where it is of one. */
    public const LINE = 'credit_limit';

    public const NOT_IN_THE_PROFIT = 'not_in_the_profit_taxed_here';

    public const PROFIT_IS_LEFT_OUT = 'profit_is_left_out';

    public const NOT_SETTLED = 'relief_not_settled';

    public const INCOME_NOT_RECORDED = 'income_not_recorded';

    public const PROFIT_NOT_RECORDED = 'profit_there_not_recorded';

    /**
     * @param  Metric  $charge  the tax here, before any credit
     * @param  Metric  $chargedOn  the taxable profit in the currency of the tax
     * @param  Metric  $taxable  the taxable profit in the currency of the books
     */
    public function __construct(
        private ReliefAbroad $relief,
        private Metric $charge,
        private Metric $chargedOn,
        private Metric $taxable,
    ) {}

    /**
     * Why a credit for tax paid in another country takes nothing off here. Empty where it counts, up to
     * the limit, and for a credit that names no country.
     *
     * @param  iterable<LegalTaxCredit>  $besides  every credit of the period, this one with them
     * @return list<array{code: string, reason: string, reason_ar: string}>
     */
    public function whyNot(LegalTaxCredit $credit, iterable $besides): array
    {
        $country = $credit->taxedIn;

        if (! $country instanceof Jurisdiction) {
            return [];
        }

        return array_values(array_filter([
            $credit->taxed_on === LegalTaxCredit::ON_BRANCH_PROFIT ? $this->whyNotOfABranch($country) : null,
            $this->relief->credit instanceof Metric ? self::openBy($this->relief->credit) : null,
            $this->relief->credit instanceof DoubleTaxRelief ? $this->whyNotMeasured($credit, $this->relief->credit, $besides) : null,
        ]));
    }

    /**
     * What is said of one that counts, where there is something to say.
     *
     * @return array{en: string, ar: string}|null
     */
    public function remarkOn(LegalTaxCredit $credit): ?array
    {
        if ($credit->taxed_in_id === null) {
            return null;
        }

        if ($this->relief->credit instanceof DoubleTaxRelief) {
            return ! $this->relief->credit->isLimited ? null : [
                'en' => 'It counts up to the limit named below.',
                'ar' => 'يُحتسب بما لا يتجاوز الحد المذكور أدناه.',
            ];
        }

        return [
            'en' => 'It counts as it was approved on the register. No approved rule of this place says whether tax paid in another country has a limit here.',
            'ar' => 'يُحتسب كما اعتُمد في السجل. ولا توجد قاعدة معتمدة في هذا المكان تبيّن هل للضريبة المدفوعة في دولة أخرى حدّ هنا.',
        ];
    }

    /**
     * What counts of the credits nothing keeps out, once the limits are looked at.
     *
     * @param  iterable<LegalTaxCredit>  $credits
     * @return array{0: list<Money>, 1: list<array<string, mixed>>} the amounts, and each limit with what it was worked out from
     */
    public function within(iterable $credits): array
    {
        $rule = $this->relief->credit;
        $charge = $this->charge->money()?->rounded();
        $counted = $limits = $groups = [];

        foreach ($credits as $credit) {
            if ($charge !== null && $rule instanceof DoubleTaxRelief && $rule->isLimited && $credit->taxed_in_id !== null) {
                $groups[$rule->reach === DoubleTaxRelief::EACH_COUNTRY ? (int) $credit->taxed_in_id : 0][] = $credit;
            } else {
                $counted[] = $credit->money()->rounded();
            }
        }

        foreach ($groups as $of => $those) {
            $limit = $this->limit($rule, $charge, $those, $of === 0 ? null : $those[0]->taxedIn);
            $limits[] = $limit;
            $counted[] = $limit['counted']->money();
        }

        return [$counted, $limits];
    }

    /** @return array{code: string, reason: string, reason_ar: string}|null */
    private function whyNotOfABranch(Jurisdiction $country): ?array
    {
        [$name, $nameAr] = ReliefAbroad::named($country);

        if ($this->relief->leavesNothingFromAbroad()) {
            return self::because(
                self::NOT_IN_THE_PROFIT,
                'Only what was earned here is taxed here, so the tax on a profit earned in '.$name.' takes nothing off.',
                'لا يخضع للضريبة هنا إلا ما تحقّق هنا، فلا تُخصم الضريبة على ربح تحقّق في '.$nameAr.'.',
            );
        }

        $exemption = $this->relief->exemption;

        if ($exemption instanceof Metric) {
            return self::openBy($exemption);
        }

        if ($exemption !== null) {
            [$named, $namedAr] = RuleName::of($exemption->rule);

            return $exemption->leavesOutAll() ? self::because(
                self::PROFIT_IS_LEFT_OUT,
                'The approved rule '.$named.' leaves out the profit earned in '.$name.', so the tax paid on it there takes nothing off here.',
                'تستبعد القاعدة المعتمدة '.$namedAr.' الربح الذي تحقّق في '.$nameAr.'، فلا تُخصم هنا الضريبة المدفوعة عليه هناك.',
            ) : self::because(
                self::NOT_SETTLED,
                'The approved rule '.$named.' leaves out a part of the profit earned in '.$name.', and no approved rule says how much of the tax paid there belongs to the rest.',
                'تستبعد القاعدة المعتمدة '.$namedAr.' جزءاً من الربح الذي تحقّق في '.$nameAr.'، ولا توجد قاعدة معتمدة تبيّن كم من الضريبة المدفوعة هناك يخص الباقي.',
            );
        }

        $credit = $this->relief->credit instanceof DoubleTaxRelief ? $this->relief->credit : null;

        return $this->relief->isOpenBesideATreaty($country, $credit, DoubleTaxRelief::CREDIT) ? self::openBy($this->relief->byTheTreaty($country, $credit)) : null;
    }

    /**
     * Whether what its limit is measured by is on record.
     *
     * A limit for all other countries together is of all of them, so what is missing for one of them
     * holds up the credits of every other.
     *
     * @param  iterable<LegalTaxCredit>  $besides
     * @return array{code: string, reason: string, reason_ar: string}|null
     */
    private function whyNotMeasured(LegalTaxCredit $credit, DoubleTaxRelief $rule, iterable $besides): ?array
    {
        if (! $rule->isLimited) {
            return null;
        }

        [$named, $namedAr] = RuleName::of($rule->rule);

        if ($rule->income === DoubleTaxRelief::BEFORE_COSTS) {
            return $credit->income_amount !== null ? null : self::because(
                self::INCOME_NOT_RECORDED,
                'The approved rule '.$named.' limits it by the income the tax was taken from, and that is not on this credit.',
                'تضع القاعدة المعتمدة '.$namedAr.' حداً له بحسب الدخل الذي أُخذت منه الضريبة، وهو غير مذكور في هذا الائتمان.',
            );
        }

        /** @var array<int, Jurisdiction> $asked */
        $asked = [(int) $credit->taxed_in_id => $credit->taxedIn];

        if ($rule->reach === DoubleTaxRelief::ALL_COUNTRIES) {
            foreach ($besides as $other) {
                if ($other->taxedIn instanceof Jurisdiction) {
                    $asked[(int) $other->taxed_in_id] = $other->taxedIn;
                }
            }

            $asked += array_intersect_key($this->relief->countries, array_flip($this->relief->present));
        }

        $missing = array_filter($asked, fn (Jurisdiction $one): bool => $this->relief->earnedIn($one) === null);

        if ($missing === []) {
            return null;
        }

        [$where, $whereAr] = [
            implode(', ', array_map(static fn (Jurisdiction $one): string => ReliefAbroad::named($one)[0], $missing)),
            implode('، ', array_map(static fn (Jurisdiction $one): string => ReliefAbroad::named($one)[1], $missing)),
        ];

        return self::because(
            self::PROFIT_NOT_RECORDED,
            'The approved rule '.$named.' limits it by what was earned after costs, and nobody has recorded that for this period in: '.$where.'.',
            'تضع القاعدة المعتمدة '.$namedAr.' حداً له بحسب ما تحقّق بعد التكاليف، ولم يسجّل أحد ذلك لهذه الفترة في: '.$whereAr.'.',
        );
    }

    /**
     * One limit, with everything it was worked out from.
     *
     * @param  non-empty-list<LegalTaxCredit>  $credits
     * @param  Jurisdiction|null  $country  whose limit it is, or null for all other countries together
     * @return array<string, mixed>
     */
    private function limit(DoubleTaxRelief $rule, Money $charge, array $credits, ?Jurisdiction $country): array
    {
        $claimed = self::added(array_map(static fn (LegalTaxCredit $one): Money => $one->money()->rounded(), $credits), $charge->currency);
        $isBefore = $rule->income === DoubleTaxRelief::BEFORE_COSTS;
        $whole = ($isBefore ? $this->chargedOn : $this->taxable)->money()?->rounded() ?? Money::zero($charge->currency);
        $income = self::added($isBefore
            ? array_map(static fn (LegalTaxCredit $one): Money => Money::of((string) $one->income_amount, (string) $one->currency_code)->rounded(), $credits)
            : ($country === null
                ? array_map(static fn ($row): Money => $row->money()->rounded(), array_values($this->relief->earned))
                : [$this->relief->earnedIn($country)?->rounded() ?? Money::zero($whole->currency)]),
            // A credit counts only in the currency of the tax. A year without a profit has no tax to say it, and the profit is then the books' own.
            $isBefore ? $charge->currency : $whole->currency);
        $limit = self::partOf($charge, $income, $whole);
        $counted = $claimed->compareTo($limit) > 0 ? $limit : $claimed;
        [$how, $howAr] = $this->saidOf($rule, $charge, $income, $whole, $limit, $isBefore);

        return [
            'key' => self::LINE.($country === null ? '' : ':'.$country->code),
            'country' => $country === null ? null : ['id' => (int) $country->id, 'name' => (string) $country->name, 'name_ar' => (string) ($country->name_ar ?? $country->name)],
            'income' => Metric::estimated($income, $isBefore ? 'As the credits name it.' : 'As somebody recorded it.', [], $isBefore ? 'كما تذكره الائتمانات.' : 'كما سجّله أحد المستخدمين.'),
            'claimed' => Metric::estimated($claimed, 'The tax paid there that is on the register.', [], 'الضريبة المدفوعة هناك المسجَّلة.'),
            'limit' => Metric::estimated($limit, 'The most an approved rule lets count.', [], 'أقصى ما تسمح قاعدة معتمدة باحتسابه.'),
            'counted' => Metric::estimated($counted, 'The smaller of the two.', [], 'الأقل من الاثنين.'),
            'how' => $how,
            'how_ar' => $howAr,
            'rule_key' => $rule->rule['key'],
            'rule_version_id' => $rule->rule['version_id'],
        ];
    }

    /** The tax here times the income from there over the whole profit, and never more than the tax itself. */
    private static function partOf(Money $charge, Money $income, Money $whole): Money
    {
        if (! $charge->isPositive() || ! $income->isPositive() || ! $whole->isPositive()) {
            return Money::zero($charge->currency);
        }

        if ($income->compareTo($whole) >= 0) {
            return $charge;
        }

        return Money::of((string) $charge->amount->multipliedBy($income->amount)->toBigRational()->dividedBy($whole->amount)
            ->toScale(CurrencyPrecision::for($charge->currency), RoundingMode::HalfUp), $charge->currency);
    }

    /** @return array{0: string, 1: string} */
    private function saidOf(DoubleTaxRelief $rule, Money $charge, Money $income, Money $whole, Money $limit, bool $isBefore): array
    {
        [$named, $namedAr] = RuleName::of($rule->rule);
        $figure = static fn (Money $money): string => (string) Figures::inline(Figures::money($money->amount, $money->currency));
        [$what, $whatAr] = $isBefore ? ['the income the tax there was taken from', 'الدخل الذي أُخذت منه الضريبة هناك'] : ['what was earned there after costs', 'ما تحقّق هناك بعد التكاليف'];

        return match (true) {
            ! $charge->isPositive() => ['There is no tax here for a credit to come off.', 'لا توجد ضريبة هنا ليُخصم منها.'],
            ! $income->isPositive() => [
                'By the approved rule '.$named.' no more counts than the tax here on '.$what.'. That is '.$figure($income).', so nothing counts.',
                'وفق القاعدة المعتمدة '.$namedAr.' لا يُحتسب أكثر من الضريبة هنا على '.$whatAr.'. وهو '.$figure($income).'، فلا يُحتسب شيء.',
            ],
            $limit->compareTo($charge) === 0 => [
                'By the approved rule '.$named.' no more counts than the tax here on '.$what.'. That is '.$figure($income).', no less than the whole taxable profit of '.$figure($whole).', so the limit is the whole tax here.',
                'وفق القاعدة المعتمدة '.$namedAr.' لا يُحتسب أكثر من الضريبة هنا على '.$whatAr.'. وهو '.$figure($income).'، ولا يقل عن الربح الخاضع للضريبة كله وقدره '.$figure($whole).'، فالحد هو الضريبة هنا كلها.',
            ],
            default => [
                'By the approved rule '.$named.' no more counts than the tax here on '.$what.': '.$figure($charge).' of tax, times '.$figure($income).', over the taxable profit of '.$figure($whole).'.',
                'وفق القاعدة المعتمدة '.$namedAr.' لا يُحتسب أكثر من الضريبة هنا على '.$whatAr.': ضريبة قدرها '.$figure($charge).' مضروبة في '.$figure($income).' مقسومة على الربح الخاضع للضريبة وقدره '.$figure($whole).'.',
            ],
        };
    }

    /** @param  list<Money>  $amounts */
    private static function added(array $amounts, string $currency): Money
    {
        return array_reduce($amounts, static fn (Money $sum, Money $one): Money => $sum->plus($one), Money::zero($currency));
    }

    /** @return array{code: string, reason: string, reason_ar: string} */
    private static function because(string $code, string $en, string $ar): array
    {
        return ['code' => $code, 'reason' => $en, 'reason_ar' => $ar];
    }

    /** @return array{code: string, reason: string, reason_ar: string} */
    private static function openBy(Metric $doubt): array
    {
        return self::because(self::NOT_SETTLED, (string) $doubt->detail, (string) $doubt->detailAr);
    }
}
