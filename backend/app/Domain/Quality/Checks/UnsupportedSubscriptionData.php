<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Business\Subscriptions\SubscriptionAvailability;
use App\Domain\Quality\Finding;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use Illuminate\Support\Facades\DB;

/**
 * What the recurring-revenue figures cannot be built from, said once instead of twenty times.
 *
 * Odoo records subscriptions in four different shapes across its versions and modules, and some
 * databases record them in none. This platform discovers which shape is present rather than assuming
 * one, mirrors it where it can, and refuses every recurring figure where it cannot — V3 §17 is
 * explicit that subscription records are never invented. Each of those refusals is correct in
 * isolation and, taken together, they leave an owner looking at a page of unanswered cards with no
 * single place that says why.
 *
 * This is that place. It reports, per connection:
 *
 * - **Nothing to read.** No subscription model, no recurring plans, no contracts. Every recurring
 *   figure is unavailable and no re-import changes that; only installing the module in Odoo, or
 *   authorising an external billing system, does.
 * - **Something to read and no permission to read it.** The model is installed and the integration
 *   user cannot open it. This is the one shape where the owner holds the fix: granting that user
 *   read access in Odoo.
 * - **A shape this platform does not mirror yet.** Odoo 16's subscription model or the community
 *   contract module — discovered, named, and read through the connector interface rather than the
 *   mirror, so the figures that need mirrored history stay unavailable.
 * - **Never asked.** The connection has not been probed, so the answer is unknown rather than no.
 *
 * It also reports the one thing a mirrored source can still be short of: contracts whose recurring
 * amount Odoo never recorded. Those are counted as subscriptions and left out of every recurring
 * amount, because a contract with no price is not a contract worth nought.
 */
final class UnsupportedSubscriptionData extends MirrorCheck
{
    public function key(): string
    {
        return 'unsupported_subscription_data';
    }

    public function dataset(): string
    {
        return 'subscriptions';
    }

    public function affectedMetrics(): array
    {
        return [
            'recurring_revenue', 'annual_recurring_revenue', 'active_subscriptions',
            'subscribed_customers', 'revenue_per_subscribed_customer',
        ];
    }

    protected function label(): string
    {
        return 'Unsupported subscription data';
    }

