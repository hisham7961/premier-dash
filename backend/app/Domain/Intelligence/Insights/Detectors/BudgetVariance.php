<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Detectors;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Budgeting\BudgetMeasure;
use App\Domain\Budgeting\BudgetProgress;
use App\Domain\Budgeting\BudgetScope;
use App\Domain\Intelligence\Insights\AnswersNobody;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\HasLimits;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\Insights\Watch\RestsOnWhatWasSet;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Support\Figures;
use App\Models\Budget;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;

/**
 * V3 §39's *"budget variance"*, read from the budgets §37 already measures.
 *
 * Nothing is recomputed here. {@see BudgetProgress} answers every budget with one grained query per
 * subject, in the reader's own reporting currency, and this detector reads that answer and decides
 * which of its rows an owner should be told about without opening the screen. Two consequences
 * matter more than they look:
 *
 * - **The figure on the card is the figure on the budget screen.** To the fils, including every
 *   refusal: a budget whose actual could not be valued arrives here as `unknown` and is not
 *   reported as on track.
 * - **The permission layers are §37's, not a second set.** `BudgetMeasure::readableBy()` narrows
 *   the query before it runs, so a budget on a figure this reader's role does not open is absent
 *   rather than withheld - a withheld row still says the budget exists.
 *
 * ## What counts as worth saying
 *
 * `over` for a spending budget, and `at_risk` for either kind. Those two states are §37's own, and
 * the second is the one with teeth: a revenue budget behind an even pace past the half-way point is
 * the finding an owner can still act on, where an overspend on a closed month is an archive entry.
 * `met` and `on_track` are reported by the screen and not here, because an insight list that
 * carries good news about every budget is a list nobody reads to the bottom of.
 *
 * ## The period is the budget's, not the reader's
 *
 * A monthly budget seen through a ten-day window is a fact about the month. So each finding carries
 * the budget period in `period`, which is also what the dismissal is filed against: an owner who has
 * seen June's overspend has seen it whatever dates they were looking at when they said so.
 */
final class BudgetVariance implements AnswersNobody, Detector, RestsOnWhatWasSet
{
    use HasLimits;

    /**
     * How many budgets are measured in one pass.
     *
     * `BudgetProgress` refuses more than its own cap outright, which on this screen would mean a
     * finding list that silently empties for the owner with the most budgets. So the query is
     * capped here instead, the newest periods first, and the method sentence says how many were
     * read.
     */
    private const MAX_BUDGETS = BudgetProgress::MAX_BUDGETS;

    /** How many findings one period publishes, worst first. */
    private const MAX_FINDINGS = 5;

    /** @var list<string> */
    private array $leftOut = [];

    public function __construct(private readonly BudgetProgress $progress) {}

    public function restsOn(MetricContext $context): array
    {
        $measures = ! $context->hasCompanies() ? [] : self::inTheseDays($context)->whereIn('measure', BudgetMeasure::all())->distinct()->pluck('measure')->all();

        return array_combine($measures, array_map(static fn (string $one): string => MetricRegistry::get($one)->source, $measures));
    }

    public function leavingOut(array $figures): static
    {
        $other = clone $this;
        $other->leftOut = $figures;

        return $other;
    }

    /** @return Builder<Budget> */
    private static function inTheseDays(MetricContext $context): Builder
    {
        return Budget::query()->where('period_start', '<=', $context->range->endDate())->where('period_end', '>=', $context->range->startDate());
    }

    public function key(): string
    {
        return 'budget_variance';
    }

    public function alsoNeeds(Insight $found): array
    {
        return array_values(array_unique(array_merge(...array_map(Permissions::figuresNeed(...), BudgetMeasure::permissions((string) $found->figures['measure'])))));
    }

