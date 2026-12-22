<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use App\Domain\Support\PeriodName;
use App\Models\LegalEntity;
use App\Models\LegalTaxPeriodResult;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * A business's tax losses, period by period: what was carried in, what happened, what is left — V4
 * §10, R10.17.
 *
 * ## Nothing here is stored
 *
 * The schedule is worked out from two things, the approved results on the register and the approved
 * relief that governed each period, every time it is asked for. A balance kept in a column would be
 * right until somebody corrected an earlier year, and from then on it would disagree with its own
 * inputs with nothing to say so. This is a figure a business files on.
 *
 * So a schedule asked for up to an earlier year is the first part of the longer one, row for row: no
 * period is worked out from anything that came after it.
 *
 * ## A balance is several losses and not one number
 *
 * Each loss keeps the period it arose in, because that is what decides when it expires. The oldest
 * is used first: it is the one nearest to expiring, and any other order would let it go while a
 * newer one was spent.
 *
 * ## It stops, and does not step over what it does not know
 *
 * A period nobody recorded, a relief no approved rule states or that cannot be settled, a result in
 * another currency: whatever was carried past that point is unknown, so nothing after it is
 * published and the closing balance is unavailable with that reason. The periods before it stand,
 * because nothing about them is in doubt.
 *
 * A period with nothing carried in and no loss of its own needs no relief at all. Whatever a rule
 * said there would be nought, so the want of one stops nothing.
 *
 * ## A carry-back is named and never applied
 *
 * It changes the tax of a period that has been filed. That is an amended return, which is somebody's
 * decision and not a line in a schedule.
 *
 * ## The rows add up as they are printed
 *
 * Every figure is at the currency's own scale from the start, which is how the register shows the
 * result it begins from. Rounding each figure on its own at the end prints rows that miss by a
 * thousandth, in the one table whose use is that somebody can check it.
 */
