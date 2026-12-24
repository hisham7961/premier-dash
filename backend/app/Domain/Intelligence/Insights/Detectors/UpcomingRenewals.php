<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Detectors;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Business\Subscriptions\BillingPeriod;
use App\Domain\Business\Subscriptions\RenewalSchedule;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Support\Figures;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Subscriptions billing in the next month, and the ones worth looking at before they do.
 *
 * §39 names *upcoming subscription renewals* among the observations an executive workspace owes an
 * owner. This is that observation, read from `next_invoice_date` as Odoo maintains it — never from
 * a start date and a cycle length this platform multiplied out, because Odoo's own scheduler moves
 * that field for pauses, postponements and plan changes (see {@see RenewalSchedule}).
 *
 * **Two findings, deliberately separate.** A window of renewals is a workload — thirty contracts
 * billing this month is a fact about the month, not a problem — while a single large renewal is a
 * risk concentrated on one date. Reporting them together would bury the second in the first, so the
 * block gets one card and each materially large renewal gets its own. Where the window holds one
 * renewal and nothing else, the block is already that card and no second is produced.
 *
 * **Materiality is measured, not chosen.** A renewal is called out individually when its monthly
 * amount is at least a tenth of the whole recurring book in scope. A tenth is a judgement, but the
 * book it is a tenth of is measured, so the floor moves with the business rather than being a
 * figure in a config file that is wrong for every account but the one it was written for. Where no
 * amount is recorded against the book at all there is no floor and no individual card — only the
 * block — because a renewal cannot be called large against nothing.
 *
 * **A contract whose term ends is a different card from one that simply bills.** Where
 * `subscription_end_date` falls inside the window, the contract is not renewing on that date: it is
 * finishing. §17's stages are mirrored verbatim and Odoo decides which it is, so this reads the end
 * date rather than guessing from the stage, and says which it found.
 *
 * **Never urgent.** A renewal is expected revenue arriving on a known date; marking it urgent would
 * push a genuine collection or shortage finding down the page. The end of a term is notable for the
 * same reason — it is a date to prepare for, not a fire.
 *
 * **A date Odoo has left behind is a different question from the window.** `next_invoice_date` can
 * sit in the past — a contract nobody invoiced, a sync that fell behind — and that is worth
 * reporting, but it is not something that bills in the next thirty days. The title, the money
 * figure and the materiality floor are therefore all taken from what bills on or after today
 * ({@see RenewalSchedule::dueWithin()} publishes the two apart), and the backlog is raised as its
 * own sentence with its own count and its own total. Counted together, an account with a few stale
 * dates read as a much larger month of renewals than it had.
 */
final class UpcomingRenewals implements Detector
{
    /** The window. A month ahead is what an owner can still act inside. */
    private const DAYS = 30;

    /** A renewal is called out on its own at this share of the book or more. */
    private const MATERIAL_SHARE = 10;

    /** Individual cards at once, on top of the block. */
    private const MAX_FINDINGS = 3;

    public function __construct(private readonly RenewalSchedule $schedule) {}

    public function key(): string
    {
        return 'upcoming_renewals';
    }

    public function permission(): ?string
    {
        // §27's `sales.view_subscriptions`, not the broad `sales.view` this detector was written
        // on before that key existed. The card states a figure from the recurring-revenue book,
        // which is what the narrower key is described to the owner as covering, and the report and
        // the metrics behind the same figures moved with it — a key that gates the report and not
        // the card announcing the same number on the home screen gates nothing. It refines
        // `sales.view`, so no role loses the card: every role holding the parent holds this.
        return Permissions::SALES_VIEW_SUBSCRIPTIONS;
    }

