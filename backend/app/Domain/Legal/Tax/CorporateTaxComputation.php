<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Access\Book;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Closing\ClosingScope;
use App\Domain\Legal\Closing\FiscalAnchor;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Exchange\PublishedRates;
use App\Domain\Legal\Rules\RatesForEntity;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleName;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Money\Money;
use App\Domain\Support\Figures;
use App\Domain\Support\PeriodName;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalTaxAdjustment;
use App\Models\LegalTaxPeriodResult;
use App\Models\LegalTaxPlaceFigure;
use Carbon\CarbonImmutable;

/**
 * From the profit in the books to the tax on it: each adjustment, the losses, the rate.
 *
 * The profit is handed in as the finance figures state it and is not worked out again here. Every
 * adjustment stands on a line of its own with the approved rule that makes it, and one with no
 * rule, or whose amount nobody knows, is unknown. The taxable profit and the tax are then unknown
 * too: a liability with a hole in it is not one.
 *
 * An approved rule nobody has recorded an amount for is on the list as well. That the law puts
 * fines back onto the profit is known; that there were none is something a person has to say.
 */
final class CorporateTaxComputation
{
    public const KIND = 'corporate_tax';

    public const ACCOUNTING_PROFIT = 'accounting_profit';

    /** The part of the profit one place taxes, where an approved rule divides it. */
    public const TAXED_HERE = 'profit_taxed_here';

    public const BEFORE_LOSSES = 'profit_before_losses';

    public const LOSSES = 'losses';

    public const TAXABLE_PROFIT = 'taxable_profit';

    public const CHARGE = 'tax_on_profit';

    public const CREDITS = 'credits_counted';

    public const DUE = 'corporate_tax_due';

    /** The figures of it that something else may name. */
    public const FIGURES = [self::ACCOUNTING_PROFIT, self::TAXED_HERE, self::TAXABLE_PROFIT, self::CHARGE, self::DUE];

    public function __construct(
        private readonly TaxAdjustments $adjustments,
        private readonly RulesInForce $rules = new RulesInForce,
        private readonly RatesForEntity $rates = new RatesForEntity,
        private readonly LossSchedule $losses = new LossSchedule,
        private readonly CreditLines $credits = new CreditLines,
        private readonly DivisionInForce $divisions = new DivisionInForce,
    ) {}

    /**
     * @param  Company|LegalEntity  $book  a company on Odoo, or the entity itself where its books are its own
     * @param  Metric  $profit  the period's net profit, as the finance figures or its own entries state it
     * @param  SupposedRelief|null  $supposing  a relief to be taken another way, to see what it is worth
     */
    public function of(Company|LegalEntity $book, LegalEntity $entity, string $from, string $to, Metric $profit, ?SupposedRelief $supposing = null): TaxComputation
    {
        $currency = (string) EntityBooks::currencyOf($book);

        if ($entity->jurisdiction_id === null) {
            return TaxComputation::refused(
                self::KIND, $from, $to, $currency, 'no_jurisdiction',
                'This legal entity names no country or place, so no rule applies to it.',
                'لا يحدّد هذا الكيان القانوني دولةً أو مكاناً، فلا تنطبق عليه قاعدة.',
            );
        }

        $places = ProfitTaxPlaces::of($entity, $to, $this->rates);

        if ($places->taxing === []) {
            return TaxComputation::refused(
                self::KIND, $from, $to, $currency, 'no_approved_rate',
                'No approved rule states a tax on profit for this place on the last day of this period.',
                'لا توجد قاعدة معتمدة تنصّ على ضريبة على الأرباح في هذا المكان في آخر يوم من هذه الفترة.',
            );
        }

        $lines = [];

        foreach ($places->taxing as $at => $place) {
            $inPlace = $this->inPlace(
                $book, $entity, $place, $from, $to, $currency, $profit, $places,
                $at === 0 ? array_values(array_diff($places->ids(), [(int) $place->id])) : null, $supposing,
            );
            $name = [(string) $place->name, (string) ($place->name_ar ?? $place->name)];

            // The first keeps the plain keys, so what asks for the tax on profit is given the
            // country's. A state's is asked for by its own code.
            $lines = [...$lines, ...array_map(
                static fn (TaxComputationLine $line): TaxComputationLine => $line->ofPlace($at === 0 ? '' : $place->code.':', ...$name), $inPlace,
            )];
        }

        return new TaxComputation(self::KIND, $from, $to, $currency, [...self::aboutThePeriod($book, $from, $to), ...$lines]);
    }

