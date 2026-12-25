<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Detectors;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Intelligence\CashFlow\CashFlowEngine;
use App\Domain\Intelligence\CashFlow\CashFlowStatement;
use App\Domain\Intelligence\CashFlow\Horizon;
use App\Domain\Intelligence\CashFlow\Scenario;
use App\Domain\Intelligence\CashFlow\Stratum;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\Insights\AnswersNobody;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\HasLimits;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Support\Figures;
use App\Models\User;
use Brick\Math\BigDecimal;

/**
 * V3 §39's *"forecast cash shortages"*, read from §35's own statement.
 *
 * The arithmetic is not repeated here. {@see CashFlowEngine} walks the balance forward from today's
 * cash position through what is owed in and what is due out, and already names the buckets where it
 * goes below nothing. This detector asks it the same question the cash-flow screen asks and turns
 * its answer into a card - which means a shortage announced here and a shortage shown there are the
 * same shortage, on the same date, to the fils.
 *
 * ## It looks forward, and says so
 *
 * Every other detector reports on the period the reader asked for. This one cannot: a shortage in a
 * period that has already closed either happened or did not, and a forecast of it is a contradiction.
 * So it runs over the next ninety days from today whatever range is selected, and carries
 * that window in the insight's own `period` - which `InsightPresenter` publishes instead of the
 * requested range, and which the fingerprint files the dismissal against. An owner who dismissed a
 * shortage forecast in October is told again in November, because it is a forecast of a different
 * month.
 *
 * ## The second chain is a second finding
 *
 * §35 publishes two balance chains: one over records, and one that also carries recurring costs and
 * the owner's own approved planning assumptions - things that exist on no document. A statement that
 * holds up on records alone and fails once the rent keeps coming is a different answer from either,
 * and `CashFlowStatement::shortfallOnlyWithAssumptions()` is the comparison that names it. It is
 * reported as notable rather than urgent, and the body says which chain it came from, because the
 * difference between "you will run short" and "you will run short if these assumptions hold" is the
 * difference between a fact and a plan.
 *
 * ## A broken chain is not a clean bill
 *
 * Where a figure in the walk cannot be valued - a missing rate, a withheld component - every balance
 * after it is unknown and the shortfall list is empty. Empty for want of an answer, not for want of
 * a problem. So the minimum balance is checked for availability first and an unavailable one is
 * reported as such, rather than letting silence read as solvency.
 */
final class CashShortage implements AnswersNobody, Detector
{
    use HasLimits;

    private const USUAL = [
        'days' => '90',
    ];

    public function __construct(private readonly CashFlowEngine $engine) {}

    public function key(): string
    {
        return 'forecast_cash_shortage';
    }

    public function alsoNeeds(Insight $found): array
    {
        return [Permissions::FINANCE_VIEW_BANK_BALANCES, Permissions::FINANCE_VIEW_RECEIVABLES, Permissions::FINANCE_VIEW_PAYABLES, Permissions::FINANCE_VIEW_EXPENSES, Permissions::PURCHASES_VIEW];
    }

    public function permission(): ?string
    {
        // The same grant the cash-flow screen opens on. The narrower permissions - bank balances,
        // receivables, payables - are checked by the engine component by component, and a reader
        // missing one gets a statement with a hole in it rather than no statement at all.
        return Permissions::FINANCE_VIEW;
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        if (! $context->hasCompanies()) {
            return [];
        }

        $from = BusinessTime::today();
        $horizon = Horizon::of($from, (int) $this->at('days'), Horizon::suggestGrain((int) $this->at('days')));

        $statement = $this->engine->statement(
            $context,
            $horizon,
            // The expected basis, which is what the screen defaults to: it moves each open item to
            // the date that customer has actually been paying on rather than the date on the
            // invoice. A forecast on the invoice date is a forecast of a business whose customers
            // pay on time, and the mirror already knows they do not.
            Stratum::EXPECTED,
            Scenario::BASE,
        );

        $window = [
            'start' => $from->toDateString(),
            'end' => $horizon->to()->toDateString(),
        ];

        if (! $statement->minimum->isAvailable()) {
            return Unavailable::metricUnavailable('the forecast cash balance', 'الرصيد النقدي المتوقع');
        }

        if ($statement->hasShortfall()) {
            return [$this->insight($statement, $context, $window, withAssumptions: false)];
        }

        if ($statement->shortfallOnlyWithAssumptions()) {
            return [$this->insight($statement, $context, $window, withAssumptions: true)];
        }

        return [];
    }