    protected function labelAr(): string
    {
        return 'بيانات اشتراكات غير مدعومة';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Where the model exists and cannot be read, grant the integration user read '
                .'access to it in Odoo — that is the whole fix. Where no subscription model is '
                .'installed, the recurring figures stay unavailable until one is, or until an '
                .'external billing system is authorised; they are never estimated from repeated '
                .'invoices, which is not evidence of a subscription.',
            'ar' => 'حيث يوجد النموذج ولا يمكن قراءته، امنح مستخدم التكامل صلاحية قراءته في أودو — '
                .'فذلك هو الإصلاح كله. وحيث لا يوجد نموذج اشتراكات مثبَّت، تبقى الأرقام المتكررة غير '
                .'متاحة حتى يُثبَّت واحد، أو حتى يُصرَّح بنظام فوترة خارجي؛ ولا تُقدَّر أبداً من '
                .'فواتير متكررة، فذلك ليس دليلاً على اشتراك.',
        ];
    }

    protected function retryAction(): ?string
    {
        return 'api.v1.admin.sync.discover';
    }

    public function run(QualityScope $scope): array
    {
        $connections = $scope->connectionIds();

        if ($connections === []) {
            return [];
        }

        $rows = DB::table('odoo_connections')
            ->whereIn('id', $connections)
            ->select('id', 'name', 'subscription_state', 'subscription_shape', 'subscription_probed_at')
            ->get();

        $findings = [];

        foreach ($rows as $row) {
            $finding = $this->forConnection($scope, $row);

            if ($finding !== null) {
                $findings[] = $finding;
            }
        }

        $findings = array_merge($findings, $this->contractsWithoutAnAmount($scope));

        if ($findings === []) {
            $findings[] = $this->clean(
                [
                    'en' => 'Every connection in scope records subscriptions in a shape this '
                        .'platform mirrors, and every mirrored contract carries a recurring amount.',
                    'ar' => 'كل اتصال ضمن النطاق يسجّل الاشتراكات بهيئة تنسخها هذه المنصّة، وكل عقد '
                        .'منسوخ يحمل مبلغاً متكرراً.',
                ],
                ['connections_checked' => count($connections)],
                $this->mirrorWrittenAt($connections),
            );
        }

        return $findings;
    }

    private function forConnection(QualityScope $scope, object $row): ?Finding
    {
        $connectionId = (int) $row->id;
        $name = $scope->connectionName($connectionId);
        $state = (string) ($row->subscription_state ?? SubscriptionAvailability::NOT_PROBED);
        $shape = $row->subscription_shape === null ? null : (string) $row->subscription_shape;
        $verifiedAt = $row->subscription_probed_at === null ? null : (string) $row->subscription_probed_at;

        $evidence = [
            'state' => $state,
            'shape' => $shape,
            'probed_at' => self::moment($verifiedAt),
        ];

        if ($state === SubscriptionAvailability::NOT_PROBED) {
            return $this->unknown(
                [
                    'en' => 'This connection has not been asked yet whether it records '
                        .'subscriptions, so whether the recurring figures are possible is unknown '
                        .'rather than no. Discovery answers it without reading a single record.',
                    'ar' => 'لم يُسأل هذا الاتصال بعد عمّا إذا كان يسجّل الاشتراكات، فإمكانية الأرقام '
                        .'المتكررة مجهولة لا منفية. والاكتشاف يجيب عنها دون قراءة سجل واحد.',
                ],
                $evidence,
                $connectionId, $name,
            );
        }

        if ($state === SubscriptionAvailability::NOT_READABLE) {
            return $this->confirmed(
                Finding::HIGH,
                [
                    'en' => 'A subscription model is installed and cannot be read',
                    'ar' => 'نموذج اشتراكات مثبَّت ولا يمكن قراءته',
                ],
                [
                    'en' => 'Odoo has the records and the integration user is not allowed to open '
                        .'them, so every recurring figure is unavailable while the data itself '
                        .'exists. This is the one shape of this finding the owner can close '
                        .'entirely: grant that user read access in Odoo.',
                    'ar' => 'لدى أودو السجلات ومستخدم التكامل غير مسموح له بفتحها، فكل رقم متكرر غير '
                        .'متاح بينما البيانات نفسها موجودة. وهذه الهيئة الوحيدة من هذه النتيجة التي '
                        .'يستطيع المالك إغلاقها كلياً: امنح ذلك المستخدم صلاحية القراءة في أودو.',
                ],
                $evidence,
                $connectionId, $name, null, null, $verifiedAt,
            );
        }

        if ($state === SubscriptionAvailability::ABSENT) {
            return $this->warning(
                Finding::MEDIUM,
                [
                    'en' => 'This Odoo database records no subscriptions',
                    'ar' => 'لا تسجّل قاعدة بيانات أودو هذه أي اشتراكات',
                ],
                [
                    'en' => 'No subscription model, no recurring plans, no recurring contracts. '
                        .'Every recurring-revenue figure is unavailable and will stay so — repeated '
                        .'invoices are not evidence of a subscription and are never read as one. '
                        .'Installing the module in Odoo, or authorising an external billing system, '
                        .'is what makes these figures possible.',
                    'ar' => 'لا نموذج اشتراكات ولا خطط متكررة ولا عقود متكررة. وكل رقم إيراد متكرر '
                        .'غير متاح وسيبقى كذلك — فالفواتير المتكررة ليست دليلاً على اشتراك ولا '
                        .'تُقرأ كذلك أبداً. وتثبيت الوحدة في أودو، أو التصريح بنظام فوترة خارجي، هو '
                        .'ما يتيح هذه الأرقام.',
                ],
                $evidence,
                $connectionId, $name, null, null, $verifiedAt,
            );
        }

        if ($shape !== null && $shape !== SubscriptionAvailability::ORDER_FLAG) {
            return $this->warning(
                Finding::LOW,
                [
                    'en' => 'Subscriptions are recorded in a shape this platform reads but does not mirror',
                    'ar' => 'تُسجَّل الاشتراكات بهيئة تقرأها هذه المنصّة ولا تنسخها',
                ],
                [
                    'en' => 'The source was discovered and named, and its records are read through '
                        .'the connector interface rather than mirrored, so the figures that need a '
                        .'local history — movement, retention, cohorts — stay unavailable while the '
                        .'current ones answer.',
                    'ar' => 'اكتُشف المصدر وسُمّي، وتُقرأ سجلاته عبر واجهة الموصّل لا تُنسخ، فتبقى '
                        .'الأرقام التي تحتاج تاريخاً محلياً — الحركة والاحتفاظ والأفواج — غير متاحة '
                        .'بينما تجيب الأرقام الحالية.',
                ],
                $evidence,
                $connectionId, $name, null, null, $verifiedAt,
            );
        }

        return null;
    }

    /**
     * Mirrored contracts Odoo never priced.
     *
     * @return list<Finding>
     */
    private function contractsWithoutAnAmount(QualityScope $scope): array
    {
        if ($scope->isEmpty()) {
            return [];
        }

        $rows = $scope->table('sales_orders')
            ->whereNull('t.removed_at')
            ->where('t.is_subscription', true)
            ->where(function ($query): void {
                $query->whereNull('t.recurring_monthly')->orWhere('t.recurring_monthly', 0);
            })
            ->selectRaw('t.company_id, count(*) as subscriptions')
            ->groupBy('t.company_id')
            ->get();

        $findings = [];

        foreach ($rows as $row) {
            $companyId = (int) $row->company_id;
            $connectionId = $scope->connectionOf($companyId);

            $findings[] = $this->warning(
                Finding::LOW,
                [
                    'en' => $row->subscriptions.' subscription'.((int) $row->subscriptions === 1 ? '' : 's')
                        .' have no recurring amount recorded',
                    'ar' => $row->subscriptions.' اشتراكاً بلا مبلغ متكرر مسجَّل',
                ],
                [
                    'en' => 'They are counted as subscriptions and left out of every recurring '
                        .'amount, because a contract Odoo never priced is not a contract worth '
                        .'nought. A free tier, a trial and an unpriced contract look alike here, '
                        .'and the platform does not guess between them.',
                    'ar' => 'تُحسب اشتراكاتٍ وتُستبعَد من كل مبلغ متكرر، فالعقد الذي لم يسعّره أودو '
                        .'ليس عقداً قيمته صفر. والمستوى المجاني والتجربة والعقد غير المسعَّر تتشابه '
                        .'هنا، ولا تخمّن المنصّة بينها.',
                ],
                ['subscriptions' => (int) $row->subscriptions],
                $connectionId, $connectionId === null ? null : $scope->connectionName($connectionId),
                $companyId, $scope->companyName($companyId),
                $this->mirrorWrittenAt($scope->connectionIds()),
            );
        }

        return $findings;
    }
}