    public function detect(MetricContext $context, User $user): array|Unavailable
    {
        $window = $this->schedule->dueWithin(
            $context->companyIds,
            self::DAYS,
            $context->reportingCurrency,
        );

        if ($window['count'] === 0 && $window['overdue_count'] === 0) {
            return [];
        }

        $book = BigDecimal::of($window['total']);
        $findings = [$this->block($window)];

        // The floor is a share of what is actually renewing in the window, which is the only total
        // this detector has measured. A share of the whole book would need the recurring-revenue
        // metric and its own permission, and would make the floor depend on a figure the card does
        // not show.
        // With one renewal in the window, that renewal is the whole window: a second card would
        // repeat the first in different words. The block names it, and the figures are the same.
        if ($book->isPositive() && $window['count'] > 1) {
            $floor = $book->multipliedBy(self::MATERIAL_SHARE)->dividedBy(100, 6);

            foreach ($window['renewals'] as $renewal) {
                if (count($findings) > self::MAX_FINDINGS) {
                    break;
                }

                $amount = $renewal['recurring_monthly_converted'];

                if ($amount !== null && BigDecimal::of($amount)->isGreaterThanOrEqualTo($floor)) {
                    $findings[] = $this->single($renewal, $window, $book);
                }
            }
        }

        return $findings;
    }

    /**
     * The window as one card: how many, how much, how many customers.
     *
     * @param  array<string, mixed>  $window
     */
    private function block(array $window): Insight
    {
        /** @var int $count */
        $count = $window['count'];
        /** @var int $customers */
        $customers = $window['customers'];
        /** @var int $overdue */
        $overdue = $window['overdue_count'];
        $currency = (string) $window['currency'];
        $money = Figures::money((string) $window['total'], $currency);
        $overdueMoney = Figures::money((string) $window['overdue_total'], $currency);
        $plural = $count === 1 ? '' : 's';

        $limitations = self::limitations($window);

        return new Insight(
            kind: $this->key(),
            severity: Insight::NOTABLE,
            title: $count === 0
                ? [
                    // Nothing bills inside the window, so the card is about the backlog alone.
                    // Titling it "0 subscriptions bill in the next 30 days" would bury the one
                    // thing it has to say under a figure that is not the finding.
                    'en' => $overdue.' subscription'.($overdue === 1 ? '' : 's')
                        .' carry a billing date that has already passed',
                    'ar' => Figures::inline((string) $overdue).' اشتراك يحمل تاريخ فوترة مضى',
                ]
                : [
                    'en' => $count.' subscription'.$plural.' bill in the next '.self::DAYS.' days',
                    'ar' => Figures::inline((string) $count).' اشتراك يُفوتر خلال '
                        .Figures::inline((string) self::DAYS).' يوماً القادمة',
                ],
            body: [
                'en' => ($count === 0
                    ? 'Nothing else bills inside the next '.self::DAYS.' days.'
                    : 'Worth '.$money.' a month between them, across '.$customers.' customer'
                        .($customers === 1 ? '' : 's').'. The amount is what the contracts are '
                        .'worth per month, not what the next invoices will come to: a contract '
                        .'billed yearly renews once for twelve times its monthly figure.')
                    .($overdue > 0
                        /*
                         * Its own sentence with its own figures, and not a share of the ones
                         * above. A date Odoo has left in the past is not something that bills in
                         * the next thirty days, so it is counted apart from the window rather
                         * than inside the count and the total the title and the figure state.
                         */
                        ? ' Separately, '.$overdue.' subscription'.($overdue === 1 ? '' : 's')
                            .' worth '.$overdueMoney.' a month carry a billing date that has '
                            .'already passed without Odoo moving it on. Those are not counted in '
                            .'the figures above.'
                        : ''),
                'ar' => ($count === 0
                    ? 'ولا يُفوتر غيرها خلال '.Figures::inline((string) self::DAYS).' يوماً القادمة.'
                    : 'قيمتها '.Figures::inline($money).' شهرياً مجتمعةً، لدى '
                        .Figures::inline((string) $customers).' عميلاً. والمبلغ هو ما تساويه '
                        .'العقود شهرياً، لا ما ستبلغه الفواتير القادمة: فالعقد المفوتر سنوياً '
                        .'يتجدَّد مرة واحدة باثني عشر ضعف رقمه الشهري.')
                    .($overdue > 0
                        ? ' وعلى حدة، '.Figures::inline((string) $overdue).' اشتراكاً قيمتها '
                            .Figures::inline($overdueMoney).' شهرياً تحمل تاريخ فوترة مضى دون أن '
                            .'يحرّكه أودو، وهي غير محسوبة في الأرقام أعلاه.'
                        : ''),
            ],
            figures: [
                'renewals_due' => $count,
                'window_days' => self::DAYS,
                'recurring_monthly' => (string) $window['total'],
                'currency' => $currency,
                'customers_renewing' => $customers,
                'renewals_overdue' => $overdue,
                // The backlog's own money and customers, so a reader can see how large it is
                // without inferring it from a count beside a total it is not part of.
                'overdue_recurring_monthly' => (string) $window['overdue_total'],
                'customers_overdue' => $window['overdue_customers'],
            ],
            where: [
                'route' => '/orders',
                'query' => ['subscriptions' => '1'],
            ],
            method: self::method(),
            direction: Insight::FLAT,
            companyIds: self::companiesIn($window),
            // A backlog-only card has no in-window count to sort on, and sorting it at nought
            // would put it below every card with one renewal in it.
            weight: (float) max($count, $overdue),
            action: [
                'en' => 'Check the payment method and the credit position of each account before '
                    .'its date, and look at any contract whose term ends inside the window: a term '
                    .'ending is not a renewal.',
                'ar' => 'تحقّق من طريقة الدفع والوضع الائتماني لكل حساب قبل تاريخه، وانظر في كل '
                    .'عقد ينتهي أجله داخل النافذة: فانتهاء الأجل ليس تجديداً.',
            ],
            report: ['id' => 'sales_orders'],
            limitations: $limitations,
        );
    }