    public function permission(): ?string
    {
        return Permissions::TARGETS_VIEW;
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        if (! $context->hasCompanies()) {
            return [];
        }

        $readable = BudgetMeasure::readableBy($user);

        if ($readable === []) {
            return Unavailable::notPermitted(
                'one of the figures a budget can be set on',
                'أحد الأرقام التي يمكن وضع ميزانية عليها',
            );
        }

        /** @var list<Budget> $budgets */
        $budgets = self::inTheseDays($context)
            ->whereIn('measure', array_diff($readable, $this->leftOut))
            ->orderByDesc('period_start')
            ->limit(self::MAX_BUDGETS)
            ->get()
            ->all();

        if ($budgets === []) {
            // No budget is not a problem and not a refusal: an owner who has set none has not
            // failed a check, and saying "not enough data" about a plan they chose not to make
            // would be the engine inventing a requirement.
            return [];
        }

        $measured = $this->progress->measure($budgets, $context, $user);

        $findings = [];

        foreach ($measured['groups'] as $group) {
            foreach ($group['periods'] as $period) {
                $finding = $this->finding($group['subject'], $period, $context);

                if ($finding !== null) {
                    $findings[] = $finding;
                }
            }
        }

        if ($findings === []) {
            return [];
        }

        // Worst first, and cut. Twelve months of a crossed budget is one subject and twelve
        // cards, and an owner reading the twelfth learns nothing the first did not say.
        usort($findings, static fn (array $a, array $b): int => $b['weight']->compareTo($a['weight']));

        $total = count($findings);

        return array_map(
            fn (array $finding): Insight => $this->insight($finding, $total),
            array_slice($findings, 0, self::MAX_FINDINGS),
        );
    }

    /**
     * One budget period, if it is one an owner should hear about.
     *
     * @param  array<string, mixed>  $subject
     * @param  array<string, mixed>  $period
     * @return array<string, mixed>|null
     */
    private function finding(array $subject, array $period, MetricContext $context): ?array
    {
        $status = (string) $period['status'];

        if (! in_array($status, ['over', 'at_risk'], true)) {
            return null;
        }

        $direction = (string) $subject['direction'];
        $spend = $direction === BudgetMeasure::DIRECTION_SPEND;
        $ratio = $period[$spend ? 'consumption_percent' : 'achievement_percent'] ?? null;

        if (! $ratio instanceof Metric || ! $ratio->isAvailable()) {
            // A status without a percentage behind it cannot be stated as one. `unknown` is
            // already excluded above; this is the belt on the braces.
            return null;
        }

        $percent = BigDecimal::of((string) $ratio->decimal())->toScale(1, RoundingMode::HalfUp);

        return [
            'subject' => $subject,
            'period' => $period,
            'status' => $status,
            'spend' => $spend,
            'percent' => $percent,
            // What an estimate rests on, said beside the figure and not left for the page.
            'estimate' => $ratio->isEstimated() && $ratio->basisIn('en') !== null
                ? ['en' => $ratio->basisIn('en'), 'ar' => $ratio->basisIn('ar') ?? $ratio->basisIn('en')]
                : null,
            'currency' => $context->reportingCurrency,
            // The size of the effect, which for a spending budget is how far past the plan it is
            // and for an earning one is how far short. Both are a distance from a hundred, so one
            // expression serves and neither sorts by its sign.
            'weight' => $percent->minus(BigDecimal::of('100'))->abs(),
        ];
    }

