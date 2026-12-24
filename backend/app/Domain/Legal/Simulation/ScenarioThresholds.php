<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Derived\DealingFigure;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Derived\DerivedFigures;
use App\Domain\Legal\Derived\LimitCurrency;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\Derived\ThresholdCrossing;
use App\Domain\Legal\Derived\ThresholdPosition;
use App\Domain\Legal\Obligations\DeadlineResolver;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RuleWords;
use App\Domain\Money\Money;
use App\Domain\Support\PeriodName;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * Where a supposed turnover would stand against a registration limit, and when it would pass it.
 *
 * `ThresholdPosition` answers where an entity's *measured* books stand against the same limits. The
 * comparison is the same one and the refusals are the same ones: a limit in dirhams is held against a
 * figure in dinars at the rate its rule names, and never on a rate nobody stated. What differs is
 * where the figure comes from, and that is the distinction a simulator exists to keep, so it is not
 * one method answering both.
 *
 * ## Passing a limit is not being required to register
 *
 * The rule's own condition decides who the limit is for. So a line carries both readings, `crossed`
 * and `covers`, and `applies` is yes only when both are. A limit that is passed under a rule nobody
 * can yet say covers this business stays unsettled.
 */
final class ScenarioThresholds
{
    /** How far ahead a crossing is looked for. */
    private const MONTHS_AHEAD = 36;

    public function __construct(
        private readonly ThresholdCrossing $crossings = new ThresholdCrossing,
        private readonly DeadlineResolver $deadlines = new DeadlineResolver,
    ) {}