    /**
     * What one place's figure is called in the working: plain for the first, and by its code for any
     * other. Null where no rule taxes the profit there.
     */
    public static function keyIn(ProfitTaxPlaces $places, Jurisdiction $place, string $figure): ?string
    {
        $at = array_search((int) $place->id, $places->ids(), true);

        return $at === false ? null : ($at === 0 ? '' : $place->code.':').$figure;
    }

    /**
     * What becomes of the tax paid in other countries against one place's tax, read back off a working.
     *
     * The tax page lists the credits themselves beside the figures of the report, and both have to say the
     * same of each.
     */
    public function abroad(TaxComputation $worked, ProfitTaxPlaces $places, Jurisdiction $place, LegalEntity $entity, Company|LegalEntity $book): CreditsAbroad
    {
        $charge = (string) self::keyIn($places, $place, self::CHARGE);

        return ReliefAbroad::of(
            $entity, $place, Book::of($book), $worked->from, $worked->to, $this->divisions->for($entity, $place, $worked->from, $worked->to), $places,
        )->against($worked->figure($charge), $worked->base($charge), $worked->figure((string) self::keyIn($places, $place, self::TAXABLE_PROFIT)));
    }

    /**
     * One place's tax on the profit, by its own rules from the first line to the last.
     *
     * What somebody recorded for a place that taxes no profit still has to be shown, so the first
     * place lists it: `$elsewhere` names the places that list their own. The others pass null and list
     * nothing but what is theirs.
     *
     * @param  Metric  $profit  the whole of it, before anything says how much of it is taxed here
     * @param  list<int>|null  $elsewhere
     * @return list<TaxComputationLine>
     */
    private function inPlace(Company|LegalEntity $book, LegalEntity $entity, Jurisdiction $place, string $from, string $to, string $currency, Metric $profit, ProfitTaxPlaces $places, ?array $elsewhere, ?SupposedRelief $supposing): array
    {
        $jurisdiction = (int) $place->id;
        $recorded = PlaceFigures::standing($entity, Book::of($book), $from, $to);
        $division = $this->divisions->for($entity, $place, $from, $to);
        $relief = ReliefAbroad::of($entity, $place, Book::of($book), $from, $to, $division, $places, $recorded);
        [$opening, $counted, $before] = $this->beforeLosses(
            $division, $places->shareOf($profit, $place), $profit, $place, $currency,
            $recorded->where('jurisdiction_id', $jurisdiction)->keyBy('measure')->all(),
            [...$relief->lines(), ...$this->adjusting($entity, $book, $jurisdiction, $from, $to, $elsewhere)],
        );

        $setOff = $this->setOff($entity, $jurisdiction, $from, $to, $before);
        $taxable = TaxComputation::total(
            [new TaxComputationLine('before', TaxComputationLine::LINE, '', '', $before), $setOff], $currency,
            'The adjusted profit less the losses set against it.', 'الربح المعدَّل ناقص الخسائر المقابَلة به.',
        );

        [$bands, $charge] = $this->charge($entity, $jurisdiction, $from, $to, $currency, $taxable, $supposing);
        [$credits, $claimed] = $this->credits->against(
            $entity, TaxType::CORPORATE_INCOME, $from, $to, $charge->amount?->money()?->currency ?? $currency, $charge->amount ?? $taxable,
            $jurisdiction, $elsewhere, $relief->against($charge->amount ?? $taxable, $charge->base ?? $taxable, $taxable),
        );

        return [
            TaxComputationLine::heading('profit', 'From the profit in the books to the taxable profit', 'من الربح في الدفاتر إلى الربح الخاضع للضريبة'),
            ...$opening,
            new TaxComputationLine(
                self::BEFORE_LOSSES, TaxComputationLine::TOTAL, 'Profit before losses', 'الربح قبل الخسائر', $before,
                madeOf: TaxComputation::adding($counted),
            ),
            $setOff,
            new TaxComputationLine(
                self::TAXABLE_PROFIT, TaxComputationLine::TOTAL, 'Taxable profit', 'الربح الخاضع للضريبة', $taxable,
                madeOf: [self::BEFORE_LOSSES => 1, $setOff->key => 1],
            ),
            ...$this->onRecord($entity, $jurisdiction, $from, $to, $before),
            TaxComputationLine::heading('tax', 'Tax', 'الضريبة'),
            ...$bands,
            $charge,
            ...$credits,
            new TaxComputationLine(self::CREDITS, TaxComputationLine::TOTAL, 'Credits counted', 'الائتمانات المحتسبة', $claimed, how: $claimed->basis, howAr: $claimed->basisAr),
            $this->due($entity, $charge->amount ?? $taxable, $claimed),
        ];
    }

