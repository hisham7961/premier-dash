<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Detectors;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\CustomerDirectory;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\Insights\AnswersNobody;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\HasLimits;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Support\Figures;
use App\Models\User;

/**
 * A customer who has gone quiet by their own standard.
 *
 * §39 names customer inactivity, and the whole of the work is in deciding what inactive means.
 * "Nothing for ninety days" is the rule every dashboard ships and it is wrong in both directions
 * at once: a hospital ordering every Sunday has been gone twelve weeks before it trips, and a
 * clinic restocking twice a year trips between every pair of orders it will ever place. The
 * measure is the customer's own average gap and how many of those gaps have passed -
 * {@see CustomerDirectory::gaps()} computes it, and its docblock holds the three decisions that
 * make the figure mean something.
 *
 * **Nothing here is urgent.** A quiet customer is a telephone call, not an emergency, and the
 * severity band is a claim on the owner's attention rather than a decoration: a page where five
 * quiet customers sit above a forecast cash shortage has mis-sorted the morning. Every finding
 * from this detector is notable, and the ordering within that band is by how far past their own
 * rhythm each customer is.
 *
 * **It says they stopped ordering, not that they left.** An order sitting in draft, a branch
 * buying through a company this reader cannot see, a contract renegotiated into one annual
 * delivery - the mirror cannot tell any of those from a lost account. §39 allows interpreting a
 * verified signal and forbids inventing its cause, so the card reports the silence, states what
 * the silence cannot distinguish, and sends the reader to the customer's own documents.
 */
final class CustomerInactivity implements AnswersNobody, Detector
{
    use HasLimits;

    private const USUAL = [
        // How many of a customer's own average gaps must pass before silence is informative.
        'gaps' => '3',
        // A floor in days, so a daily buyer missing a long weekend is never a finding.
        'days' => '14',
    ];

    private const SCALES = ['gaps'];

    /** Customers read from the directory, most overdue first. */
    private const CANDIDATES = 50;

    /** Cards an owner is shown at once. */
    private const MAX_FINDINGS = 5;

    public function __construct(private readonly CustomerDirectory $customers) {}

    public function key(): string
    {
        return 'customer_inactivity';
    }

    public function permission(): ?string
    {
        return Permissions::SALES_VIEW_CUSTOMERS;
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        $quiet = $this->customers->gaps(
            $context,
            multiple: (float) $this->at('gaps'),
            minimumDays: (int) $this->at('days'),
            limit: self::CANDIDATES,
        );

        if ($quiet === []) {
            return [];
        }

        return array_map(
            fn (array $customer): Insight => $this->insight($customer, $context),
            array_slice($quiet, 0, self::MAX_FINDINGS),
        );
    }

