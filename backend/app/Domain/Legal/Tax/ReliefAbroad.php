<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Access\Book;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\CrossBorder\Withholding;
use App\Domain\Legal\Rules\RuleName;
use App\Domain\Money\Money;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalTaxPlaceFigure;
use App\Models\TaxTreaty;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What was earned in other countries, as one place that taxes the profit treats it.
 *
 * The books hold one profit for the whole business, so what a branch abroad earned is in it. An
 * approved rule of the place leaves it out or gives a credit for the tax paid on it, and what was
 * earned there is what a person recorded. Where the law, a treaty or a figure is missing, the line
 * says which, and the taxable profit is then not known.
 */
final readonly class ReliefAbroad
{
    /** What a line about one country is called in the working, before the country's code. */
    public const LINE = 'relief:';

    /**
     * @param  array<int, Jurisdiction>  $countries  each other country something here is about
     * @param  list<int>  $present  those the entity is in, where a profit can be earned that nobody recorded
     * @param  array<int, LegalTaxPlaceFigure>  $earned  what somebody recorded as earned there, by country
     */
    private function __construct(
        public Jurisdiction $place,
        public DoubleTaxRelief|Metric|null $exemption,
        public DoubleTaxRelief|Metric|null $credit,
        private ProfitDivision|Metric|null $division,
        public array $countries,
        public array $present,
        public array $earned,
        private string $periodEnd,
        /** Whether nothing says yet how much of the profit is taxed here at all. */
        private bool $isUndivided,
    ) {}

    /**
     * @param  ProfitDivision|Metric|null  $division  what says how much of the profit is taxed here at all
     * @param  Collection<int, LegalTaxPlaceFigure>|null  $recorded  what is on record for the period, where it was read already
     */
    public static function of(LegalEntity $entity, Jurisdiction $place, Book $book, string $from, string $to, ProfitDivision|Metric|null $division, ProfitTaxPlaces $places, ?Collection $recorded = null, ReliefInForce $rules = new ReliefInForce): self
    {
        $isAnother = static fn (Jurisdiction $one): bool => $one->level === 'country' && $one->country_code !== $place->country_code;
        $present = array_filter($places->concerned(), $isAnother);
        $earned = ($recorded ?? PlaceFigures::standing($entity, $book, $from, $to))
            ->filter(static fn (LegalTaxPlaceFigure $row): bool => $row->measure === PlaceMeasure::PROFIT && $isAnother($row->jurisdiction))
            ->keyBy('jurisdiction_id')->all();
        $countries = [];

        foreach ([...$present, ...array_map(static fn (LegalTaxPlaceFigure $row): Jurisdiction => $row->jurisdiction, array_values($earned))] as $country) {
            $countries[(int) $country->id] = $country;
        }

        uasort($countries, static fn (Jurisdiction $one, Jurisdiction $other): int => $one->code <=> $other->code);

        return new self(
            $place,
            $rules->for($entity, $place, DoubleTaxRelief::EXEMPTION, $from, $to),
            $rules->for($entity, $place, DoubleTaxRelief::CREDIT, $from, $to),
            $division,
            $countries,
            array_map(static fn (Jurisdiction $one): int => (int) $one->id, array_values($present)),
            $earned,
            $to,
            $division instanceof Metric || ($division === null && ($places->isAbroad($place) || $places->besides($place) !== [])),
        );
    }

    /** Whether the profit taxed here is what was earned here alone, so that nothing from abroad is in it. */
    public function leavesNothingFromAbroad(): bool
    {
        return $this->division instanceof ProfitDivision && $this->division->way === ProfitDivision::OWN_RESULT;
    }

    /** What becomes of the tax paid in other countries, once the tax here is known. */
    public function against(Metric $charge, Metric $chargedOn, Metric $taxable): CreditsAbroad
    {
        return new CreditsAbroad($this, $charge, $chargedOn, $taxable);
    }

    /**
     * What was earned in each other country, as a part of the adjustments made here.
     *
     * One that is left out is taken off the profit. One that stays in is a memo that says so, because a
     * reader has to be told that tax paid there does nothing here unless a credit is on the register.
     *
     * @return list<TaxComputationLine>
     */
    public function lines(): array
    {
        // Where nothing says how much of the profit is taxed here, that is the first thing to settle.
        if ($this->isUndivided || $this->leavesNothingFromAbroad()) {
            return [];
        }

        return array_values(array_filter(array_map($this->line(...), $this->countries)));
    }

    /**
     * What a treaty in force on the last day says of the way a profit from this country is relieved.
     *
     * @return array{0: list<string>, 1: string, 2: string} the methods it names, and the treaty with its article in both languages
     */
    public function treatyWith(Jurisdiction $country): array
    {
        $methods = $named = $namedAr = [];

        /** @var TaxTreaty $treaty */
        foreach (Withholding::treatiesBetween((string) $this->place->country_code, (string) $country->country_code) as $treaty) {
            foreach ($treaty->versions()->governingOn(CarbonImmutable::parse($this->periodEnd))->whereNotNull('relief_method')->orderBy('id')->get() as $version) {
                [$name, $nameAr] = RuleName::of(['title' => $treaty->title, 'title_ar' => $treaty->title_ar]);
                $methods[] = (string) $version->relief_method;
                $named[] = $name.($version->relief_article === null ? '' : ' ('.$version->relief_article.')');
                $namedAr[] = $nameAr.($version->relief_article === null ? '' : ' ('.$version->relief_article.')');
            }
        }

        return [array_values(array_unique($methods)), implode(', ', $named), implode('، ', $namedAr)];
    }

    /** Whether a treaty with this country leaves the question open, for this rule or for want of one. */
    public function isOpenBesideATreaty(Jurisdiction $country, ?DoubleTaxRelief $rule, string $method): bool
    {
        [$methods] = $this->treatyWith($country);

        return array_filter($methods, static fn (string $named): bool => $rule === null ? $named !== $method : ! $rule->standsBeside($named)) !== [];
    }

    private function line(Jurisdiction $country): ?TaxComputationLine
    {
        $recorded = $this->earned[(int) $country->id] ?? null;
        [$name, $nameAr] = self::named($country);

        if ($this->exemption === null) {
            // A treaty that leaves the profit out is known to say so, and taxing it in full would be a figure against it.
            return $this->isOpenBesideATreaty($country, $this->credit instanceof DoubleTaxRelief ? $this->credit : null, DoubleTaxRelief::CREDIT)
                ? $this->open($country, null, $this->byTheTreaty($country, $this->credit instanceof DoubleTaxRelief ? $this->credit : null))
                : $this->staysIn($country, $recorded);
        }

        if ($this->exemption instanceof Metric) {
            return $this->open($country, null, $this->exemption);
        }

        $rule = $this->exemption;
        [$named, $namedAr] = RuleName::of($rule->rule);

        if ($this->isOpenBesideATreaty($country, $rule, DoubleTaxRelief::EXEMPTION)) {
            return $this->open($country, $rule, $this->byTheTreaty($country, $rule));
        }

        if ($this->division?->way === ProfitDivision::SHARES) {
            return $this->open($country, $rule, Metric::missing(
                Unavailable::RULES_DO_NOT_SETTLE_IT,
                'The approved rule '.$named.' leaves out what was earned in another country, and another one taxes a share of the profit here. No approved rule says which comes first.',
                'تستبعد القاعدة المعتمدة '.$namedAr.' ما تحقّق في دولة أخرى، وتُخضع قاعدة أخرى حصة من الربح للضريبة هنا. ولا توجد قاعدة معتمدة تبيّن أيهما أولاً.',
            ));
        }

        if ($recorded === null) {
            return $this->open($country, $rule, Metric::missing(
                Unavailable::NOBODY_RECORDED_IT,
                'The approved rule '.$named.' leaves out what was earned in '.$name.', and nobody has recorded how much that was in this period. Nought has to be recorded too.',
                'تستبعد القاعدة المعتمدة '.$namedAr.' ما تحقّق في '.$nameAr.'، ولم يسجّل أحد كم كان في هذه الفترة. والصفر أيضاً يجب تسجيله.',
            ));
        }

        $isALoss = $recorded->money()->amount->isNegative();

        return match (true) {
            $isALoss && $rule->lossesToo === null => $this->open($country, $rule, Metric::missing(
                Unavailable::RULES_DO_NOT_SETTLE_IT,
                'A loss is recorded for '.$name.'. The approved rule '.$named.' leaves out a profit earned there and does not say whether a loss is left out as well.',
                'المسجَّل في '.$nameAr.' خسارة. وتستبعد القاعدة المعتمدة '.$namedAr.' الربح الذي يتحقق هناك، ولا تبيّن هل تُستبعد الخسارة كذلك.',
            ), Metric::ok($recorded->money())),
            $isALoss && $rule->lossesToo === false => $this->memo($country, $recorded, [
                'A loss made there still counts here, by the approved rule '.$named.', so nothing is left out.',
                'تبقى الخسارة التي تحقّقت هناك محتسبة هنا وفق القاعدة المعتمدة '.$namedAr.'، فلا يُستبعد شيء.',
            ], $rule),
            default => $this->leftOut($country, $recorded, $rule),
        };
    }

    private function leftOut(Jurisdiction $country, LegalTaxPlaceFigure $recorded, DoubleTaxRelief $rule): TaxComputationLine
    {
        [$name, $nameAr] = self::named($country);
        $there = $recorded->money();
        $percent = (string) $rule->leftOut?->strippedOfTrailingZeros();
        $on = $recorded->period_to->toDateString();
        $working = TaxWorking::of(
            [['amount' => $there->toDecimalString(), 'code' => $there->currency, 'date' => $on, 'company_id' => $recorded->book()->companyId]],
            ['kind' => 'tax_place_figures', 'count' => 1, 'ids' => [(int) $recorded->id]],
            TaxCurrency::ofTheBooks($there->currency, $on), RateTerms::of([], TaxType::CORPORATE_INCOME), $percent,
            ['rule_key' => $rule->rule['key'], 'rule_version_id' => $rule->rule['version_id'], 'title' => $rule->rule['title'], 'title_ar' => $rule->rule['title_ar']],
        );

        if ($working instanceof Metric) {
            return $this->open($country, $rule, $working, Metric::ok($there));
        }

        [$how, $howAr] = $working->inWords();

        return new TaxComputationLine(
            self::LINE.$country->code, TaxComputationLine::LINE, 'Earned in '.$name.' and left out', 'ما تحقّق في '.$nameAr.' ويُستبعد',
            Metric::estimated($working->tax->negated(), 'Left out of the profit taxed here.', [], 'مستبعد من الربح الخاضع للضريبة هنا.'),
            Metric::ok($there), $percent, $rule->rule['key'], $rule->rule['version_id'],
            $how.' '.$recorded->basis, $howAr.' '.$recorded->basis, working: $working, isTakenOff: true,
        );
    }

    /** What was earned there and is taxed here with the rest. A country nobody recorded anything for has no line. */
    private function staysIn(Jurisdiction $country, ?LegalTaxPlaceFigure $recorded): ?TaxComputationLine
    {
        // A state repeats nothing its country has already been told.
        if ($recorded === null || $this->place->level !== 'country') {
            return null;
        }

        if ($this->credit instanceof DoubleTaxRelief) {
            [$named, $namedAr] = RuleName::of($this->credit->rule);

            return $this->memo($country, $recorded, [
                'It is part of the profit above, so it counts here too. By the approved rule '.$named.' the tax paid there comes off below, once it is on the register of credits.',
                'هو جزء من الربح أعلاه فيُحتسب هنا أيضاً. ووفق القاعدة المعتمدة '.$namedAr.' تُخصم الضريبة المدفوعة هناك أدناه متى كانت في سجل الائتمانات.',
            ]);
        }

        if ($this->credit instanceof Metric) {
            return $this->memo($country, $recorded, [
                'It is part of the profit above, so it counts here too. '.$this->credit->detail,
                'هو جزء من الربح أعلاه فيُحتسب هنا أيضاً. '.$this->credit->detailAr,
            ]);
        }

        return $this->memo($country, $recorded, [
            'It is part of the profit above, so it counts here in full. No approved rule of this place says what becomes of a profit another country has taxed as well.',
            'هو جزء من الربح أعلاه فيُحتسب هنا كاملاً. ولا توجد قاعدة معتمدة في هذا المكان تبيّن حكم ربح خضع للضريبة في دولة أخرى أيضاً.',
        ]);
    }

    /** @param  array{0: string, 1: string}  $how */
    private function memo(Jurisdiction $country, LegalTaxPlaceFigure $recorded, array $how, ?DoubleTaxRelief $rule = null): TaxComputationLine
    {
        [$name, $nameAr] = self::named($country);

        return new TaxComputationLine(
            self::LINE.$country->code, TaxComputationLine::MEMO, 'Earned in '.$name, 'ما تحقّق في '.$nameAr,
            Metric::estimated($recorded->money(), 'As somebody recorded it.', ['tax_place_figures' => [(int) $recorded->id]], 'كما سجّله أحد المستخدمين.'),
            null, null, $rule?->rule['key'], $rule?->rule['version_id'], $how[0].' '.$recorded->basis, $how[1].' '.$recorded->basis,
        );
    }

    private function open(Jurisdiction $country, ?DoubleTaxRelief $rule, Metric $why, ?Metric $base = null): TaxComputationLine
    {
        [$name, $nameAr] = self::named($country);

        return new TaxComputationLine(
            self::LINE.$country->code, TaxComputationLine::LINE, 'Earned in '.$name.' and left out', 'ما تحقّق في '.$nameAr.' ويُستبعد',
            $why, $base, null, $rule?->rule['key'], $rule?->rule['version_id'],
        );
    }

    /** What stands where a treaty names one way and the approved rule another, or there is no rule at all. */
    public function byTheTreaty(Jurisdiction $country, ?DoubleTaxRelief $rule): Metric
    {
        [, $treaty, $treatyAr] = $this->treatyWith($country);

        if ($rule === null) {
            return Metric::missing(
                Unavailable::RULES_DO_NOT_SETTLE_IT,
                'The treaty '.$treaty.' leaves a profit earned there out of the tax here, and no approved rule of this place says how that is worked out.',
                'تستبعد المعاهدة '.$treatyAr.' الربح الذي يتحقق هناك من الضريبة هنا، ولا توجد قاعدة معتمدة في هذا المكان تبيّن كيف يُحتسب ذلك.',
            );
        }

        [$named, $namedAr] = RuleName::of($rule->rule);

        return Metric::missing(
            Unavailable::RULES_DO_NOT_SETTLE_IT,
            'The approved rule '.$named.' relieves a profit taxed in both countries one way and the treaty '.$treaty.' names the other. The rule does not say that it applies in spite of a treaty.',
            'ترفع القاعدة المعتمدة '.$namedAr.' الازدواج عن ربح خضع للضريبة في الدولتين بطريقة، وتنص المعاهدة '.$treatyAr.' على الأخرى. ولا تبيّن القاعدة أنها تسري رغم وجود معاهدة.',
        );
    }

    /** What was recorded as earned there, where anybody did. */
    public function earnedIn(Jurisdiction $country): ?Money
    {
        return ($this->earned[(int) $country->id] ?? null)?->money();
    }

    /** @return array{0: string, 1: string} */
    public static function named(Jurisdiction $country): array
    {
        return [(string) $country->name, (string) ($country->name_ar ?? $country->name)];
    }
}