    /**
     * From the profit in the books to what this place taxes of it before losses.
     *
     * The adjustments stand where the law makes them: on the part of the profit that is taxed here, or
     * on the whole of it before it is divided. Where no approved rule divides the profit, the first
     * line is what {@see ProfitTaxPlaces::shareOf()} says of it, which is the whole or why nobody knows.
     *
     * @param  ProfitDivision|Metric|null  $rule  what divides it, a doubt about that, or null where no rule does
     * @param  Metric  $undivided  what stands in the first line without a rule
     * @param  array<string, LegalTaxPlaceFigure>  $recorded
     * @param  list<TaxComputationLine>  $adjusting
     * @return array{0: list<TaxComputationLine>, 1: list<TaxComputationLine>, 2: Metric} every line, those that count, and what they come to
     */
    private function beforeLosses(ProfitDivision|Metric|null $rule, Metric $undivided, Metric $whole, Jurisdiction $place, string $currency, array $recorded, array $adjusting): array
    {
        $named = [(string) $place->name, (string) ($place->name_ar ?? $place->name)];
        $isDivided = $rule instanceof ProfitDivision && $rule->divides();
        $isAdjustedFirst = $isDivided && $rule->moment === ProfitDivision::AFTER_ADJUSTMENTS;
        $said = ['As the profit and loss for the same period states it.', 'كما يرد في قائمة الدخل للفترة نفسها.'];

        if ($rule instanceof ProfitDivision && ! $isDivided) {
            [, $why, $whyAr] = $rule->partOf($whole, [], ...$named);
            $said = [$said[0].' '.$why, $said[1].' '.$whyAr];
        }

        $accounting = new TaxComputationLine(
            self::ACCOUNTING_PROFIT, $isDivided && ! $isAdjustedFirst ? TaxComputationLine::MEMO : TaxComputationLine::LINE, 'Net profit in the books', 'صافي الربح في الدفاتر',
            match (true) {
                $rule instanceof Metric => $rule,
                $rule === null => $undivided,
                default => $whole,
            },
            null, null, $isDivided ? null : ($rule->rule['key'] ?? null), $isDivided ? null : ($rule->rule['version_id'] ?? null), ...$said,
        );
        $adjusted = static fn (TaxComputationLine ...$lines): Metric => TaxComputation::total(
            $lines, $currency, 'The profit in the books with each adjustment above.', 'الربح في الدفاتر بعد كل تعديل أعلاه.',
        );

        if (! $isDivided) {
            return [[$accounting, ...$adjusting], [$accounting, ...$adjusting], $adjusted($accounting, ...$adjusting)];
        }

        $divided = $isAdjustedFirst ? $adjusted($accounting, ...$adjusting) : $whole;
        [$part, $how, $howAr] = $rule->partOf($divided, $recorded, ...$named);
        $here = new TaxComputationLine(
            self::TAXED_HERE, TaxComputationLine::LINE, 'Part of the profit taxed here', 'ما يخضع للضريبة هنا من الربح', $part, $divided,
            null, $rule->rule['key'], $rule->rule['version_id'], $how, $howAr,
        );

        if ($isAdjustedFirst) {
            return [[
                $accounting, ...$adjusting,
                new TaxComputationLine(
                    'profit_adjusted', TaxComputationLine::TOTAL, 'Profit with the adjustments, before it is divided', 'الربح بعد التعديلات وقبل تقسيمه', $divided,
                    madeOf: TaxComputation::adding([$accounting, ...$adjusting]),
                ),
                $here,
            ], [$here], TaxComputation::total([$here], $currency, 'The part of the adjusted profit that is taxed here.', 'ما يخضع للضريبة هنا من الربح المعدَّل.')];
        }

        return [[$accounting, $here, ...$adjusting], [$here, ...$adjusting], TaxComputation::total(
            [$here, ...$adjusting], $currency,
            'The part of the profit that is taxed here with each adjustment above.', 'ما يخضع للضريبة هنا من الربح بعد كل تعديل أعلاه.',
        )];
    }