    /**
     * One limit, and where the supposed figure stands against it.
     *
     * Where a rule asked for the figure its limit is measured on, the author's own answer is the one
     * that is compared.
     *
     * @param  string|Metric|null  $supposed  the figure, or the reason there is none
     * @return array<string, mixed>
     */
    public function stand(
        ScenarioRun $run,
        RuleReading $reading,
        string|Metric|null $supposed,
        ?string $currency,
        ?LegalEntity $entity = null,
        ?string $side = null,
    ): array {
        $outcome = $reading->outcome();
        $limitCurrency = self::currencyIn((string) ($outcome['unit'] ?? ''));
        $limit = isset($outcome['amount']) ? (string) $outcome['amount'] : null;
        [$measures] = ThresholdPosition::figureMeasured($reading->version, $outcome);
        $said = $measures === null ? null : $reading->answeredFigure($measures, $run->definition->answers);

        if ($said !== null) {
            [$supposed, $currency] = [$said['value'], self::currencyIn($said['unit']) ?? $limitCurrency];
        } elseif ($measures === DerivedFigure::TAXABLE_TURNOVER && is_string($supposed)) {
            $run->takeTurnoverAsTaxable();
        } elseif ($measures !== null && DealingFigure::exists($measures) && ! DealingFigure::isANumber($measures) && is_string($supposed)) {
            $run->takeAs(
                'every_sale_counts_towards_the_limit',
                'A limit that counts only the sales to one place or to one kind of customer is held against all the sales supposed.',
                'الحدّ الذي لا يعدّ إلا المبيعات إلى مكان واحد أو إلى نوع واحد من العملاء يُقارَن بكل المبيعات المفترَضة.',
            );
        }

        $why = $supposed instanceof Metric && ! $supposed->isAvailable() ? $supposed : null;

        if ($supposed instanceof Metric) {
            $currency = $supposed->money()?->currency ?? $currency;
            $supposed = $supposed->money()?->toDecimalString();
        }

        $currency = $currency === null ? null : mb_strtoupper($currency);

        $entry = [
            ...ScenarioEntries::cite($reading),
            'kind' => RuleOutcome::REGISTRATION_THRESHOLD,
            'topic' => $reading->topic(),
            'category' => ScenarioEntries::REGISTRATION,
            'side' => $side,
            'limit' => $limit,
            'limit_currency' => $limitCurrency,
            'measured_over' => isset($outcome['measured_over']) ? (string) $outcome['measured_over'] : null,
            'supposed_figure' => $supposed,
            'supposed_currency' => $currency,

            // The same figure as it is shown. The one above is in full, for whoever checks the sum.
            'supposed' => $supposed === null || $currency === null ? null : SimulatedBasis::estimated(Money::of($supposed, $currency)),
            'is_answered' => $said !== null,
            'crossed' => null,
            'covers' => $reading->answer(),
            'applies' => $reading->verdict->isNo() ? RuleEvaluator::NO : RuleEvaluator::UNKNOWN,
            'headroom' => null,
            ...ScenarioEntries::why($reading),
        ];

        if (($outcome['unit'] ?? null) === 'count') {
            if ($entity !== null) {
                $entry['measured'] = $this->measured($run, $reading, $outcome, $entity);
            }

            // Only the author can say how many sales there would be, where the rule asked.
            if ($said === null || $limit === null) {
                $entry['note'] = 'This limit is a number of sales, and this scenario supposes an amount, so '
                    .'the two are not compared.';
                $entry['note_ar'] = 'هذا الحدّ عدد مبيعات، ويفترض هذا السيناريو مبلغاً، فلا يُقارَن بينهما.';

                return $entry;
            }

            $left = BigDecimal::of($limit)->minus($said['value']);

            return [
                ...$entry,
                'supposed' => SimulatedBasis::estimated(BigDecimal::of($said['value'])),
                'crossed' => ! $left->isPositive(),
                'applies' => self::both($reading->answer(), ! $left->isPositive()),
                'headroom' => SimulatedBasis::estimated($left),
            ];
        }

        if ($limit === null || $limitCurrency === null) {
            $entry['note'] = 'This rule states a limit this platform cannot read as an amount in a '
                .'currency, so nothing is compared against it.';
            $entry['note_ar'] = 'تنصّ هذه القاعدة على حدٍّ لا تستطيع المنصّة قراءته كمبلغ بعملة، فلا '
                .'يُقارَن به شيء.';

            return $entry;
        }

        if ($entity !== null) {
            $entry['measured'] = $this->measured($run, $reading, $outcome, $entity);
        }

        if ($why !== null) {
            $said = $why->jsonSerialize();

            return [...$entry, 'unavailable' => $why, 'note' => $said['detail'] ?? $said['basis'] ?? null, 'note_ar' => $said['detail_ar'] ?? $said['basis_ar'] ?? null];
        }

        if ($supposed === null) {
            $entry['note'] = 'This scenario supposes no turnover figure, so where it would stand '
                .'against this limit is unknown.';
            $entry['note_ar'] = 'لا يفترض هذا السيناريو رقم إيراد، فموقعه من هذا الحدّ غير معروف.';

            return $entry;
        }

        $brought = $currency === $limitCurrency ? null : $this->broughtIn($run, $reading, $supposed, $currency);

        if ($brought !== null && ! $brought['figure']->isAvailable()) {
            $said = $brought['figure']->jsonSerialize();

            return [...$entry, 'unavailable' => $brought['figure'], 'note' => $said['detail'] ?? null, 'note_ar' => $said['detail_ar'] ?? null];
        }

        if ($currency !== $limitCurrency && $brought === null) {
            $entry['unavailable'] = SimulatedBasis::unavailable(
                Unavailable::UNITS_DO_NOT_CONVERT,
                'The limit is stated in '.$limitCurrency.' and this scenario supposes '
                    .($currency ?? 'no currency').'. The comparison is not made on an unstated rate.',
                'الحدّ منصوص بعملة '.$limitCurrency.' ويفترض هذا السيناريو '
                    .($currency ?? 'بلا عملة').'. ولا تُجرى المقارنة بسعر صرف غير مذكور.',
                ['limit_currency' => $limitCurrency, 'supposed_currency' => $currency],
            );

            return $entry;
        }

        $figure = $brought === null ? BigDecimal::of($supposed) : $brought['figure']->money()->amount;
        $ceiling = BigDecimal::of($limit);
        $crossed = $figure->isGreaterThanOrEqualTo($ceiling);

        $entry['crossed'] = $crossed;
        $entry['applies'] = self::both($reading->answer(), $crossed);
        $entry['headroom'] = SimulatedBasis::estimated(
            Money::of($ceiling->minus($figure), $limitCurrency),
            [
                'limit' => (string) $ceiling,
                'supposed' => (string) $figure,
                'reading' => 'Positive is room below the limit; negative is the amount it is exceeded by.',
            ],
        );

        $entry['note'] = match (true) {
            ! $crossed => 'This supposed figure is below the limit.',
            $reading->verdict->isYes() => 'This supposed figure is at or above the limit. Whether '
                .'registration is then required depends on this rule\'s applicability, and what this '
                .'scenario supposes meets the rule\'s condition.',
            $reading->verdict->isNo() => 'This supposed figure is at or above the limit. Whether '
                .'registration is then required depends on this rule\'s applicability, and the rule '
                .'does not cover what this scenario supposes.',
            default => 'This supposed figure is at or above the limit. Whether registration is then '
                .'required depends on this rule\'s applicability, which is not settled yet.',
        };
        $entry['note_ar'] = match (true) {
            ! $crossed => 'هذا الرقم المفترَض دون الحدّ.',
            $reading->verdict->isYes() => 'هذا الرقم المفترَض عند الحدّ أو فوقه. أما وجوب التسجيل '
                .'فيتوقّف على انطباق هذه القاعدة، وما يفترضه هذا السيناريو يستوفي شرطها.',
            $reading->verdict->isNo() => 'هذا الرقم المفترَض عند الحدّ أو فوقه. أما وجوب التسجيل '
                .'فيتوقّف على انطباق هذه القاعدة، وهي لا تشمل ما يفترضه هذا السيناريو.',
            default => 'هذا الرقم المفترَض عند الحدّ أو فوقه. أما وجوب التسجيل فيتوقّف على انطباق '
                .'هذه القاعدة، ولم يُبَتّ فيه بعد.',
        };

        if ($brought !== null) {
            $entry['converted'] = ['amount' => SimulatedBasis::estimated($brought['figure']->money()), ...$brought['how']];
            [$entry['note'], $entry['note_ar']] = [$brought['said']['en'].' '.$entry['note'], $brought['said']['ar'].' '.$entry['note_ar']];
        }

        return $entry;
    }

