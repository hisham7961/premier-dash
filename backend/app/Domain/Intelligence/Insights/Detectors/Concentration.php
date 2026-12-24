<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Detectors;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\Insights\AnswersNobody;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\HasLimits;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Reading;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Support\Figures;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * How much of the period's revenue rests on one customer.
 *
 * A risk nobody notices while the customer keeps buying. The threshold is a quarter of revenue
 * from a single buying entity — *entity*, because the ranking groups by the counterparty
 * identity, `(odoo_connection_id, COALESCE(commercial_partner_odoo_id, partner_odoo_id))`, and
 * two branches of one company are one customer. The brief's *"do not duplicate shared customer
 * identities in combined reports"* is the difference between "no concentration" and "forty per
 * cent".
 *
 * The account is the other half of that identity and it is load-bearing in the other direction:
 * keyed on the Odoo id alone, a combined scope added two unrelated businesses' revenue into one
 * share and named the result after whichever account the mirror sorted first — a concentration
 * finding about a customer that does not exist. `customer_id` here is therefore the identity
 * token, which is also what `/customers/{customer}` takes.
 *
 * It needs `sales.view_customers`, and the name in the body is a real name — which is why an
 * insight carries its own company list and the AI layer minimises it like anything else.
 */
final class Concentration implements AnswersNobody, Detector
{
    use HasLimits;

    private const USUAL = [
        // A quarter of the period's revenue from one customer.
        'share' => '25',
    ];

    private const SCALES = ['share'];

    public function __construct(private readonly Reading $reading) {}

    public function key(): string
    {
        return 'customer_concentration';
    }

    public function alsoNeeds(Insight $found): array
    {
        return [Permissions::SALES_VIEW];
    }

    public function permission(): ?string
    {
        return Permissions::SALES_VIEW_CUSTOMERS;
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        $total = $this->reading->total('revenue', $context, $user);

        if (! $total->isAvailable()) {
            return Unavailable::metricUnavailable('revenue');
        }

        $whole = $this->reading->amount($total);

        if ($whole === null || $whole->isZero() || $whole->isNegative()) {
            // No revenue, or a net credit: a share of it would mean nothing.
            return [];
        }

        $top = $this->reading->ranking('revenue', 'customer', $context, $user, 3);

        if ($top === [] || ($top[0]['value'] ?? null) === null) {
            return [];
        }

        $share = $top[0]['value']->dividedBy($whole, 6, RoundingMode::HalfUp)->multipliedBy(100);

        if ($share->isLessThan(BigDecimal::of($this->at('share')))) {
            return [];
        }

        $percent = $share->toScale(1, RoundingMode::HalfUp);
        $name = $top[0]['label'] ?? 'one customer';

        return [new Insight(
            kind: $this->key(),
            severity: $share->isGreaterThanOrEqualTo(BigDecimal::of('40')) ? Insight::URGENT : Insight::NOTABLE,
            title: [
                'en' => $percent.'% of revenue comes from one customer',
                'ar' => Figures::inline(Figures::percent($percent)).' من الإيراد من عميل واحد',
            ],
            body: [
                'en' => Figures::name($name).' accounts for '.$percent.'% of revenue this period.',
                'ar' => Figures::name($top[0]['label'] ?? 'عميل واحد').' يمثّل '.Figures::inline(Figures::percent($percent))
                    .' من إيراد هذه الفترة.',
            ],
            figures: [
                'share_percent' => Figures::percent($percent),
                'customer' => $name,
                'customer_id' => $top[0]['key'],
            ],
            where: ['route' => '/customers', 'query' => ['sort' => 'revenue']],
            method: [
                'en' => 'The largest customer\'s revenue as a share of the period total, grouped by '
                    .'buying entity so branches of one company count once. Reported at '
                    .$this->at('share').'% or more.',
                'ar' => 'إيراد أكبر عميل كنسبة من إجمالي الفترة، مجمَّعاً حسب الكيان الشاري حتى '
                    .'تُحتسب فروع الشركة الواحدة مرة واحدة. يُعرض عند '
                    .Figures::inline($this->at('share').'%').' فأكثر.',
            ],
            direction: Insight::FLAT,
            companyIds: $context->companyIds,
            weight: (float) $percent->__toString(),
            // The customer, so that dismissing this one's concentration says nothing about the
            // next one's: a decision filed against the kind alone would silence all of them.
            subject: (string) $top[0]['key'],
            named: isset($top[0]['label']) ? [['kind' => 'customer', 'id' => (string) $top[0]['key'], 'name' => (string) $name]] : [],
            action: [
                'en' => 'Open sales by customer and check what share the next few customers hold. '
                    .'One large account is a risk only where nothing else would replace it.',
                'ar' => 'افتح المبيعات حسب العميل وانظر حصة العملاء التالين. فالحساب الكبير الواحد '
                    .'مخاطرة فقط حيث لا يعوّضه غيره.',
            ],
            report: ['id' => 'sales_by_customer'],
            limitations: [
                [
                    'en' => 'A share of confirmed order revenue, which says nothing about whether '
                        .'this customer pays on time.',
                    'ar' => 'حصة من إيراد الأوامر المؤكّدة، ولا تقول شيئاً عن انتظام سداد هذا '
                        .'العميل.',
                ],
                [
                    'en' => 'Grouped by buying entity, so a branch that Odoo does not link to its '
                        .'parent counts as a separate customer and this share reads low.',
                    'ar' => 'مجمَّعة حسب الكيان الشاري، فالفرع الذي لا يربطه أودو بشركته الأم يُحتسب '
                        .'عميلاً منفصلاً فتُقرأ الحصة أقل.',
                ],
            ],
        )];
    }
}