    /**
     * @param  list<int>|null  $elsewhere
     * @return list<TaxComputationLine>
     */
    private function adjusting(LegalEntity $entity, Company|LegalEntity $book, int $jurisdiction, string $from, string $to, ?array $elsewhere): array
    {
        $recorded = $this->adjustments->standing($entity, Book::of($book), $from, $to)->filter(
            static fn (LegalTaxAdjustment $row): bool => (int) $row->jurisdiction_id === $jurisdiction
                || ($elsewhere !== null && ! in_array((int) $row->jurisdiction_id, $elsewhere, true)),
        );
        $lines = [];

        foreach (LegalTaxAdjustment::DIRECTIONS as $direction) {
            [$rules, $changed] = $this->sharesOver($entity, $jurisdiction, $from, $to, TaxAdjustments::basisOf($direction));
            $unanswered = $rules;

            foreach ($recorded->where('direction', $direction) as $row) {
                $lines[] = $this->adjustment($row, $rules[(string) $row->rule_key] ?? null, $changed[(string) $row->rule_key] ?? null);
                unset($unanswered[(string) $row->rule_key]);
            }

            foreach ($unanswered as $rule) {
                if ($rule['verdict'] === RuleEvaluator::NO) {
                    continue;
                }

                $lines[] = new TaxComputationLine(
                    'rule:'.$rule['key'], TaxComputationLine::LINE, $rule['title'], $rule['title_ar'],
                    match (true) {
                        $rule['verdict'] !== RuleEvaluator::YES => RatesForEntity::notSettled($rule),
                        isset($changed[$rule['key']]) => $changed[$rule['key']],
                        default => Metric::unavailable(
                            Unavailable::NOBODY_RECORDED_IT,
                            'An approved rule makes this adjustment and nobody has recorded what it applies to in this period. Nought has to be recorded too.', [],
                            'تنصّ قاعدة معتمدة على هذا التعديل ولم يسجّل أحد ما ينطبق عليه في هذه الفترة. والصفر أيضاً يجب تسجيله.',
                        ),
                    },
                    null, $rule['rate'], $rule['key'], $rule['version_id'],
                );
            }
        }

        return $lines;
    }

    /**
     * What the approved rules make of one kind of adjustment over a period, each as it last stood, and
     * why no share can be taken where it changed inside the period, began in it or ended in it.
     *
     * @return array{0: array<string, array<string, mixed>>, 1: array<string, Metric>} both by the key of the rule
     */
    private function sharesOver(LegalEntity $entity, int $jurisdiction, string $from, string $to, string $basis): array
    {
        $rules = [];
        $changed = [];
        $before = null;
        $says = static fn (?array $rule): ?array => $rule === null || $rule['verdict'] === RuleEvaluator::NO ? null : [$rule['verdict'], $rule['rate'], $rule['terms']];

        foreach ($this->rules->stretchesOf($jurisdiction, $from, $to, [RuleOutcome::RATE], RatesForEntity::about(TaxType::CORPORATE_INCOME, $basis)) as $stretch) {
            $now = array_column($this->rates->all($entity, $jurisdiction, $stretch['to'], TaxType::CORPORATE_INCOME, $basis), null, 'key');

            foreach ($before === null ? [] : array_unique([...array_keys($before), ...array_keys($now)]) as $key) {
                // Compared by value, so that 50 and 50.00 are one share.
                if ($says($before[$key] ?? null) != $says($now[$key] ?? null)) {
                    $changed[$key] = self::changedInside('The approved share of this adjustment', 'الحصة المعتمدة لهذا التعديل', $stretch['from']);
                }
            }

            $rules = [...array_filter($rules, static fn (array $rule): bool => $rule['verdict'] !== RuleEvaluator::NO), ...$now];
            $before = $now;
        }

        return [$rules, $changed];
    }

    /** @param  array{key: string, title: string, title_ar: string, version_id: int|null, rate: string|null, verdict: string, missing: list<string>, clash: bool}|null  $rule */
    private function adjustment(LegalTaxAdjustment $row, ?array $rule, ?Metric $changed): TaxComputationLine
    {
        $about = $row->money()?->rounded();
        $base = $about === null
            ? Metric::unavailable(Unavailable::NOBODY_RECORDED_IT)
            : Metric::ok($about);

        if ($rule === null || $changed !== null || $rule['verdict'] !== RuleEvaluator::YES || $rule['version_id'] === null || $about === null) {
            return new TaxComputationLine(
                'adjustment:'.$row->id, TaxComputationLine::LINE, (string) $row->name, (string) $row->name,
                match (true) {
                    $rule === null => self::withoutARule($row),
                    $rule['verdict'] !== RuleEvaluator::YES || $rule['version_id'] === null => RatesForEntity::notSettled($rule),
                    default => $changed ?? $base,
                },
                $base, $rule['rate'] ?? null, $row->rule_key, $rule['version_id'] ?? null,
            );
        }

        $working = TaxWorking::of(
            [['amount' => $about->toDecimalString(), 'code' => $about->currency, 'date' => $row->period_to->toDateString(), 'company_id' => $row->book()->companyId]],
            ['kind' => 'tax_adjustments', 'count' => 1, 'ids' => [(int) $row->id]],
            TaxCurrency::ofTheBooks($about->currency, $row->period_to->toDateString()),
            $rule['terms'], (string) $rule['rate'],
            ['rule_key' => $rule['key'], 'rule_version_id' => $rule['version_id'], 'pack_version' => (string) $rule['pack_version'], 'title' => $rule['title'], 'title_ar' => $rule['title_ar']],
        );

        if ($working instanceof Metric) {
            return new TaxComputationLine('adjustment:'.$row->id, TaxComputationLine::LINE, (string) $row->name, (string) $row->name, $working, $base, $rule['rate'], $row->rule_key, $rule['version_id']);
        }

        $added = $row->direction === LegalTaxAdjustment::ADDED_BACK;
        [$how, $howAr] = $working->inWords();

        return new TaxComputationLine(
            'adjustment:'.$row->id, TaxComputationLine::LINE, (string) $row->name, (string) $row->name,
            Metric::estimated(
                $added ? $working->tax : $working->tax->negated(),
                $added ? 'Put back onto the profit.' : 'Left out of the profit.', [],
                $added ? 'مضاف إلى الربح.' : 'مستبعد من الربح.',
            ),
            $base, $rule['rate'], $row->rule_key, $rule['version_id'],
            $how.' '.$row->basis, $howAr.' '.$row->basis, working: $working, isTakenOff: ! $added,
        );
    }