    /**
     * One renewal large enough to stand on its own.
     *
     * @param  array<string, mixed>  $renewal
     * @param  array<string, mixed>  $window
     */
    private function single(array $renewal, array $window, BigDecimal $book): Insight
    {
        $currency = (string) $window['currency'];
        $customer = (string) ($renewal['customer_name'] ?? $renewal['order_name'] ?? '—');
        $amount = (string) $renewal['recurring_monthly_converted'];
        $money = Figures::money($amount, $currency);
        $share = BigDecimal::of($amount)->multipliedBy(100)->dividedBy($book, 1, RoundingMode::HalfUp);
        $days = (int) $renewal['days_until'];
        $ending = $renewal['ends_on'] !== null
            && (string) $renewal['ends_on'] <= (string) $window['to'];
        $cycle = $renewal['billing_cycle_key'] === null
            ? null
            : BillingPeriod::fromKey((string) $renewal['billing_cycle_key']);

        $when = match (true) {
            $days < 0 => 'a date that passed '.abs($days).' days ago',
            $days === 0 => 'today',
            $days === 1 => 'tomorrow',
            default => 'in '.$days.' days',
        };
        $whenAr = match (true) {
            $days < 0 => 'تاريخ مضى منذ '.Figures::inline((string) abs($days)).' يوماً',
            $days === 0 => 'اليوم',
            $days === 1 => 'غداً',
            default => 'بعد '.Figures::inline((string) $days).' يوماً',
        };

        $limitations = self::limitations($window);

        if ($cycle !== null && ! $cycle->isMonthly()) {
            $limitations[] = [
                'en' => 'This contract bills '.$cycle->label().', so the invoice raised on the '
                    .'date will not be the monthly figure shown here.',
                'ar' => 'هذا العقد يُفوتر '.$cycle->labelAr().'، فالفاتورة الصادرة في التاريخ لن '
                    .'تكون الرقم الشهري المعروض هنا.',
            ];
        }

        return new Insight(
            kind: $this->key(),
            severity: Insight::NOTABLE,
            title: [
                'en' => $ending
                    ? $customer.'\'s subscription term ends '.$when
                    : $customer.' renews '.$when,
                'ar' => $ending
                    ? 'ينتهي أجل اشتراك '.Figures::name($customer).' '.$whenAr
                    : 'يتجدَّد '.Figures::name($customer).' '.$whenAr,
            ],
            body: [
                'en' => $money.' a month, '.Figures::percent((string) $share, 1).' of everything '
                    .'billing in the next '.self::DAYS.' days'
                    .($ending
                        ? '. Odoo records the contract as ending on '.$renewal['ends_on']
                            .', which is inside this window: that is a term finishing, not a '
                            .'renewal, and nothing here says it will be renewed.'
                        : '.'),
                'ar' => Figures::inline($money).' شهرياً، أي '
                    .Figures::inline(Figures::percent((string) $share, 1)).' من كل ما يُفوتر خلال '
                    .Figures::inline((string) self::DAYS).' يوماً القادمة'
                    .($ending
                        ? '. ويسجّل أودو انتهاء العقد في '.Figures::inline((string) $renewal['ends_on'])
                            .'، وهو داخل هذه النافذة: فذلك أجل ينتهي لا تجديد، وليس هنا ما يقول '
                            .'إنه سيُجدَّد.'
                        : '.'),
            ],
            figures: [
                'customer' => $customer,
                'due_on' => $renewal['due_on'],
                'days_until' => $days,
                'recurring_monthly' => $amount,
                'currency' => $currency,
                'share_of_window' => (string) $share,
                'plan' => $renewal['plan_name'],
                'billing_cycle' => $renewal['billing_cycle_key'],
                // Whether Odoo records the term as finishing inside the window, which is the one
                // thing on this card that is not a renewal at all.
                'term_ends' => $ending,
                'ends_on' => $renewal['ends_on'],
            ],
            where: [
                'route' => '/orders',
                'query' => ['subscriptions' => '1', 'order' => (string) $renewal['order_id']],
            ],
            method: self::method(),
            direction: Insight::FLAT,
            companyIds: [(int) $renewal['company_id']],
            // Share of the window, so the largest renewal sorts above the block's own weight only
            // when it is most of the window.
            weight: (float) (string) $share,
            subject: (string) $renewal['order_id'],
            // An order whose customer nobody recorded is called by its own number, which names nobody.
            named: is_string($renewal['customer_name'] ?? null)
                ? [['kind' => 'customer', 'id' => $renewal['customer_key'] ?? $customer, 'name' => $customer]]
                : [],
            action: $ending
                ? [
                    'en' => 'Ask whether this contract is being renewed before its term ends, and '
                        .'what the recurring amount would be if it is.',
                    'ar' => 'اسأل عن تجديد هذا العقد قبل انتهاء أجله، وعن المبلغ المتكرر إن تجدَّد.',
                ]
                : [
                    'en' => 'Confirm the payment method is current and nothing is outstanding on '
                        .'the account before the date.',
                    'ar' => 'تأكَّد من سريان طريقة الدفع وخلوّ الحساب من متأخرات قبل التاريخ.',
                ],
            report: ['id' => 'sales_orders'],
            limitations: $limitations,
        );
    }

