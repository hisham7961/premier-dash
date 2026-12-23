<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Odoo\ModelRegistry;
use App\Domain\Quality\Finding;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use Illuminate\Support\Facades\DB;

/**
 * Models this platform reads that the connected database does not have, or will not show.
 *
 * Odoo is modular, so a missing model is usually a module nobody installed rather than a fault. The
 * accounting models are absent on a database with no accounting, the subscription plan model on one
 * with no subscription module, the stock models on a business that holds no stock. None of that is
 * a defect, and calling it one would fill an owner's quality page with findings about features they
 * have deliberately not bought.
 *
 * What it *is*, and what this check exists to publish, is the reason a set of figures will never
 * appear. A screen that silently renders no gross margin because `account.move.line` is not
 * installed has not told the owner anything; this names the model, names the figures, and says the
 * module is the cause.
 *
 * **Three outcomes, kept apart.** A model Odoo confirms is absent is a warning with the figures it
 * costs. A model present but refused to the integration user is more serious — the data is there
 * and the platform may not read it, which is a permission to fix rather than a module to install.
 * A model nobody has probed is unknown, because an unasked question is not an answer.
 */
final class MissingModels extends MirrorCheck
{
    /**
     * What each model's absence costs, so a finding can name figures rather than a table name.
     *
     * Deliberately partial: a model with no entry here reports no affected metrics rather than a
     * guessed list, because a wrong list is worse than a short one.
     *
     * @var array<string, list<string>>
     */
    private const COSTS = [
        'account.move' => ['invoiced_revenue', 'invoice_count', 'outstanding_balance', 'collection_rate'],
        'account.move.line' => ['ledger_revenue', 'operating_expenses', 'unclassified_expenses', 'gross_profit', 'operating_profit', 'expense_to_revenue'],
        'account.payment' => ['collections', 'payment_count', 'average_payment', 'settled_amount'],
        'account.tax' => ['tax_collected', 'tax_paid', 'tax_net', 'taxable_base'],
        'sale.order' => ['revenue', 'order_count', 'average_order_value', 'customer_count'],
        'sale.order.line' => ['revenue', 'qty_ordered', 'gross_profit', 'discount_amount'],
        'purchase.order' => ['purchase_cost', 'purchase_order_count', 'supplier_count'],
        'purchase.order.line' => ['purchase_cost', 'purchase_qty_ordered', 'average_purchase_price'],
        'stock.quant' => ['stock_quantity', 'inventory_value', 'available_quantity'],
        'stock.move' => ['inventory_turnover', 'returned_goods_qty'],
        'stock.picking' => ['deliveries_due', 'delivery_on_time_rate', 'receipts_due'],
        'sale.subscription.plan' => ['recurring_revenue', 'annual_recurring_revenue', 'active_subscriptions'],
        'res.currency.rate' => ['revenue', 'invoiced_revenue', 'inventory_value'],
    ];

    public function key(): string
    {
        return 'missing_models';
    }

    public function dataset(): string
    {
        return 'Odoo models';
    }

    public function affectedMetrics(): array
    {
        // Per finding rather than per check: which figures are lost depends on which model is gone.
        return [];
    }

    protected function label(): string
    {
        return 'Missing models';
    }