    private static function withoutARule(LegalTaxAdjustment $row): Metric
    {
        return $row->rule_key === null
            ? Metric::unavailable(
                Unavailable::NO_RATE_RULE_IN_FORCE,
                'No approved rule is named for this adjustment, so how much of it counts is not known.', [],
                'لم تُحدَّد قاعدة معتمدة لهذا التعديل، فلا يُعرف كم منه يُحتسب.',
            )
            : Metric::unavailable(
                Unavailable::NO_RATE_RULE_IN_FORCE,
                'The rule this was recorded under is not one that governs this period.', [],
                'القاعدة التي سُجِّل بموجبها هذا التعديل لا تحكم هذه الفترة.',
            );
    }

    /** Losses of earlier periods set against this one's profit. */
    private function setOff(LegalEntity $entity, int $jurisdiction, string $from, string $to, Metric $before): TaxComputationLine
    {
        $line = static fn (Metric $amount, ?Metric $base = null, ?array $rule = null, ?string $how = null, ?string $howAr = null): TaxComputationLine => new TaxComputationLine(
            self::LOSSES, TaxComputationLine::LINE, 'Losses of earlier periods', 'خسائر فترات سابقة',
            $amount, $base, null, $rule['rule_key'] ?? null, $rule['rule_version_id'] ?? null, $how, $howAr,
        );
        $result = $before->money()?->rounded();

        if ($result === null) {
            return $line($before);
        }

        $set = count(EntityBooks::verifiedCompanies($entity)) > 1
            ? Metric::unavailable(
                Unavailable::RULES_DO_NOT_SETTLE_IT,
                'This entity keeps more than one set of books, and nothing says which of them its earlier losses belong to.', [],
                'يمسك هذا الكيان أكثر من مجموعة دفاتر، ولا يبيّن شيء لأيها تعود خسائره السابقة.',
            )
            : $this->losses->setAgainst($entity, $jurisdiction, TaxType::CORPORATE_INCOME, $from, $to, $result);

        if ($set instanceof Metric) {
            return $line($set);
        }

        $opening = $set['opening']->rounded();
        $used = $set['utilised']->rounded();
        $begins = $set['begins'] !== null && $set['begins']['is_complete'] !== true
            ? [' '.$set['begins']['note'], ' '.$set['begins']['note_ar']] : ['', ''];

        return $line(
            Metric::estimated($used->negated(), 'From the recorded results of earlier periods and the approved relief.', [], 'من النتائج المسجَّلة للفترات السابقة والقاعدة المعتمدة لترحيل الخسائر.'),
            Metric::estimated($opening, 'Unused losses at the start of this period.', [], 'الخسائر غير المستخدمة عند بداية هذه الفترة.'),
            $set['rules'][0] ?? null,
            ($opening->isZero()
                ? 'No unused loss is carried into this period.'
                : Figures::money($opening->amount, $result->currency).' was carried in, and '.Figures::money($used->amount, $result->currency).' of it is used here.').$begins[0],
            ($opening->isZero()
                ? 'لا خسارة غير مستخدمة مرحَّلة إلى هذه الفترة.'
                : 'المرحَّل إلى هذه الفترة '.Figures::money($opening->amount, $result->currency).'، يُستخدم منه هنا '.Figures::money($used->amount, $result->currency).'.').$begins[1],
        );
    }