final readonly class LossSchedule
{
    private const METHODOLOGY = [
        'A result is the period\'s own, before any loss brought forward is set against it. The relief '
            .'that governs a period is the one in force on its last day, and it decides older losses too: '
            .'transitional provisions are not modelled. Within the ceiling, the oldest loss is used first. '
            .'A loss has a last day, counted in years from the end of the period it arose in. It may be '
            .'used in a period that ends by then, and what is left of it expires with the period that day '
            .'falls in. A carry-back is named and never applied. No balance is stored: each is worked out '
            .'again from the recorded results and the approved rules whenever it is asked for.',
        'النتيجة هي نتيجة الفترة نفسها قبل أن تُقابَل بها خسارة مرحَّلة من فترة سابقة. والقاعدة التي تحكم '
            .'الفترة هي السارية في آخر يوم منها، وتحكم الخسائر الأقدم أيضاً، فالأحكام الانتقالية غير ممثَّلة '
            .'هنا. وتُستخدم الخسارة الأقدم أولاً في حدود السقف. ولكل خسارة آخر يوم تُستخدم فيه، يُحسب '
            .'بالسنوات من نهاية الفترة التي نشأت فيها، فتُستخدم في فترة تنتهي بحلوله، ويسقط ما بقي منها مع '
            .'الفترة التي يقع فيها. ويُذكر الترحيل إلى الوراء ولا يُطبَّق أبداً. ولا يُخزَّن أي رصيد، بل '
            .'يُستخرج كل مرة من النتائج المسجَّلة والقواعد المعتمدة.',
    ];

    public function __construct(private LossReliefInForce $reliefs = new LossReliefInForce) {}

    /**
     * Every recorded period in order, up to the last one that had ended by `$upTo` where one is given.
     *
     * @return array<string, mixed>
     */
    public function for(LegalEntity $entity, int $jurisdictionId, string $taxType, ?string $upTo = null): array
    {
        $results = LegalTaxPeriodResult::query()
            ->where('legal_entity_id', $entity->id)
            ->where('jurisdiction_id', $jurisdictionId)
            ->where('tax_type', $taxType)
            ->current()
            ->when($upTo !== null, static fn ($query) => $query->where('period_to', '<=', $upTo))
            ->orderBy('period_from')
            ->get();

        [$periods, $stopped] = $this->walk($entity, $jurisdictionId, $taxType, $results);

        $begins = self::beginning($entity, $results->first());
        $last = $stopped === null ? ($periods[count($periods) - 1] ?? null) : null;

        return [
            'entity' => ['id' => (int) $entity->id, 'name' => (string) $entity->name],
            'jurisdiction_id' => $jurisdictionId,
            'tax_type' => $taxType,
            'up_to' => $upTo,
            'currency' => $results->first()?->money()->currency,
            'closing_balance' => match (true) {
                $stopped !== null => $stopped['because'],
                $last === null => self::nothingRecorded($upTo),
                default => self::carriedForward($last, $begins),
            },

            // The day the balance is of. Asked for a year nobody has recorded yet, it is still the
            // balance at the end of the last one that was.
            'closing_as_at' => $last['period']['to'] ?? null,
            'begins' => $begins,
            'periods' => $periods,
            'stopped' => $stopped === null ? null : [
                'period' => $stopped['period'],
                'reason' => $stopped['because']->reason,
                'periods_without_a_balance' => $results->count() - count($periods),
            ],
            'methodology' => self::METHODOLOGY[0],
            'methodology_ar' => self::METHODOLOGY[1],
        ];
    }

    /**
     * What earlier losses would do to a result that is not on the register yet.
     *
     * The same walk, with this result as one more step on the end and nothing written down. With no
     * earlier result recorded, whether there is a loss to set against this one is not known, except
     * for a business that did not exist before the period began.
     *
     * @return array{utilised: Money, left_after: ?Money, opening: Money, rules: list<array{rule_key: string, rule_version_id: int}>, begins: ?array<string, mixed>}|Metric
     */
    public function setAgainst(LegalEntity $entity, int $jurisdictionId, string $taxType, string $from, string $to, Money $result): array|Metric
    {
        $recorded = LegalTaxPeriodResult::query()
            ->where('legal_entity_id', $entity->id)
            ->where('jurisdiction_id', $jurisdictionId)
            ->where('tax_type', $taxType)
            ->current()
            ->where('period_to', '<', $from)
            ->orderBy('period_from')
            ->get();

        if ($recorded->isEmpty()) {
            $nought = Money::zero($result->currency);

            return $entity->formation_date !== null && $entity->formation_date->toDateString() >= $from
                ? ['utilised' => $nought, 'left_after' => $result->isPositive() ? $result : null, 'opening' => $nought, 'rules' => [], 'begins' => null]
                : Metric::unavailable(
                    Unavailable::TAXABLE_RESULT_NOT_RECORDED,
                    'No result of an earlier period is recorded, so whether there is a loss to set against this one is not known. Recording the period before this one settles it.',
                    detailAr: 'لا توجد نتيجة مسجَّلة لفترة سابقة، فلا يُعرف هل توجد خسارة تُقابَل بهذه النتيجة. ويحسم ذلك تسجيلُ الفترة السابقة لهذه.',
                );
        }

        $step = (new LegalTaxPeriodResult)->forceFill([
            'period_from' => $from, 'period_to' => $to,
            'result' => $result->toDecimalString(), 'currency_code' => $result->currency,
        ]);

        [$rows, $stopped] = $this->walk($entity, $jurisdictionId, $taxType, $recorded->push($step));

        if ($stopped !== null) {
            return $stopped['because'];
        }

        $row = $rows[count($rows) - 1];

        return [
            'utilised' => $row['movement']['utilised'],
            'left_after' => $row['profit_after_losses'],
            'opening' => $row['opening_balance'],
            'rules' => $row['relief']['rules'] ?? [],
            'begins' => self::beginning($entity, $recorded->first()),
        ];
    }

    /**
     * The rows, and where it stopped if it did.
     *
     * @param  Collection<int, LegalTaxPeriodResult>  $results
     * @return array{0: list<array<string, mixed>>, 1: ?array{period: array{from: string, to: string}, because: Metric}}
     */
    private function walk(LegalEntity $entity, int $jurisdictionId, string $taxType, Collection $results): array
    {
        $currency = $results->first()?->money()->currency;
        $rows = [];
        $losses = [];

        /** @var ?string $due the day the next period has to begin on for nothing to be missing */
        $due = null;

        foreach ($results as $entry) {
            $period = ['from' => $entry->period_from->toDateString(), 'to' => $entry->period_to->toDateString()];
            $result = $entry->money()->rounded();

            if ($due !== null && $period['from'] !== $due) {
                return [$rows, self::notRecorded(['from' => $due, 'to' => self::daysOn($period['from'], -1)])];
            }

            if ($result->currency !== $currency) {
                return [$rows, self::stoppedAt($period, Metric::unavailable(
                    Unavailable::MISSING_EXCHANGE_RATE,
                    'The result of this period is in another currency than the ones before it, and a loss is not converted here to be set against a profit.',
                    detailAr: 'نتيجة هذه الفترة بعملة غير عملة ما قبلها، ولا تُحوَّل الخسارة هنا لتُقابَل بربح.',
                ))];
            }

            $relief = $losses === [] && ! $result->isNegative()
                ? null
                : $this->reliefs->for($entity, $jurisdictionId, $taxType, $period['to']);

            if ($relief instanceof Metric) {
                return [$rows, self::stoppedAt($period, $relief)];
            }

            [$row, $losses] = self::period($period, $result, $losses, $relief, $rows);

            $rows[] = ['result_id' => (int) $entry->id, ...$row];
            $due = self::daysOn($period['to'], 1);
        }

        return [$rows, null];
    }

    /**
     * One period: what came in, what happened to it, and what goes on to the next.
     *
     * A function of what it is given and of nothing else, which is what lets an earlier year be
     * worked out again and come to what it came to.
     *
     * @param  array{from: string, to: string}  $period
     * @param  list<array{from: string, to: string, left: Money}>  $losses  what was carried in, oldest first
     * @param  ?LossRelief  $relief  null only where there is no loss for it to act on
     * @param  list<array<string, mixed>>  $earlier  the rows before this one
     * @return array{0: array<string, mixed>, 1: list<array{from: string, to: string, left: Money}>}
     */
    private static function period(array $period, Money $result, array $losses, ?LossRelief $relief, array $earlier): array
    {
        $nought = Money::zero($result->currency);
        $opening = self::total($losses, $nought);
        $ceiling = $result->isPositive() ? $relief?->ceilingOn($result) : null;
        $arising = $result->isNegative() ? $result->abs() : $nought;

        if ($arising->isPositive()) {
            $losses[] = [...$period, 'left' => $arising];
        }

        $room = $ceiling ?? $nought;
        $utilised = $nought;
        $expired = $nought;
        $kept = [];
        $carried = [];

        foreach ($losses as $loss) {
            $lastDay = $relief?->lastDayOf($loss['to']);

            // A loss whose last day comes before this period ends is too old for this period's profit.
            if ($lastDay === null || $lastDay >= $period['to']) {
                $taken = $loss['left']->compareTo($room) > 0 ? $room : $loss['left'];

                $loss['left'] = $loss['left']->minus($taken);
                $room = $room->minus($taken);
                $utilised = $utilised->plus($taken);
            }

            if ($loss['left']->isZero()) {
                continue;
            }

            // And one whose last day has come by the time it ends is no use to any period after it.
            if ($lastDay !== null && $lastDay <= $period['to']) {
                $expired = $expired->plus($loss['left']);

                continue;
            }

            $kept[] = $loss;
            $carried[] = [
                'arose_in' => ['from' => $loss['from'], 'to' => $loss['to']],
                'left' => $loss['left'],
                'last_day' => $lastDay,
            ];
        }

        return [[
            'period' => $period,
            'result' => $result,
            'opening_balance' => $opening,
            'movement' => ['arising' => $arising, 'utilised' => $utilised, 'expired' => $expired],
            'closing_balance' => self::total($kept, $nought),
            'ceiling' => $ceiling,
            'profit_after_losses' => $result->isPositive() ? $result->minus($utilised) : null,
            'relief' => $relief?->toArray(),
            'carried' => $carried,
            'carry_back' => $arising->isPositive() && $relief !== null && $relief->carryBackYears > 0
                ? self::carryBack($relief, $period, $arising, $earlier)
                : null,
        ], $kept];
    }

    /**
     * Where a loss could go back to, and what doing it would ask for.
     *
     * The profit named is what losses had not already absorbed there, since a second loss set
     * against the same profit relieves nothing.
     *
     * @param  array{from: string, to: string}  $period
     * @param  list<array<string, mixed>>  $earlier
     * @return array<string, mixed>
     */
    private static function carryBack(LossRelief $relief, array $period, Money $loss, array $earlier): array
    {
        $reach = $relief->reachesBackTo($period['to']);
        $within = [];

        foreach ($earlier as $row) {
            if ($row['period']['to'] >= $reach && $row['profit_after_losses']?->isPositive() === true) {
                $within[] = ['period' => $row['period'], 'profit_left' => $row['profit_after_losses']];
            }
        }

        return [
            'applied' => false,
            'loss' => $loss,
            'years' => $relief->carryBackYears,
            'could_reach' => $within,
            'note' => 'The rule allows this loss to be carried back, and nothing here has done it: that is an amended return for a period already filed, and the business\'s to decide. If it does carry it back, both results have to be amended on the register: the earlier profit and this loss, each less what was carried back. Until then this schedule goes on treating the whole loss as carried forward or expired.',
            'note_ar' => 'تجيز القاعدة ترحيل هذه الخسارة إلى الوراء، ولم يُطبَّق ذلك هنا، فهو إقرار معدَّل عن فترة قُدِّم إقرارها وقرار يعود إلى المنشأة. فإن رحّلتها وجب تعديل النتيجتين في السجل: الربح السابق وهذه الخسارة، كلٌّ منهما ناقص ما رُحِّل إلى الوراء. وحتى ذلك الحين يظل هذا الجدول يعامل الخسارة كلها على أنها مرحَّلة إلى الأمام أو ساقطة.',
        ];
    }

    /**
     * What the first balance starts from, which is nought and is not always the truth.
     *
     * The opening balance of the first recorded period is nought because nothing before it is on the
     * register. Where the business is older than that, it may have had losses nobody recorded, and
     * they are in none of these balances.
     *
     * @return ?array{on: string, formation_date: ?string, is_complete: ?bool, note: string, note_ar: string}
     */
    private static function beginning(LegalEntity $entity, ?LegalTaxPeriodResult $first): ?array
    {
        if ($first === null) {
            return null;
        }

        $on = $first->period_from->toDateString();
        $formed = $entity->formation_date?->toDateString();

        [$complete, $note, $noteAr] = match (true) {
            $formed === null => [
                null,
                'The first recorded period begins on '.PeriodName::day($on, 'en').', and nobody has recorded when this business was formed. A loss from before that day is not in these balances.',
                'تبدأ أول فترة مسجَّلة في '.PeriodName::day($on, 'ar').'، ولم يسجّل أحدٌ تاريخ تأسيس هذه المنشأة. ولا تدخل في هذه الأرصدة أي خسارة سابقة لذلك اليوم.',
            ],
            $formed < $on => [
                false,
                'This business was formed on '.PeriodName::day($formed, 'en').' and the first recorded period begins on '.PeriodName::day($on, 'en').'. A loss from between the two is not in these balances.',
                'تأسست هذه المنشأة في '.PeriodName::day($formed, 'ar').' وتبدأ أول فترة مسجَّلة في '.PeriodName::day($on, 'ar').'. ولا تدخل في هذه الأرصدة أي خسارة نشأت بينهما.',
            ],
            default => [
                true,
                'The first recorded period covers the day this business was formed, so there is nothing before it.',
                'تغطّي أول فترة مسجَّلة يوم تأسيس هذه المنشأة، فلا شيء قبلها.',
            ],
        };

        return ['on' => $on, 'formation_date' => $formed, 'is_complete' => $complete, 'note' => $note, 'note_ar' => $noteAr];
    }

    /**
     * @param  array<string, mixed>  $last
     * @param  ?array{is_complete: ?bool, note: string, note_ar: string}  $begins
     */
    private static function carriedForward(array $last, ?array $begins): Metric
    {
        // With the figure and not only beside it: a balance copied out of this has to take with it
        // that earlier years are not in it.
        [$short, $shortAr] = $begins === null || $begins['is_complete'] === true
            ? ['', '']
            : [' '.$begins['note'], ' '.$begins['note_ar']];

        return Metric::estimated(
            $last['closing_balance'],
            'Unused losses carried forward at '.PeriodName::day($last['period']['to'], 'en').', worked out from the recorded results of the periods shown and the approved relief that governed each.'.$short,
            basisAr: 'الخسائر غير المستخدمة المرحَّلة في '.PeriodName::day($last['period']['to'], 'ar').'، مستخرجة من النتائج المسجَّلة للفترات المعروضة ومن القاعدة المعتمدة التي حكمت كلاً منها.'.$shortAr,
        );
    }

    private static function nothingRecorded(?string $upTo): Metric
    {
        return $upTo === null
            ? Metric::unavailable(Unavailable::TAXABLE_RESULT_NOT_RECORDED)
            : Metric::unavailable(
                Unavailable::TAXABLE_RESULT_NOT_RECORDED,
                'Nothing is recorded for a period that had ended by '.PeriodName::day($upTo, 'en').'.',
                detailAr: 'لا شيء مسجَّل عن فترة انتهت بحلول '.PeriodName::day($upTo, 'ar').'.',
            );
    }

    /**
     * Stopped at days no recorded period covers.
     *
     * @param  array{from: string, to: string}  $days
     * @return array{period: array{from: string, to: string}, because: Metric}
     */
    private static function notRecorded(array $days): array
    {
        return ['period' => $days, 'because' => Metric::unavailable(
            Unavailable::TAXABLE_RESULT_NOT_RECORDED,
            'Nothing is recorded for '.PeriodName::between($days['from'], $days['to'], 'en', within: true).'.',
            detailAr: 'لا شيء مسجَّل عن '.PeriodName::between($days['from'], $days['to'], 'ar').'.',
        )];
    }

    /**
     * Stopped at a period that is recorded, with the reason made to say which.
     *
     * @param  array{from: string, to: string}  $period
     * @return array{period: array{from: string, to: string}, because: Metric}
     */
    private static function stoppedAt(array $period, Metric $because): array
    {
        return ['period' => $period, 'because' => Metric::unavailable(
            (string) $because->reason,
            trim($because->detail.' The schedule stops at '.PeriodName::between($period['from'], $period['to'], 'en', within: true).'.'),
            $because->meta,
            trim($because->detailAr.' ويتوقف الجدول عند '.PeriodName::between($period['from'], $period['to'], 'ar').'.'),
        )];
    }

    private static function daysOn(string $day, int $days): string
    {
        return CarbonImmutable::parse($day)->addDays($days)->toDateString();
    }

    /** @param  list<array{from: string, to: string, left: Money}>  $losses */
    private static function total(array $losses, Money $nought): Money
    {
        return array_reduce($losses, static fn (Money $sum, array $loss): Money => $sum->plus($loss['left']), $nought);
    }
}