    protected function labelAr(): string
    {
        return 'نماذج ناقصة';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Install the Odoo module that provides the model if the figures it carries are '
                .'wanted. Where the model exists but is refused, grant the integration user read '
                .'access to it in Odoo — nothing is changed in Odoo from here.',
            'ar' => 'ثبّت وحدة أودو التي توفّر النموذج إن كانت الأرقام التي يحملها مطلوبة. وحيث '
                .'يوجد النموذج ويُرفض، امنح مستخدم التكامل صلاحية القراءة عليه داخل أودو — فلا شيء '
                .'يُغيَّر في أودو من هنا.',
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

        // Probe-tier models are read once by the version check and mirror nothing, so their
        // absence costs no figure and belongs on no quality page. Nor does the absence of one the
        // account may do without: the audit check that reads it says there why it could not.
        $mirrored = array_values(array_filter(
            array_keys(ModelRegistry::all()),
            static fn (string $model): bool => (ModelRegistry::get($model)['tier'] ?? 'probe') !== 'probe'
                && ! ModelRegistry::mayBeLeftOut($model),
        ));

        $findings = [];

        foreach ($connections as $connectionId) {
            $rows = DB::table('odoo_capabilities')
                ->where('odoo_connection_id', $connectionId)
                ->whereIn('model', $mirrored)
                ->get()
                ->keyBy('model');

            $probed = 0;
            $present = 0;
            $lacking = 0;

            foreach ($mirrored as $model) {
                $row = $rows->get($model);

                if ($row === null) {
                    continue;
                }

                if (! $row->available && ModelRegistry::mayBeAbsent($model)) {
                    // Asked, and a healthy account may have no such model.
                    $lacking++;

                    continue;
                }

                $probed++;

                if ((bool) $row->available && (bool) $row->readable) {
                    $present++;

                    continue;
                }

                $metrics = self::COSTS[$model] ?? [];
                $costs = $metrics === []
                    ? ''
                    : ' The figures that need it — '.implode(', ', $metrics).' — are reported '
                        .'unavailable rather than as nought.';
                $costsAr = $metrics === []
                    ? ''
                    : ' والأرقام التي تحتاجه — '.implode('، ', $metrics).' — تُعرض غير متاحة لا أصفاراً.';

                $findings[] = (bool) $row->available
                    ? $this->confirmed(
                        Finding::HIGH,
                        [
                            'en' => 'Odoo has '.$model.' and will not show it to this connection',
                            'ar' => 'لدى أودو '.$model.' ولا يُظهره لهذا الاتصال',
                        ],
                        [
                            'en' => 'The model exists on this database and the integration user was '
                                .'refused read access to it. That is a permission in Odoo, not a '
                                .'missing module.'.$costs,
                            'ar' => 'النموذج موجود في قاعدة البيانات هذه، ورُفض وصول مستخدم التكامل '
                                .'للقراءة عليه. وذلك صلاحية داخل أودو لا وحدة ناقصة.'.$costsAr,
                        ],
                        ['model' => $model, 'available' => true, 'readable' => false, 'notes' => $row->notes],
                        $connectionId, $scope->connectionName($connectionId), null, null,
                        $row->probed_at === null ? null : (string) $row->probed_at,
                    )->withMetrics($metrics)
                    : $this->warning(
                        Finding::MEDIUM,
                        [
                            'en' => $model.' is not installed on this database',
                            'ar' => $model.' غير مثبَّت في قاعدة البيانات هذه',
                        ],
                        [
                            'en' => 'Usually a module nobody installed rather than a fault, which is '
                                .'why this is a warning.'.$costs,
                            'ar' => 'غالباً وحدة لم يثبّتها أحد لا عطلاً، ولهذا هو تحذير.'.$costsAr,
                        ],
                        ['model' => $model, 'available' => false, 'readable' => false, 'notes' => $row->notes],
                        $connectionId, $scope->connectionName($connectionId), null, null,
                        $row->probed_at === null ? null : (string) $row->probed_at,
                    )->withMetrics($metrics);
            }

            $unprobed = count($mirrored) - $probed - $lacking;

            if ($unprobed > 0) {
                $findings[] = $this->unknown(
                    [
                        'en' => $unprobed.' of the '.count($mirrored).' models this platform reads '
                            .'have never been probed on this connection, so whether they exist is '
                            .'not known. Run capability discovery to find out.',
                        'ar' => $unprobed.' من أصل '.count($mirrored).' نموذجاً تقرؤها هذه المنصة لم '
                            .'تُفحص قط على هذا الاتصال، فليس معلوماً أموجودة هي. شغّل اكتشاف القدرات لمعرفة ذلك.',
                    ],
                    ['models_unprobed' => $unprobed, 'models_read' => count($mirrored)],
                    $connectionId,
                    $scope->connectionName($connectionId),
                );
            }

            if ($present > 0 && $present === $probed) {
                $findings[] = $this->clean(
                    [
                        'en' => 'Of the models asked about, the '.$present.' this account needs are installed and readable.',
                        'ar' => 'مما فُحص من النماذج، كل ما يحتاجه هذا الحساب، وعدده '.$present.'، مثبَّت وقابل للقراءة.',
                    ],
                    ['models_present' => $present],
                    (string) $rows->max('probed_at'),
                );
            }
        }

        return $findings;
    }
}