    /**
     * The tax itself, and before it each band of the profit where the law charges by band.
     *
     * @return array{0: list<TaxComputationLine>, 1: TaxComputationLine}
     */
    private function charge(LegalEntity $entity, int $jurisdiction, string $from, string $to, string $currency, Metric $taxable, ?SupposedRelief $supposing): array
    {
        $line = static fn (Metric $amount, ?array $rate = null, ?string $how = null, ?string $howAr = null, ?TaxWorking $working = null): TaxComputationLine => new TaxComputationLine(
            self::CHARGE, TaxComputationLine::LINE, 'Tax on the taxable profit', 'الضريبة على الربح الخاضع لها', $amount,
            // In the currency of the tax, so the rate beside it gives the amount beside it.
            $working === null ? $taxable : Metric::estimated($working->base, (string) $taxable->basis, [], (string) $taxable->basisAr),
            $rate['rate'] ?? null, $rate['rule_key'] ?? null, $rate['rule_version_id'] ?? null, $how, $howAr, working: $working,
        );

        $charged = $this->rateChangedInside($jurisdiction, $from, $to) ?? $this->reliefChangedInside($entity, $jurisdiction, $from, $to, $supposing) ?? $this->rates->onProfit($entity, $jurisdiction, $to, [
            'Approved rules state a tax on profit here and none of them covers this entity.',
            'تنصّ القواعد المعتمدة هنا على ضريبة على الأرباح ولا تنطبق أيٌّ منها على هذا الكيان.',
        ], $supposing);

        if ($charged instanceof Metric) {
            return [[], $line($charged)];
        }

        $bands = $charged instanceof ProfitBands ? $charged : null;
        $rate = $bands === null ? $charged : null;
        $profit = $taxable->money()?->rounded();
        $open = static fn (Metric $why): array => [self::bandsStated($bands), $line($why, $rate)];

        if ($profit === null) {
            return $open($taxable);
        }

        $in = $this->currencyOf($jurisdiction, $from, $to, $currency);

        if ($in instanceof Metric) {
            return $open($in);
        }

        if (! $profit->isPositive()) {
            return [self::bandsStated($bands, Money::zero($in->code), $to), $line(Metric::estimated(
                Money::zero($in->code), 'There is no profit for the rate to be charged on.', [], 'لا يوجد ربح تُحتسب عليه النسبة.',
            ), $rate, 'There is no profit for the rate to be charged on.', 'لا يوجد ربح تُحتسب عليه النسبة.')];
        }

        $amounts = [['amount' => $profit->toDecimalString(), 'code' => $profit->currency, 'date' => $to]];
        $read = ['kind' => self::TAXABLE_PROFIT, 'count' => 1];
        $working = $bands === null ? TaxWorking::at($amounts, $read, $in, $rate) : TaxWorking::inBands($amounts, $read, $in, $bands);

        if ($working instanceof Metric) {
            return $open($working);
        }

        // Asked in the currency of the tax, which is the one its bands are written in.
        $why = $bands?->whyNot($working->base, $from, $to);

        return $why !== null ? $open($why) : [self::bandsStated($bands, $working->base, $to), $line(
            Metric::estimated(
                $working->tax,
                $bands === null ? 'The approved rate on the taxable profit.' : 'Each part of the taxable profit at the approved rate for it.', [],
                $bands === null ? 'النسبة المعتمدة على الربح الخاضع للضريبة.' : 'كل جزء من الربح الخاضع للضريبة بالنسبة المعتمدة له.',
            ),
            $rate, ...[...$working->inWords(), $working],
        )];
    }

    /**
     * Each band of the profit with its own rate and rule, and what it comes to where that is known.
     *
     * They are in no total: the tax under them is worked out from all of them at once, so that it is
     * rounded once.
     *
     * @return list<TaxComputationLine>
     */
    private static function bandsStated(?ProfitBands $bands, ?Money $profit = null, string $on = ''): array
    {
        $lines = [];

        foreach ($bands?->rates ?? [] as $at => $rate) {
            $band = $rate['terms']->band;
            [$part, $partAr] = $band->inWords();
            [$named, $namedAr] = RuleName::of($rate, $rate['rule_version_id']);
            $working = $profit === null ? null : TaxWorking::at(
                [['amount' => (string) $band->of($profit->amount), 'code' => $profit->currency, 'date' => $on]],
                ['kind' => self::TAXABLE_PROFIT, 'count' => 0], TaxCurrency::ofTheBooks($profit->currency, $on), $rate,
            );
            [$how, $howAr] = $working instanceof TaxWorking ? $working->inWords() : ['The rate is set by '.$named.'.', 'النسبة منصوصة في '.$namedAr.'.'];
            $figure = static fn (string $of): ?Metric => $working instanceof TaxWorking
                ? Metric::estimated($working->{$of}, 'The part of the taxable profit inside this band.', [], 'ما يقع من الربح الخاضع للضريبة ضمن هذه الشريحة.')
                : null;

            $lines[] = new TaxComputationLine(
                'band:'.($at + 1), TaxComputationLine::MEMO, ucfirst($part), $partAr, $figure('tax'), $figure('base'),
                $rate['rate'], $rate['rule_key'], $rate['rule_version_id'], $how, $howAr, working: $working instanceof TaxWorking ? $working : null,
            );
        }

        return $lines;
    }