    /**
     * @param  array<string, mixed>  $window
     * @return list<array{en: string, ar: string}>
     */
    private static function limitations(array $window): array
    {
        $limitations = [
            [
                'en' => 'A billing date is the date Odoo expects to invoice on, not a promise: a '
                    .'customer can cancel the day before, and nothing here says a renewal will '
                    .'happen.',
                'ar' => 'تاريخ الفوترة هو التاريخ الذي يتوقّع أودو أن يُصدر فيه الفاتورة، لا وعداً: '
                    .'فللعميل أن يلغي قبله بيوم، وليس هنا ما يقول إن التجديد سيقع.',
            ],
            [
                'en' => 'The amount is each contract\'s monthly figure as Odoo records it. A '
                    .'contract billed on any other cycle will be invoiced for a different amount '
                    .'on the date.',
                'ar' => 'والمبلغ هو الرقم الشهري لكل عقد كما يسجّله أودو. والعقد المفوتر بدورة أخرى '
                    .'ستصدر له فاتورة بمبلغ مختلف في التاريخ.',
            ],
            [
                'en' => 'Only contracts Odoo has in its running stage are counted. One already '
                    .'moved to a renewal quotation or to churn is not in the window.',
                'ar' => 'ولا تُحتسب إلا العقود التي يضعها أودو في مرحلة الجريان. والعقد المنقول '
                    .'إلى عرض تجديد أو إلى الانتهاء ليس في النافذة.',
            ],
        ];

        /** @var list<array{currency: string, subscriptions: int}> $unconvertible */
        $unconvertible = $window['unconvertible'];

        if ($unconvertible !== []) {
            $named = implode(', ', array_map(
                static fn (array $row): string => $row['subscriptions'].' in '.$row['currency'],
                $unconvertible,
            ));

            $limitations[] = [
                'en' => 'No exchange rate was available for some contracts on their own billing '
                    .'date ('.$named.'), so they are counted in the number due and left out of '
                    .'the amount rather than converted at a rate nobody recorded.',
                'ar' => 'ولم يتوفّر سعر صرف لبعض العقود في تاريخ فوترتها ('.Figures::inline($named)
                    .')، فهي محسوبة في العدد المستحق ومستبعَدة من المبلغ بدل تحويلها بسعر لم يسجّله أحد.',
            ];
        }

        return $limitations;
    }