    /** @param array<string, mixed> $finding */
    private function insight(array $finding, int $total): Insight
    {
        /** @var array<string, mixed> $subject */
        $subject = $finding['subject'];
        /** @var array<string, mixed> $period */
        $period = $finding['period'];
        $spend = (bool) $finding['spend'];
        $over = $finding['status'] === 'over';
        $percent = $finding['percent'];
        $currency = (string) $finding['currency'];

        $what = (string) ($subject['member_label'] ?? $subject['member_key']);
        $whatAr = (string) ($subject['member_label_ar'] ?? $what);
        $measure = (string) $subject['measure_label'];
        $measureAr = (string) $subject['measure_label_ar'];
        $shape = $period['period'];

        $planned = $period['budget'] instanceof Metric ? $period['budget']->money() : null;
        $actual = $period['actual'] instanceof Metric ? $period['actual']->money() : null;

        // `Figures::money` takes the decimal and scales it to the currency's own places, so the
        // amount travels and not the value object.
        $plannedText = $planned === null ? null : Figures::money($planned->amount, $currency);
        $actualText = $actual === null ? null : Figures::money($actual->amount, $currency);

        $title = $this->title($spend, $over, $what, $whatAr, $measure, $measureAr, $percent);

        return new Insight(
            kind: $this->key(),
            // An overspend has already happened; being behind pace has not. §37 draws the same
            // line on the screen, and a card that shouted equally about both would make the
            // shouting worthless.
            severity: $over ? Insight::URGENT : Insight::NOTABLE,
            title: $title,
            body: [
                'en' => $this->sentence($spend, $actualText, $plannedText, $shape, false),
                'ar' => $this->sentence($spend, $actualText, $plannedText, $shape, true),
            ],
            figures: array_filter([
                'budget' => $plannedText,
                'actual' => $actualText,
                'variance' => $period['variance'] instanceof Metric
                    ? Figures::money($period['variance']->money()?->amount, $currency)
                    : null,
                'remaining' => $period['remaining'] instanceof Metric
                    ? Figures::money($period['remaining']->money()?->amount, $currency)
                    : null,
                $spend ? 'consumption_percent' : 'achievement_percent' => Figures::percent($percent),
                'measure' => (string) $subject['measure'],
                'scope' => (string) $subject['scope'],
                'member_key' => (string) $subject['member_key'],
                'period_type' => (string) $shape['type'],
                'days_elapsed' => (int) $shape['days_elapsed'],
                'days_total' => (int) $shape['days_total'],
                'budgets_found' => $total,
            ], static fn ($value): bool => $value !== null),
            // The budgets of the days being looked at, which this one is among.
            where: ['route' => '/budgets'],
            method: [
                'en' => 'The budget set for '.$shape['start'].' to '.$shape['end'].', against the '
                    .'same figure measured by the engine the screens use, in '.$currency.'. '
                    .($over
                        ? 'Reported once the plan has been reached.'
                        : 'Reported past the half-way point of the period, against an even pace.')
                    .' '.$total.' budget '.($total === 1 ? 'period' : 'periods')
                    .' crossed a threshold in this range.',
                'ar' => 'الميزانية الموضوعة من '.Figures::inline((string) $shape['start']).' إلى '
                    .Figures::inline((string) $shape['end']).' مقابل الرقم نفسه مقيساً بالمحرّك '
                    .'الذي تستخدمه الشاشات، بعملة '.$currency.'. '
                    .($over
                        ? 'يُعرض عند بلوغ الخطة.'
                        : 'يُعرض بعد منتصف الفترة، مقابل وتيرة متساوية.')
                    .' تجاوز '.Figures::inline((string) $total).' من فترات الميزانية عتبته في هذا النطاق.',
            ],
            direction: $spend ? Insight::UP : Insight::DOWN,
            companyIds: [(int) $subject['company_id']],
            weight: (float) $finding['weight']->__toString(),
            // What the budget is about, so that one crossed budget's dismissal says nothing about
            // another's. The budget row's own id is deliberately not used: editing a budget would
            // then unfile a decision an owner had already taken about the same plan.
            subject: $subject['measure'].'/'.$subject['scope'].'/'.$subject['member_key'],
            named: match ((string) $subject['scope']) {
                BudgetScope::COMPANY => [['kind' => 'company', 'id' => (int) $subject['company_id'], 'name' => $what]],
                BudgetScope::BRAND => [['kind' => 'brand', 'id' => (string) $subject['member_key'], 'name' => $what]],
                default => [],
            },
            // The budget's period, not the window the reader was looking through.
            period: ['start' => (string) $shape['start'], 'end' => (string) $shape['end']],
            action: [
                'en' => $over
                    ? 'Open the budget and check what is still committed for the rest of the '
                        .'period before approving more; the plan is spent, not the money.'
                    : 'Open the budget and compare the pace with the same period last year before '
                        .'moving the plan: an uneven period is not the same as a missed one.',
                'ar' => $over
                    ? 'افتح الميزانية وانظر ما بقي مرتبطاً به لبقية الفترة قبل اعتماد المزيد؛ '
                        .'فالمستنفد هو الخطة لا المال.'
                    : 'افتح الميزانية وقارن الوتيرة بالفترة نفسها من العام الماضي قبل تعديل '
                        .'الخطة: فالفترة غير المتساوية ليست فترة فاشلة.',
            ],
            limitations: [
                [
                    'en' => 'A budget is this platform\'s own management plan. It is never written '
                        .'to Odoo and is never an accounting figure.',
                    'ar' => 'الميزانية خطة إدارية خاصة بهذه المنصة. لا تُكتب إلى أودو أبداً وليست '
                        .'رقماً محاسبياً.',
                ],
                [
                    'en' => 'Measured over the whole budget period, which may run past the dates '
                        .'you are looking at.',
                    'ar' => 'مقيسة على فترة الميزانية كاملة، وقد تمتد خارج التواريخ التي تنظر فيها.',
                ],
                ...($finding['estimate'] === null ? [] : [$finding['estimate']]),
                ...($over ? [] : [[
                    'en' => 'Pace is a straight line across the period, not a forecast of trading: '
                        .'a business whose work arrives at the end of a month is behind it all month.',
                    'ar' => 'الوتيرة خط مستقيم عبر الفترة لا تنبؤ بالنشاط: فالعمل الذي يأتي في آخر '
                        .'الشهر يبقى متأخراً عنها طوال الشهر.',
                ]]),
            ],
        );
    }