    /**
     * @param  array{start: string, end: string}  $window
     */
    private function insight(
        CashFlowStatement $statement,
        MetricContext $context,
        array $window,
        bool $withAssumptions,
    ): Insight {
        $shortfalls = $withAssumptions ? $statement->shortfallsWithAssumptions : $statement->shortfalls;
        $minimum = $withAssumptions ? $statement->minimumWithAssumptions : $statement->minimum;
        $minimumOn = $withAssumptions ? $statement->minimumWithAssumptionsOn : $statement->minimumOn;

        $first = $this->lastDayOf((string) ($shortfalls[0]['bucket'] ?? $window['start']), $statement->horizon);
        $lowestOn = $minimumOn === null ? null : $this->lastDayOf($minimumOn, $statement->horizon);
        $currency = (string) ($shortfalls[0]['currency'] ?? '');
        $when = $first;
        $found = count($shortfalls);

        $low = Figures::money($minimum->money()?->amount, $minimum->money()?->currency);
        $opening = Figures::money(
            $statement->opening->money()?->amount,
            $statement->opening->money()?->currency,
        );

        return new Insight(
            kind: $this->key(),
            // A shortage on the records is urgent; one that appears only once assumed costs are
            // added is a plan to check, not a fact to act on this morning.
            severity: $withAssumptions ? Insight::NOTABLE : Insight::URGENT,
            title: [
                'en' => $withAssumptions
                    ? 'Cash runs short by '.$when.' if the assumed costs hold'
                    : 'Cash is forecast to run short by '.$when,
                'ar' => $withAssumptions
                    ? 'النقد ينفد بحلول '.Figures::inline($when).' إن صحّت التكاليف المفترضة'
                    : 'يُتوقع نفاد النقد بحلول '.Figures::inline($when),
            ],
            body: [
                'en' => $this->sentence($opening, $low, (string) $lowestOn, $found, $withAssumptions, false),
                'ar' => $this->sentence($opening, $low, (string) $lowestOn, $found, $withAssumptions, true),
            ],
            figures: array_filter([
                'opening' => $opening,
                'lowest_balance' => $low,
                'lowest_on' => $lowestOn,
                'first_shortfall' => $first,
                'shortfall_closing' => isset($shortfalls[0]['closing'])
                    ? Figures::money(BigDecimal::of((string) $shortfalls[0]['closing']), $currency === '' ? null : $currency)
                    : null,
                'buckets_below_nothing' => $found,
                'basis' => $statement->basis,
                'scenario' => $statement->scenario,
                'chain' => $withAssumptions ? 'with_assumptions' : 'records_only',
                'horizon_days' => $statement->horizon->days,
            ], static fn ($value): bool => $value !== null),
            where: [
                // The finance screen, which is where the receivables behind the inflow half are
                // read today. The cash-flow screen of its own arrives with the V3 interfaces.
                'route' => '/finance',
                'query' => [
                    'view' => 'cash_flow',
                    'days' => $statement->horizon->days,
                    'basis' => $statement->basis,
                    'scenario' => $statement->scenario,
                ],
            ],
            method: [
                'en' => 'Today\'s cash position walked forward through '.$statement->horizon->days
                    .' days of open receivables and payables, each moved to the date it is expected '
                    .'to settle on from that customer\'s own measured payment behaviour, and of tax '
                    .'on the returns that were filed'
                    .($withAssumptions
                        ? ', and then through the recurring costs, the approved planning assumptions '
                            .'and the tax worked out from approved rules, which are on no document.'
                        : '. Recurring costs, planning assumptions and tax nobody has filed yet are not '
                            .'in this figure.')
                    .' A bucket is reported only where the balance falls below nothing, not at it.',
                'ar' => 'وضع النقد اليوم مسيَّراً عبر '.Figures::inline((string) $statement->horizon->days)
                    .' يوماً من الذمم المدينة والدائنة المفتوحة، كلٌّ منها منقول إلى التاريخ '
                    .'المتوقع لسداده من سلوك سداد ذلك العميل نفسه، ومن الضريبة في الإقرارات المُقدَّمة'
                    .($withAssumptions
                        ? '، ثم عبر التكاليف المتكررة وافتراضات التخطيط المعتمدة والضريبة المحتسبة من القواعد المعتمدة، ولا يقوم على أيٍّ منها مستند.'
                        : '. والتكاليف المتكررة وافتراضات التخطيط والضريبة التي لم يُقدَّم إقرارها بعد ليست في هذا الرقم.')
                    .' ولا تُعرض الفترة إلا حين يهبط الرصيد دون الصفر، لا عنده.',
            ],
            direction: Insight::DOWN,
            companyIds: $context->companyIds,
            // How deep it goes, in buckets. A statement that dips for one week is a different
            // problem from one that never recovers, and the sort should put the second first.
            weight: (float) $found,
            // Forward-looking, so the window is the finding's own and not the reader's.
            period: $window,
            action: [
                'en' => $withAssumptions
                    ? 'Open the cash-flow screen and review the assumptions: each one is somebody\'s '
                        .'estimate, and the statement holds up without them.'
                    : 'Open the cash-flow screen, then work the receivables due before '.$when
                        .' and whatever outflow can be moved past it.',
                'ar' => $withAssumptions
                    ? 'افتح شاشة التدفق النقدي وراجع الافتراضات: كل واحد منها تقدير شخص ما، '
                        .'والبيان يصمد من دونها.'
                    : 'افتح شاشة التدفق النقدي، ثم تابع الذمم المستحقة قبل '.Figures::inline($when)
                        .' وما يمكن تأجيله من المدفوعات بعده.',
            ],
            // What the inflow half is built from. A forecast has no report of its own - it is
            // arithmetic over open items - and the ageing report is where those items are listed.
            report: ['id' => 'receivables_ageing'],
            limitations: [
                [
                    'en' => 'A forecast of records, not of trading: nothing you have yet to invoice '
                        .'is in it, and neither is anything you have yet to order.',
                    'ar' => 'تنبؤ بالسجلات لا بالنشاط: فما لم تفوتره بعد ليس فيه، وكذلك ما لم تطلبه بعد.',
                ],
                [
                    'en' => 'Settlement dates come from how each customer has paid before. A customer '
                        .'who changes habit changes the date, and nobody has promised anything.',
                    'ar' => 'تواريخ السداد مأخوذة من سداد كل عميل سابقاً. ومن يغيّر عادته يغيّر '
                        .'التاريخ، ولم يَعِد أحد بشيء.',
                ],
                ...($withAssumptions ? [[
                    'en' => 'This finding exists only in the chain that carries assumed costs. On the '
                        .'records alone the balance stays above nothing throughout.',
                    'ar' => 'هذه الملاحظة لا توجد إلا في السلسلة التي تحمل التكاليف المفترضة. '
                        .'وعلى السجلات وحدها يبقى الرصيد فوق الصفر طوال المدة.',
                ]] : [[
                    'en' => 'Recurring costs and planning assumptions are outside this figure, so the '
                        .'real low point can be lower than the one above.',
                    'ar' => 'التكاليف المتكررة وافتراضات التخطيط خارج هذا الرقم، فقد يكون القاع '
                        .'الفعلي أدنى مما سبق.',
                ]]),
            ],
        );
    }