    /** @return array{en: string, ar: string} */
    private static function method(): array
    {
        return [
            'en' => 'Subscriptions in Odoo\'s running stage whose next invoice date falls between '
                .'today and '.self::DAYS.' days from now, read from the date Odoo keeps rather than '
                .'computed from a start date and a cycle length, because Odoo moves that field itself for '
                .'pauses, postponements and plan changes. Each monthly amount is converted at the '
                .'date it bills, through its own company\'s base currency. A renewal is reported on '
                .'its own card where it is at least '.self::MATERIAL_SHARE.'% of everything billing '
                .'in the window — a share of a measured total, so the floor moves with the business '
                .'rather than being a fixed amount. A contract whose billing date has already '
                .'passed is counted and totalled apart from the window, because a date Odoo has '
                .'not moved on is not something that bills in the next '.self::DAYS.' days. The '
                .'period selected on the dashboard does not move this: a renewal due next week is '
                .'due next week whichever month is in view.',
            'ar' => 'الاشتراكات في مرحلة الجريان لدى أودو التي يقع تاريخ فاتورتها القادمة خلال '
                .Figures::inline((string) self::DAYS).' يوماً، مقروءةً من حقل تاريخ الفاتورة '
                .'القادمة المنسوخ لا محسوبةً من تاريخ البدء وطول الدورة، لأن أودو يحرّك ذلك الحقل '
                .'بنفسه عند الإيقاف والتأجيل وتغيير الخطة. ويُحوَّل كل مبلغ شهري بسعر تاريخ فوترته '
                .'عبر العملة الأساسية لشركته. ويُعرض التجديد في بطاقة خاصة به حيث يبلغ '
                .Figures::inline((string) self::MATERIAL_SHARE).'% فأكثر من كل ما يُفوتر في '
                .'النافذة — وهي نسبة من إجمالي مقيس، فيتحرّك الحدّ مع العمل بدل أن يكون مبلغاً '
                .'ثابتاً. والعقد الذي مضى تاريخ فوترته يُحتسب ويُجمع على حدة من النافذة، لأن '
                .'تاريخاً لم يحرّكه أودو ليس مما يُفوتر خلال '.Figures::inline((string) self::DAYS)
                .' يوماً القادمة. والفترة المختارة في اللوحة لا تحرّك هذا: فالتجديد المستحق '
                .'الأسبوع القادم مستحق فيه أيّاً كان الشهر المعروض.',
        ];
    }

    /**
     * @param  array<string, mixed>  $window
     * @return list<int>
     */
    private static function companiesIn(array $window): array
    {
        $ids = [];

        /** @var list<array<string, mixed>> $renewals */
        $renewals = $window['renewals'];
        /** @var list<array<string, mixed>> $overdue */
        $overdue = $window['overdue_renewals'];

        // Both lists: the card's body speaks about the backlog as well, so a company that is only
        // in the backlog is still a company this finding is about.
        foreach ([...$renewals, ...$overdue] as $renewal) {
            $ids[(int) $renewal['company_id']] = true;
        }

        return array_map(intval(...), array_keys($ids));
    }
}