    /**
     * The currency the tax on profit is worked out in, or why it cannot be.
     *
     * The profit is one figure for the period and not a list of documents. So where the law brings
     * each entry in at the rate of its own day, one conversion of the whole is not that law's figure.
     */
    private function currencyOf(int $jurisdiction, string $from, string $to, string $currency): TaxCurrency|Metric
    {
        $in = TaxCurrency::statedBy(RatesInForce::in($this->rules, $jurisdiction, TaxType::CORPORATE_INCOME, $from, $to)->governing(), $currency, $to);

        return match (true) {
            $in instanceof Metric, $in->code === $currency => $in,
            $in->conversionIsStated && $in->conversion === RateTerms::ON_THE_DAY => Metric::unavailable(
                Unavailable::RULES_DO_NOT_SETTLE_IT,
                'The approved rule works this tax out in '.$in->code.' at the exchange rate of the day of each entry, and the profit here is one figure in '.$currency.'.', [],
                'تُحتسب هذه الضريبة وفق القاعدة المعتمدة بعملة '.$in->code.' بسعر صرف يوم كل قيد، والربح هنا رقم واحد بعملة '.$currency.'.',
            ),
            // One rate for the whole year is what an authority publishes for a profit. Of a day's rates, none is it.
            $in->conversion === RateTerms::PUBLISHED && ! PublishedRates::of($in->publishedIn)->holdsOver($currency, $in->code, $from, $to) => Metric::unavailable(
                Unavailable::MISSING_EXCHANGE_RATE,
                'The approved rule takes the exchange rate the authority publishes. The profit is one figure for the whole period, and no published rate between '.$currency.' and '.$in->code.' that holds for all of it is recorded here.', [],
                'تعتمد القاعدة المعتمدة سعر الصرف الذي تنشره الجهة الضريبية. والربح رقم واحد للفترة كلها، ولا يوجد سعر منشور بين '.$currency.' و'.$in->code.' يسري عليها كلها مسجَّلٌ هنا.',
            ),
            default => $in,
        };
    }

    /** A year that straddles two rates is charged by a rule of its own, and none here states one. */
    private function rateChangedInside(int $jurisdiction, string $from, string $to): ?Metric
    {
        $stretches = $this->rules->stretchesOf($jurisdiction, $from, $to, [RuleOutcome::RATE], RatesForEntity::about(TaxType::CORPORATE_INCOME, null));

        return count($stretches) === 1 ? null : self::changedInside('The approved rate of this tax', 'النسبة المعتمدة لهذه الضريبة', $stretches[1]['from']);
    }

    /**
     * The same for a relief from the tax, and only for one that reaches the entity: what was changed for
     * others leaves its tax as it was. One that may reach it is the doubt it would be over a whole year.
     */
    private function reliefChangedInside(LegalEntity $entity, int $jurisdiction, string $from, string $to, ?SupposedRelief $supposing): ?Metric
    {
        $stretches = $this->rules->stretchesOf($jurisdiction, $from, $to, [RuleOutcome::EXEMPTION], TaxRelief::from(TaxType::CORPORATE_INCOME)(...));
        $before = null;

        foreach (count($stretches) === 1 ? [] : $stretches as $index => $stretch) {
            $relief = $this->rates->reliefOn($entity, $jurisdiction, $stretch['to'], TaxType::CORPORATE_INCOME, supposing: $supposing);

            if ($relief instanceof Metric) {
                return $relief;
            }

            if ($index > 0 && ($before === null || $relief === null ? $before !== $relief : ! RatesInForce::isTheSameRate((string) $before->rate, (string) $relief->rate))) {
                return self::changedInside('The approved relief from this tax', 'الإعفاء المعتمد من هذه الضريبة', $stretch['from']);
            }

            $before = $relief;
        }

        return null;
    }

    /** @param  string  $whatAr  what changed, as the subject of the sentence */
    private static function changedInside(string $what, string $whatAr, string $on): Metric
    {
        return Metric::unavailable(
            Unavailable::RULES_DO_NOT_SETTLE_IT,
            $what.' changed on '.PeriodName::day($on, 'en').', inside this period, and no approved rule says how a period that straddles the change is charged.', [],
            'حدث تغيير في '.PeriodName::day($on, 'ar').' داخل هذه الفترة شمل '.$whatAr.'، ولا توجد قاعدة معتمدة تبيّن كيف تُحتسب الضريبة على فترة يتخلّلها التغيير.',
        );
    }