    /**
     * The day by which a week or a month of the statement has done what it does. A bucket is named by its first day
     * and its balance is that of its last, so the first would be a day too early, and for the running week one gone by.
     */
    private function lastDayOf(string $bucket, Horizon $horizon): string
    {
        return Grain::bucketEnd($horizon->grain, $bucket)->min($horizon->to())->toDateString();
    }

    private function sentence(
        ?string $opening,
        ?string $low,
        string $lowestOn,
        int $found,
        bool $withAssumptions,
        bool $arabic,
    ): string {
        $parts = [];

        if ($opening !== null) {
            $parts[] = $arabic
                ? 'الرصيد اليوم '.Figures::inline($opening).'.'
                : 'The balance today is '.$opening.'.';
        }

        if ($low !== null && $lowestOn !== '') {
            $parts[] = $arabic
                ? 'وأدنى نقطة متوقعة '.Figures::inline($low).' في '.Figures::inline($lowestOn).'.'
                : 'The lowest point forecast is '.$low.' on '.$lowestOn.'.';
        }

        $parts[] = $arabic
            ? 'ويهبط الرصيد دون الصفر في '.Figures::periods($found).'.'
            : $found.' '.($found === 1 ? 'period falls' : 'periods fall').' below nothing.';

        if ($withAssumptions) {
            $parts[] = $arabic
                ? 'وهذا في السلسلة التي تضم التكاليف المفترضة وحدها.'
                : 'This is in the chain that carries the assumed costs only.';
        }

        return implode(' ', $parts);
    }
}