    /**
     * @param  array{identity: string, name: string, orders: int, first_order: string, last_order: string, days_since: int, average_gap: float, gaps_missed: float}  $customer
     */
    private function insight(array $customer, MetricContext $context): Insight
    {
        $days = $customer['days_since'];
        $usual = (int) round($customer['average_gap']);
        $name = $customer['name'];
        $nameAr = Figures::name($name);
        $asOf = $context->range->end->toDateString();

        return new Insight(
            kind: $this->key(),
            // Notable, never urgent: see the class note.
            severity: Insight::NOTABLE,
            title: [
                'en' => $name.' has not ordered in '.$days.' days',
                'ar' => $nameAr.' لم يطلب منذ '.Figures::inline((string) $days).' يوماً',
            ],
            body: [
                'en' => 'Their last order was '.$customer['last_order'].'. Across '
                    .$customer['orders'].' orders they have averaged one every '.$usual.' days.',
                'ar' => 'آخر طلب لهم في '.Figures::inline($customer['last_order']).'. وعلى مدى '
                    .Figures::inline((string) $customer['orders']).((int) $customer['orders'] <= 10 ? ' طلبات' : ' طلباً').' بلغ معدّلهم طلباً كل '
                    .Figures::inline((string) $usual).' يوماً.',
            ],
            figures: [
                'customer' => $name,
                'last_order' => $customer['last_order'],
                'first_order' => $customer['first_order'],
                'orders' => $customer['orders'],
                'days_since' => $days,
                // Rounded for the card; the unrounded figure is what the ranking used.
                'average_gap_days' => $usual,
                'gaps_missed' => round($customer['gaps_missed'], 1),
            ],
            where: [
                'route' => '/customers',
                'query' => ['customer' => (string) $customer['identity']],
            ],
            method: [
                'en' => 'Confirmed sales orders up to '.$asOf.', grouped to the commercial partner. '
                    .'A customer is reported when the days since their last order are at least '
                    .$this->at('gaps').' times their own average gap between orders, and at least '
                    .$this->at('days').' days. The average gap is the span from first order to '
                    .'last divided by the gaps it contains, so at least three orders are needed: '
                    .'two orders are one interval, which is not a rhythm. Measured to the end of '
                    .'the period being read rather than to today, so a finding about a closed '
                    .'period does not move every morning.',
                'ar' => 'أوامر البيع المؤكّدة حتى '.Figures::inline($asOf).'، مجمّعة إلى الشريك '
                    .'التجاري. ويُعرض العميل عندما تبلغ الأيام منذ آخر طلب له '
                    .Figures::inline($this->at('gaps')).' أضعاف معدّل الفجوة بين طلباته على '
                    .'الأقل، و'.Figures::inline($this->at('days')).' يوماً على الأقل. '
                    .'ومعدّل الفجوة هو المدة من أول طلب إلى آخره مقسومة على عدد الفجوات فيها، '
                    .'فيلزم ثلاثة طلبات على الأقل: إذ الطلبان فجوة واحدة وليسا إيقاعاً. وهي مقيسة '
                    .'حتى نهاية الفترة المقروءة لا حتى اليوم، فلا يتحرّك ما يُقال عن فترة منتهية '
                    .'كل صباح.',
            ],
            direction: Insight::DOWN,
            companyIds: $context->companyIds,
            // How many of their own gaps have passed. Comparable between a weekly buyer and a
            // yearly one, which is the only basis on which the two can be ranked against each
            // other at all.
            weight: round($customer['gaps_missed'], 2),
            subject: (string) $customer['identity'],
            named: [['kind' => 'customer', 'id' => (string) $customer['identity'], 'name' => $name]],
            action: [
                'en' => 'Open the customer and read their recent documents before treating the '
                    .'account as lost: an order in draft, or one placed through another company '
                    .'in the group, looks identical to silence here.',
                'ar' => 'افتح العميل واقرأ مستنداته الأخيرة قبل أن تعدّ الحساب مفقوداً: فالطلب '
                    .'المسوَّدة، أو الطلب المقدَّم عبر شركة أخرى في المجموعة، يبدو هنا مطابقاً '
                    .'للصمت تماماً.',
            ],
            report: ['id' => 'sales_by_customer'],
            limitations: [
                [
                    'en' => 'An order is the signal, not an invoice: a customer still being billed '
                        .'for past orders reads as inactive here, which is the question asked.',
                    'ar' => 'الطلب هو الإشارة لا الفاتورة: فالعميل الذي ما زال يُفوتَر عن طلبات '
                        .'سابقة يُقرأ هنا غير نشط، وهو السؤال المطروح.',
                ],
                [
                    'en' => 'The average gap is an average. A customer who orders in bursts has a '
                        .'short one and reads as overdue between bursts.',
                    'ar' => 'ومعدّل الفجوة معدّل. فالعميل الذي يطلب على دفعات معدّله قصير ويُقرأ '
                        .'متأخّراً بين الدفعات.',
                ],
                [
                    'en' => 'A seasonal buyer reads as inactive out of season: nothing in the order '
                        .'history says which months are their season.',
                    'ar' => 'والمشتري الموسمي يُقرأ غير نشط خارج موسمه: فليس في سجل الطلبات ما يقول '
                        .'أي الشهور موسمه.',
                ],
                [
                    'en' => 'Contacts are merged to the commercial partner, so an order placed by '
                        .'a branch counts for its parent, and only in companies this reader may see.',
                    'ar' => 'وتُدمج جهات الاتصال في الشريك التجاري، فطلب الفرع يُحسب لأصله، وفي '
                        .'الشركات التي يحقّ لهذا القارئ رؤيتها وحدها.',
                ],
            ],
        );
    }
}