    /**
     * What is supposed, in the currency of the limit, where the rule says at which exchange rate.
     *
     * What nobody has sold yet has no days of its own and no last day of a period. Where the rule asks
     * for the rate of one of those, that of the scenario's own day is taken, and the answer says so.
     *
     * @return array{figure: Metric, how: array<string, mixed>, said: array{en: string, ar: string}}|null null where the rule says nothing of it
     */
    private function broughtIn(ScenarioRun $run, RuleReading $reading, string $amount, ?string $currency): ?array
    {
        $in = $currency === null ? null : LimitCurrency::of($reading->version, $run->date());

        if ($in === null) {
            return null;
        }

        $day = static fn (string $locale): string => PeriodName::day($run->date()->toDateString(), $locale);

        if (! in_array($in->conversion, LimitCurrency::OF_A_NAMED_DAY, true)) {
            $run->takeAs(
                'supposed_amounts_are_brought_in_at_one_rate',
                (string) __('legal_exchange.supposed_at', ['day' => $day('en')], 'en'),
                (string) __('legal_exchange.supposed_at', ['day' => $day('ar')], 'ar'),
            );
        }

        $figure = $run->record->broughtIn(Money::of($amount, $currency), $in, $run->date());
        $comesTo = RuleWords::figure($figure->money()?->toResponseString(), 'currency:'.$in->code);
        $said = static fn (string $locale): string => (string) __('legal_exchange.supposed_comes_to', ['amount' => $comesTo[$locale]], $locale);

        return ['figure' => $figure, 'how' => $in->shown(null), 'said' => ['en' => $said('en'), 'ar' => $said('ar')]];
    }