    private function due(LegalEntity $entity, Metric $charge, Metric $credits): TaxComputationLine
    {
        $books = count(EntityBooks::verifiedCompanies($entity));

        $due = match (true) {
            $charge->money() === null => Metric::unavailable(
                Unavailable::WORKED_OUT_FROM_AN_UNKNOWN,
                'A part of its working is not settled, so there is no final liability to state.', [],
                'جزء من احتسابها لم يُحسم، فلا توجد مستحقات نهائية تُذكر.',
            ),
            $credits->money() === null => $credits,
            default => Metric::estimated(
                $charge->money()->minus($credits->money()),
                'The tax on the profit less the credits counted.'.($books > 1 ? ' For these books alone: the entity keeps '.$books.' sets, and its tax covers all of them.' : ''), [],
                'الضريبة على الربح ناقص الائتمانات المحتسبة.'.($books > 1 ? ' لهذه الدفاتر وحدها، فالكيان يمسك '.$books.' مجموعات من الدفاتر وضريبته تشملها جميعاً.' : ''),
            ),
        };

        return new TaxComputationLine(
            self::DUE, TaxComputationLine::TOTAL, 'Tax on profit after credits', 'الضريبة على الأرباح بعد الائتمانات', $due,
            how: $due->basis, howAr: $due->basisAr, madeOf: [self::CHARGE => 1, self::CREDITS => -1],
        );
    }

    /**
     * What somebody recorded and had approved as this period's result, beside what is worked out here.
     *
     * @return list<TaxComputationLine>
     */
    private function onRecord(LegalEntity $entity, int $jurisdiction, string $from, string $to, Metric $computed): array
    {
        $entry = LegalTaxPeriodResult::query()
            ->where('legal_entity_id', $entity->id)
            ->where('jurisdiction_id', $jurisdiction)
            ->where('tax_type', TaxType::CORPORATE_INCOME)
            ->whereDate('period_from', $from)
            ->whereDate('period_to', $to)
            ->current()
            ->first();

        if (! $entry instanceof LegalTaxPeriodResult) {
            return [];
        }

        $recorded = $entry->money()->rounded();
        $mine = $computed->money()?->rounded();
        $agrees = $mine !== null && $mine->currency === $recorded->currency && $mine->minus($recorded)->isZero();

        return [new TaxComputationLine(
            'result_on_record', TaxComputationLine::MEMO, 'Result approved on the register', 'النتيجة المعتمدة في السجل',
            Metric::estimated($recorded, (string) $entry->basis, [], (string) $entry->basis_ar),
            how: $agrees ? 'It agrees with the profit before losses above.' : 'It is not the same as the profit before losses above. One of the two needs correcting.',
            howAr: $agrees ? 'تتفق مع الربح قبل الخسائر أعلاه.' : 'لا تطابق الربح قبل الخسائر أعلاه، ويحتاج أحدهما إلى تصحيح.',
        )];
    }

    /**
     * Whether the period is a whole tax year, where that is known.
     *
     * @return list<TaxComputationLine>
     */
    private static function aboutThePeriod(Company|LegalEntity $book, string $from, string $to): array
    {
        $anchor = FiscalAnchor::of(Book::of($book), CarbonImmutable::parse($to));

        if ($anchor === null) {
            return [new TaxComputationLine(
                'period', TaxComputationLine::MEMO, 'Tax year', 'السنة الضريبية',
                how: 'Nobody has verified when this entity\'s year starts, so whether '.PeriodName::between($from, $to, 'en', within: true).' is a whole one is not known.',
                howAr: 'لم يتحقق أحد من بداية سنة هذا الكيان، فلا يُعرف هل تساوي هذه المدة سنة كاملة: '.PeriodName::between($from, $to, 'ar').'.',
            )];
        }

        $year = ClosingScope::containing(ClosingScope::YEAR, CarbonImmutable::parse($to), $anchor);
        [$first, $last] = [$year['start']->toDateString(), $year['end']->toDateString()];

        return $first === $from && $last === $to ? [] : [new TaxComputationLine(
            'period', TaxComputationLine::MEMO, 'Part of a tax year', 'جزء من سنة ضريبية',
            how: 'This entity\'s year runs from '.PeriodName::day($first, 'en').' to '.PeriodName::day($last, 'en').', so this is not a whole year\'s tax.',
            howAr: 'تمتد سنة هذا الكيان من '.PeriodName::day($first, 'ar').' إلى '.PeriodName::day($last, 'ar').'، فهذه ليست ضريبة سنة كاملة.',
        )];
    }
}