    /** @return array{en: string, ar: string} */
    private function title(
        bool $spend,
        bool $over,
        string $what,
        string $whatAr,
        string $measure,
        string $measureAr,
        BigDecimal $percent,
    ): array {
        $figure = Figures::inline(Figures::percent($percent));

        if ($spend) {
            return [
                'en' => $over
                    ? $what.': '.$measure.' is at '.$percent.'% of budget'
                    : $what.': '.$measure.' is at '.$percent.'% of budget and rising',
                'ar' => $whatAr.': '.$measureAr.' عند '.$figure.' من الميزانية'
                    .($over ? '' : ' وفي ارتفاع'),
            ];
        }

        return [
            'en' => $what.': '.$measure.' is at '.$percent.'% of budget',
            'ar' => $whatAr.': '.$measureAr.' عند '.$figure.' من الميزانية',
        ];
    }

    /** @param array<string, mixed> $shape */
    private function sentence(
        bool $spend,
        ?string $actual,
        ?string $planned,
        array $shape,
        bool $arabic,
    ): string {
        $elapsed = (int) $shape['days_elapsed'];
        $total = (int) $shape['days_total'];

        if ($actual === null || $planned === null) {
            return $arabic
                ? 'قُيست الفترة ولم يمكن عرض أحد طرفَي المقارنة.'
                : 'The period was measured and one side of the comparison could not be shown.';
        }

        // Isolated in the Arabic only. A left-to-right figure inside left-to-right prose is never
        // reordered, so the English sentence needs no bidi controls - and a card that carried
        // invisible ones would pass them on to every export and every screen reader.
        if ($arabic) {
            return ($spend ? 'أُنفق ' : 'تحقّق ').Figures::inline($actual).' من أصل '
                .Figures::inline($planned)
                .($elapsed >= $total
                    ? '، والفترة منتهية.'
                    : '، وقد مضى '.Figures::inline($elapsed.' من '.$total).' يوماً من الفترة.');
        }

        return ($spend ? 'Spent ' : 'Earned ').$actual.' of '.$planned
            .($elapsed >= $total
                ? ', and the period is over.'
                : ', with '.$elapsed.' of '.$total.' days of the period gone.');
    }
}