    /**
     * The month the limit would be passed, at a supposed amount of sales a month.
     *
     * A business that exists starts from what it has already sold in the window; one that does not
     * starts from nothing. The month and not the day, because the author supposed a month.
     *
     * @return array<string, mixed>|null null where the scenario supposes no monthly figure
     */
    public function crossing(
        ScenarioRun $run,
        RuleReading $reading,
        ?string $monthly,
        ?string $currency,
        Supposition $supposition,
        ?LegalEntity $entity = null,
    ): ?array {
        if ($monthly === null) {
            return null;
        }

        $outcome = $reading->outcome();
        $unit = isset($outcome['unit']) ? (string) $outcome['unit'] : '';

        if ($unit === 'count') {
            return $this->unplaced(
                'The limit is a number of sales and an amount is supposed, so no month can be given.',
                'الحدّ عدد مبيعات والمفترَض مبلغ، فلا يمكن تحديد شهر.',
            );
        }

        // In the currency of the limit, so that what was sold before and what is supposed are added up in one.
        $brought = $unit === 'currency:'.mb_strtoupper((string) $currency) ? null : $this->broughtIn($run, $reading, $monthly, $currency);

        if ($brought !== null) {
            if (! $brought['figure']->isAvailable()) {
                return $this->unplaced((string) $brought['figure']->detail, (string) $brought['figure']->detailAr);
            }

            [$monthly, $currency] = [$brought['figure']->money()->toDecimalString(), $brought['figure']->money()->currency];
        }

        if (! isset($outcome['amount']) || $unit !== 'currency:'.mb_strtoupper((string) $currency)) {
            return $this->unplaced(
                'The limit and the sales supposed are not in one currency, so no month can be given.',
                'الحدّ والمبيعات المفترَضة ليسا بعملة واحدة، فلا يمكن تحديد شهر.',
            );
        }

        if ($entity !== null && ! $run->disclosure->figures) {
            return $this->unplaced(
                'Placing the month starts from what this business has already sold, which needs permission to view finance.',
                'تحديد الشهر ينطلق مما باعته هذه المنشأة فعلاً، وهذا يتطلب صلاحية عرض المالية.',
            );
        }

        $start = $run->date()->startOfMonth();
        $projected = [];

        for ($i = 0; $i < self::MONTHS_AHEAD; $i++) {
            $projected[$start->addMonthsNoOverflow($i)->format('Y-m')] = $monthly;
        }

        [$history, $gap] = $this->soldBefore($run, $start, $reading, $outcome, $entity, (string) $currency);

        if ($gap !== null) {
            return $this->unplaced(...$gap);
        }

        $placed = $this->crossings->fold(
            // A company nobody has formed has no fiscal year on record and no formation date, and
            // the windows that need one say so rather than borrowing January.
            $entity ?? new LegalEntity,
            (string) ($outcome['measured_over'] ?? ''),
            (string) $outcome['amount'],
            $history,
            $projected,
            $run->date(),
        );

        $answer = [
            'crosses' => $placed['crosses'],
            'month' => $placed['bucket'],
            'at_figure' => $placed['at_figure'],
            'currency' => mb_strtoupper((string) $currency),
            'months_examined' => $placed['months_examined'],
            'starts_from_measured_sales' => $entity !== null,
            'reason' => $placed['reason'] ?? null,
            'reason_ar' => $placed['reason_ar'] ?? null,
            'register_by' => null,
        ];

        if ($placed['bucket'] !== null) {
            $answer['register_by'] = $this->registerBy($run, $reading, $supposition, $entity, (string) $placed['bucket']);
        }

        return $answer;
    }

    /**
     * When registration would be due, counted from the month the limit is passed.
     *
     * Between two dates and never one: the scenario places a month, the rule counts from a day, and
     * printing the later date alone would be a deadline that is wrong for every earlier day.
     *
     * @return array<string, mixed>
     */
    private function registerBy(
        ScenarioRun $run,
        RuleReading $reading,
        Supposition $supposition,
        ?LegalEntity $entity,
        string $month,
    ): array {
        $key = $reading->outcome()['dated_by'] ?? null;
        $none = static fn (string $en, string $ar): array => [
            'from' => null, 'to' => null, 'rule' => null, 'reason' => $en, 'reason_ar' => $ar,
        ];

        if (! is_string($key) || $key === '') {
            return $none(
                'The rule that sets this limit does not say how long there is to register.',
                'لا تذكر القاعدة التي تضع هذا الحدّ المهلة المتاحة للتسجيل.',
            );
        }

        $dating = null;

        foreach ($run->read($reading->jurisdictionId, [RuleOutcome::DUE_DATE], $supposition, $entity, asks: false) as $candidate) {
            if ($candidate->key() === $key && $candidate->rule->country_pack_id === $reading->rule->country_pack_id) {
                $dating = $candidate;
            }
        }

        if ($dating === null || ! $dating->verdict->isYes() || ($dating->outcome()['anchor'] ?? null) !== 'event_date') {
            return $none(
                'The time allowed to register rests on a rule that is not settled for this situation.',
                'تستند مهلة التسجيل إلى قاعدة لم يُبَتّ فيها لهذه الحالة.',
            );
        }

        $first = CarbonImmutable::parse($month.'-01');
        $place = Jurisdiction::query()->findOrFail($reading->jurisdictionId);
        $counted = fn (CarbonImmutable $passed): string => $this->deadlines->dateFrom($passed, $dating->outcome(), $place)[0]->toDateString();

        return [
            'from' => $counted($first),
            'to' => $counted($first->endOfMonth()),
            'rule' => ScenarioEntries::cite($dating),
            'reason' => 'Between these dates, depending on the day in the month the limit is passed.',
            'reason_ar' => 'بين هذين التاريخين، بحسب اليوم الذي يُتجاوَز فيه الحدّ من الشهر.',
        ];
    }

