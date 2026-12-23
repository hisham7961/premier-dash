<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleName;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;
use App\Domain\Support\Figures;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\LegalTaxPlaceFigure;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/**
 * How much of a profit one place taxes, as an approved rule states it.
 *
 * Laws divide a profit in three ways, and this knows no fourth: the place taxes all of it, it taxes
 * what was earned there by the place's own accounts, or it taxes a share worked out from what the
 * business sold, paid, owned or employed there against the whole of the same. The figures are what a
 * person recorded for the place. None is read off the books, because what a law counts as a sale in a
 * state is the law's to say and not the address on an invoice.
 */
final readonly class ProfitDivision
{
    /** Nothing is divided: the place taxes the whole profit. */
    public const WHOLE = 'whole_profit';

    /** What was earned there, by the place's own accounts. */
    public const OWN_RESULT = 'own_result';

    /** A share, from how much of the sales, the wages, the property or the people is there. */
    public const SHARES = 'shares';

    /** @var list<string> */
    public const WAYS = [self::WHOLE, self::OWN_RESULT, self::SHARES];

    /** The profit in the books is divided, and each place makes its own adjustments to its part. */
    public const BEFORE_ADJUSTMENTS = 'before_adjustments';

    /** The adjustments are made to the whole profit, and what comes out is divided. */
    public const AFTER_ADJUSTMENTS = 'after_adjustments';

    /** @var list<string> */
    public const MOMENTS = [self::BEFORE_ADJUSTMENTS, self::AFTER_ADJUSTMENTS];

    /** @var array<string, string> the field that holds the weight of each thing a share can be of */
    public const WEIGHTS = [
        PlaceMeasure::SALES => 'sales_parts',
        PlaceMeasure::WAGES => 'wages_parts',
        PlaceMeasure::PROPERTY => 'property_parts',
        PlaceMeasure::PEOPLE => 'people_parts',
    ];

    /** A percentage in a sentence has this many places at most. The amount is worked out from the exact share. */
    private const PLACES = 4;

    /**
     * @param  array<string, int>  $weights  by what they are of, each above nought
     * @param  array{key: string, title: string, title_ar: string, version_id: int}  $rule
     * @param  array{en: string, ar: string}|null  $counts  what the text counts as each of them
     */
    private function __construct(
        public string $way,
        public array $weights,
        public ?string $moment,
        public array $rule,
        public ?array $counts,
    ) {}

    /**
     * @param  array<string, mixed>  $outcome  the fields of the rule, each already right by itself
     * @return list<string>
     */
    public static function problemsWith(array $outcome): array
    {
        $problems = [];
        $has = static fn (string $field): bool => ($outcome[$field] ?? null) !== null;
        $weights = array_filter(self::WEIGHTS, $has);
        $isByShares = ($outcome['divided_by'] ?? null) === self::SHARES;

        if (is_string($outcome['tax'] ?? null) && in_array($outcome['tax'], TaxType::ALL, true) && ! TaxType::bearsLosses($outcome['tax'])) {
            $problems[] = 'only_a_tax_on_a_profit_is_divided:profit_division';
        }

        if ($isByShares && array_filter($weights, static fn (string $field): bool => is_int($outcome[$field]) && $outcome[$field] > 0) === []) {
            $problems[] = 'a_share_needs_a_weight:profit_division';
        }

        if (! $isByShares && $weights !== []) {
            $problems[] = 'a_weight_is_for_a_share:profit_division';
        }

        // Dividing first and adjusting first come to different taxes, so neither is assumed.
        if ($isByShares !== $has('divided_when')) {
            $problems[] = ($isByShares ? 'a_share_needs_its_moment' : 'a_moment_is_for_a_share').':profit_division';
        }

        if ($has('what_counts') !== $has('what_counts_ar')) {
            $problems[] = 'needs_both_languages:what_counts';
        }

        return $problems;
    }

    /** What a version states, or null where its outcome is not one the registry would have accepted. */
    public static function statedBy(LegalRule $rule, LegalRuleVersion $version): ?self
    {
        $outcome = (array) $version->outcome;

        return RuleOutcome::problemsWith(RuleOutcome::PROFIT_DIVISION, $outcome) !== [] ? null : new self(
            $outcome['divided_by'],
            self::weightsIn($outcome),
            $outcome['divided_when'] ?? null,
            [
                'key' => (string) $rule->key, 'title' => (string) $rule->title,
                'title_ar' => (string) ($rule->title_ar ?? $rule->title), 'version_id' => (int) $version->id,
            ],
            isset($outcome['what_counts']) ? ['en' => $outcome['what_counts'], 'ar' => $outcome['what_counts_ar']] : null,
        );
    }

    /** By what they say: weights of 1 and 1 divide a profit as 2 and 2 do. */
    public function saysTheSameAs(self $other): bool
    {
        return $this->way === $other->way && $this->moment === $other->moment && $this->inLowestTerms() === $other->inLowestTerms();
    }

    /** Whether less than the whole profit may be taxed under it. */
    public function divides(): bool
    {
        return $this->way !== self::WHOLE;
    }

    /**
     * The same of a rule whose fields nobody has read yet.
     *
     * @param  array<string, mixed>  $outcome
     */
    public static function mayTaxLess(array $outcome): bool
    {
        return ($outcome['divided_by'] ?? null) !== self::WHOLE;
    }

    /** @return list<string> what somebody has to record for the place before its part is known */
    public function measures(): array
    {
        return match ($this->way) {
            self::OWN_RESULT => [PlaceMeasure::PROFIT],
            self::SHARES => array_keys($this->weights),
            default => [],
        };
    }

    /**
     * The part of a profit the place taxes, with how it came about, or why it is not known.
     *
     * The profit is multiplied first and divided once, so a third of it is rounded once and never
     * worked out from a third that was rounded already. A loss is divided as a profit is.
     *
     * @param  Metric  $profit  the whole, before or after the adjustments as the rule says
     * @param  array<string, LegalTaxPlaceFigure>  $recorded  by measure, those of this place and period
     * @return array{0: Metric, 1: ?string, 2: ?string}
     */
    public function partOf(Metric $profit, array $recorded, string $place, string $placeAr): array
    {
        [$named, $namedAr] = RuleName::of($this->rule);

        if ($this->way === self::WHOLE) {
            return [$profit, 'The approved rule '.$named.' taxes the whole profit here.', 'تُخضع القاعدة المعتمدة '.$namedAr.' الربح كله للضريبة هنا.'];
        }

        $missing = array_values(array_diff($this->measures(), array_keys($recorded)));

        if ($missing !== []) {
            [$what, $whatAr] = PlaceMeasure::several($missing);

            return [Metric::unavailable(
                Unavailable::NOBODY_RECORDED_IT,
                'The approved rule '.$named.' divides the profit, and nobody has recorded for '.$place.' in this period: '.$what.'. Nought has to be recorded too.',
                ['rule_version_id' => $this->rule['version_id'], 'measures' => $missing],
                'تُقسّم القاعدة المعتمدة '.$namedAr.' الربح، ولم يسجّل أحد ما يخص '.$placeAr.' في هذه الفترة: '.$whatAr.'. والصفر أيضاً يجب تسجيله.',
            ), null, null];
        }

        if ($this->way === self::OWN_RESULT) {
            $figure = $recorded[PlaceMeasure::PROFIT];

            return [
                Metric::estimated($figure->money(), 'What was earned there, as somebody recorded it.', self::madeOf([$figure]), 'ما تحقّق هناك كما سجّله أحد المستخدمين.'),
                'By the approved rule '.$named.' the tax here is on what was earned here and nothing else. It was recorded with this basis: '.$figure->basis,
                'وفق القاعدة المعتمدة '.$namedAr.' تُفرض الضريبة هنا على ما تحقّق هنا دون غيره. وسُجّل بهذا الأساس: '.$figure->basis,
            ];
        }

        return $this->share($profit, $recorded);
    }

    /**
     * What the rule says, for whoever records the figures it asks for.
     *
     * @return array{en: string, ar: string}
     */
    public function inWords(): array
    {
        return self::saying($this->way, $this->weights, $this->moment);
    }

    /**
     * The same of a wording that is only proposed, or nothing where it is not one that could be approved.
     *
     * @param  array<string, mixed>  $outcome
     * @return array{en: string, ar: string}
     */
    public static function said(array $outcome): array
    {
        return RuleOutcome::problemsWith(RuleOutcome::PROFIT_DIVISION, $outcome) !== [] ? ['en' => '', 'ar' => '']
            : self::saying($outcome['divided_by'], self::weightsIn($outcome), $outcome['divided_when'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $outcome
     * @return array<string, int> by what they are of, each above nought
     */
    private static function weightsIn(array $outcome): array
    {
        return array_filter(array_map(static fn (string $field): int => (int) ($outcome[$field] ?? 0), self::WEIGHTS));
    }

    /**
     * @param  array<string, int>  $weights
     * @return array{en: string, ar: string}
     */
    private static function saying(string $way, array $weights, ?string $moment): array
    {
        $parts = array_sum($weights);
        $in = static fn (string $language): string => (string) __('legal_tax_places.says.'.($way === self::SHARES ? $moment : $way), [
            'measures' => implode($language === 'ar' ? '، ' : ', ', array_map(
                static fn (string $measure, int $weight): string => (string) __('legal_tax_places.says.'.($weight === $parts ? 'alone' : 'weighed'), [
                    'measure' => PlaceMeasure::named($measure)[$language === 'ar' ? 1 : 0], 'weight' => $weight, 'parts' => $parts,
                ], $language),
                array_keys($weights), $weights,
            )),
        ], $language);

        return ['en' => $in('en'), 'ar' => $in('ar')];
    }

    /**
     * @param  array<string, LegalTaxPlaceFigure>  $recorded
     * @return array{0: Metric, 1: ?string, 2: ?string}
     */
    private function share(Metric $profit, array $recorded): array
    {
        $whole = $profit->money()?->rounded();

        if ($whole === null) {
            return [$profit, null, null];
        }

        $share = BigRational::zero();
        $parts = array_sum($this->weights);

        foreach ($this->weights as $measure => $weight) {
            $everywhere = BigDecimal::of((string) $recorded[$measure]->everywhere);

            if ($everywhere->isZero()) {
                return [$this->thereWereNone($measure), null, null];
            }

            $share = $share->plus(
                BigDecimal::of((string) $recorded[$measure]->here)->multipliedBy($weight)->toBigRational()->dividedBy($everywhere->multipliedBy($parts)),
            );
        }

        $part = $whole->amount->toBigRational()->multipliedBy($share)->toScale(CurrencyPrecision::for($whole->currency), RoundingMode::HalfUp);

        return [
            Metric::estimated(Money::of((string) $part, $whole->currency), 'The share of the profit an approved rule gives this place.', self::madeOf(array_intersect_key($recorded, $this->weights)), 'حصة هذا المكان من الربح وفق قاعدة معتمدة.'),
            ...$this->saidOfAShare($share, $recorded),
        ];
    }

    /**
     * The share with everything it is made of, so that somebody can work it out again on paper.
     *
     * @param  array<string, LegalTaxPlaceFigure>  $recorded
     * @return array{0: string, 1: string}
     */
    private function saidOfAShare(BigRational $share, array $recorded): array
    {
        [$named, $namedAr] = RuleName::of($this->rule);
        $exact = $share->multipliedBy(100);
        $percent = $exact->toScale(self::PLACES, RoundingMode::HalfUp);
        [$about, $aboutAr] = $percent->isEqualTo($exact) ? ['', ''] : ['about ', 'نحو '];
        $said = Figures::inline(Figures::group((string) $percent->strippedOfTrailingZeros()).'%');
        $parts = array_sum($this->weights);
        $made = $madeAr = [];

        foreach ($this->weights as $measure => $weight) {
            [$name, $nameAr] = PlaceMeasure::named($measure);
            [$here, $everywhere] = $recorded[$measure]->inFigures();
            $made[] = $name.' '.$here.' of '.$everywhere.($weight === $parts ? '' : ', with a weight of '.$weight.' in '.$parts);
            $madeAr[] = $nameAr.' '.$here.' من '.$everywhere.($weight === $parts ? '' : '، ووزنها '.$weight.' من '.$parts);
        }

        return [
            'By the approved rule '.$named.', '.$about.$said.' of the profit is taxed here: '.implode('; ', $made).'.',
            'وفق القاعدة المعتمدة '.$namedAr.' يخضع للضريبة هنا '.$aboutAr.$said.' من الربح: '.implode('؛ ', $madeAr).'.',
        ];
    }

    /**
     * Which records a part was worked out from, by number, so that a working that is kept still leads to them.
     *
     * @param  array<array-key, LegalTaxPlaceFigure>  $recorded
     * @return array{tax_place_figures: list<int>}
     */
    private static function madeOf(array $recorded): array
    {
        return ['tax_place_figures' => array_values(array_map(static fn (LegalTaxPlaceFigure $row): int => (int) $row->id, $recorded))];
    }

    private function thereWereNone(string $measure): Metric
    {
        [$name, $nameAr] = PlaceMeasure::named($measure);
        [$named, $namedAr] = RuleName::of($this->rule);

        return Metric::unavailable(
            Unavailable::RULES_DO_NOT_SETTLE_IT,
            'The approved rule '.$named.' divides the profit by this: '.$name.'. Nought is recorded for all places together, and the rule does not say what becomes of that part.',
            ['rule_version_id' => $this->rule['version_id']],
            'تُقسّم القاعدة المعتمدة '.$namedAr.' الربح بحسب هذا: '.$nameAr.'. والمسجَّل لجميع الأماكن معاً صفر، ولا تبيّن القاعدة مصير ذلك الجزء.',
        );
    }

    /** @return array<string, int> */
    private function inLowestTerms(): array
    {
        $common = 0;

        foreach ($this->weights as $weight) {
            for ($of = $weight; $of !== 0;) {
                [$common, $of] = [$of, $common % $of];
            }
        }

        $weights = array_map(static fn (int $weight): int => intdiv($weight, max($common, 1)), $this->weights);
        ksort($weights);

        return $weights;
    }
}