    /**
     * What was sold in the months a window may still reach back over.
     *
     * @param  array<string, mixed>  $outcome
     * @return array{0: array<string, string>, 1: array{0: string, 1: string}|null}
     */
    private function soldBefore(
        ScenarioRun $run,
        CarbonImmutable $start,
        RuleReading $reading,
        array $outcome,
        ?LegalEntity $entity,
        string $currency,
    ): array {
        if ($entity === null) {
            $nothing = [];

            for ($i = 1; $i <= 12; $i++) {
                $nothing[$start->subMonthsNoOverflow($i)->format('Y-m')] = '0';
            }

            return [$nothing, null];
        }

        [$figure, , $there] = ThresholdPosition::figureMeasured($reading->version, $outcome);

        if ($figure === null) {
            return [[], [
                'The rule does not say which of this business\'s figures the limit is measured on.',
                'لا تحدّد القاعدة أيّ أرقام هذه المنشأة يُقاس عليه الحدّ.',
            ]];
        }

        $series = $run->record->series(
            $entity, $figure, $start->subMonthsNoOverflow(12), $start->subDay(), ...$there, in: LimitCurrency::of($reading->version, $run->date()),
        );

        if ($series['buckets'] === [] || $series['currency'] !== mb_strtoupper($currency)) {
            return [[], [
                'What this business has already sold is not known in the currency supposed, so no month can be given.',
                'ما باعته هذه المنشأة فعلاً غير معروف بالعملة المفترَضة، فلا يمكن تحديد شهر.',
            ]];
        }

        $this->sayHowCompleteTheBooksAre($run, $entity, $start);

        return [$series['buckets'], null];
    }

    /** A month counted on from books kept here is as sure as those books are, in the words the pages of limits use. */
    private function sayHowCompleteTheBooksAre(ScenarioRun $run, LegalEntity $entity, CarbonImmutable $start): void
    {
        $kept = OwnBooks::areRead($entity) ? OwnBooks::over($entity, $start->subMonthsNoOverflow(12)->toDateString(), $start->subDay()->toDateString()) : null;

        if ($kept !== null && ! $kept->isApproved()) {
            $run->takeAs('own_books_as_they_stand', $kept->saidOfTheState('en'), $kept->saidOfTheState('ar'));
        }
    }

    /**
     * What this business's own books show for the window the limit is measured over.
     *
     * @param  array<string, mixed>  $outcome
     */
    private function measured(ScenarioRun $run, RuleReading $reading, array $outcome, LegalEntity $entity): Metric
    {
        [$figure, $why, $there] = ThresholdPosition::figureMeasured($reading->version, $outcome);

        if ($figure === null) {
            return SimulatedBasis::unavailable(Unavailable::DATA_NOT_AVAILABLE, $why[0], $why[1]);
        }

        $window = (string) ($outcome['measured_over'] ?? '');
        $in = LimitCurrency::of($reading->version, $run->date());
        $sold = fn (string $figure): Metric => $run->disclosure->soldBy($entity, $run->date()->toDateString(), fn (): Metric => $run->record->figure($entity, $figure, $window, $run->date(), ...$there, in: $in));
        $measured = $sold($figure);

        if ($figure === DerivedFigure::TAXABLE_TURNOVER && self::holdsNothing($measured) && ! self::holdsNothing($sold(DerivedFigure::TURNOVER))) {
            return SimulatedBasis::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                'No sale in these books carries a tax, so how much of them this limit would count is not known.',
                'لا تحمل أي مبيعات في هذه الدفاتر ضريبة، فلا يُعرف كم منها يحتسبه هذا الحدّ.',
            );
        }

        return $measured;
    }

    /** Whether nothing at all was added up, which is not the same as a sum that came to nought. */
    public static function holdsNothing(Metric $figure): bool
    {
        return DerivedFigures::isUntaxed($figure) || ($figure->meta['contributions'] ?? null) === 0;
    }

    private static function currencyIn(string $unit): ?string
    {
        return str_starts_with($unit, 'currency:') ? mb_strtoupper(substr($unit, 9)) : null;
    }

    /** Yes only when the rule covers this business and the limit is passed; no as soon as either fails. */
    private static function both(string $covers, bool $crossed): string
    {
        return match (true) {
            ! $crossed, $covers === RuleEvaluator::NO => RuleEvaluator::NO,
            default => $covers,
        };
    }

    /** @return array<string, mixed> */
    private function unplaced(string $en, string $ar): array
    {
        return [
            'crosses' => null, 'month' => null, 'at_figure' => null, 'currency' => null,
            'months_examined' => 0, 'starts_from_measured_sales' => false,
            'reason' => $en, 'reason_ar' => $ar, 'register_by' => null,
        ];
    }
}
