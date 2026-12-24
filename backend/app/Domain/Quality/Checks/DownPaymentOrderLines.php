<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;
use App\Domain\Quality\KeptForItsAccount;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use App\Models\SalesOrderItem;

/**
 * Lines of an order whose quantity may be a down payment and not goods.
 *
 * What {@see DownPaymentInvoiceLines} asks of invoices, asked of orders. Odoo keeps a down payment on the
 * order as a line of its own, and once it is billed that line shows one unit invoiced.
 *
 * An order line has no answer where it was copied before Odoo was asked, or where Odoo has no such field.
 * Most of those lines are goods, and a line of goods is never a down payment
 * ({@see SalesOrderItem::mayBeADownPayment()}), so only the lines that could be one are counted here. The
 * figures that count them say they are estimates.
 */
final class DownPaymentOrderLines extends MirrorCheck implements KeptForItsAccount
{
    public function key(): string
    {
        return 'down_payment_order_lines';
    }

    public function dataset(): string
    {
        return 'sales order lines';
    }

    public function affectedMetrics(): array
    {
        return ['qty_ordered', 'qty_delivered', 'qty_invoiced', 'qty_undelivered', 'line_count'];
    }

    protected function label(): string
    {
        return 'Down payments counted on orders';
    }

    protected function labelAr(): string
    {
        return 'الدفعات المقدَّمة المحسوبة في الطلبات';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Compare the order lines with Odoo. This happens every night, and the synchronisation page '
                .'starts it at once. Odoo is asked about every line it still has, and its answer is kept on the '
                .'line. Nothing is written to Odoo, and no amount changes. Where no answer has come after a '
                .'complete comparison, this Odoo does not have the field, and the quantities stay estimates.',
            'ar' => 'طابِق بنود الطلبات مع أودو. يحدث هذا كل ليلة، وتبدؤه صفحة المزامنة في الحال. ويُسأل أودو عن كل '
                .'بند ما زال عنده، ويُحفظ جوابه مع البند. ولا يُكتب شيء إلى أودو، ولا يتغيّر أي مبلغ. وإن لم يصل '
                .'جواب بعد مطابقة كاملة فأودو هذا لا يحمل الحقل، وتبقى الكميات تقديرية.',
        ];
    }

    protected function retryAction(): ?string
    {
        return 'api.v1.admin.sync.run';
    }

    public function run(QualityScope $scope): array
    {
        if ($scope->isEmpty()) {
            return [];
        }

        $counted = SalesOrderItem::physicalQuantityPredicate('t');
        $open = $counted.' and '.SalesOrderItem::mayBeADownPayment('t');

        $rows = $scope->table('sales_order_items')
            ->leftJoin('products as dim_product', 'dim_product.id', '=', 't.product_id')
            ->whereNull('t.removed_at')
            ->whereNull('t.display_type')
            ->selectRaw("t.company_id,
                count(*) filter (where {$open}) as open_lines,
                count(distinct t.sales_order_id) filter (where {$open}) as open_orders,
                count(*) filter (where t.is_downpayment is not null) as answered,
                count(*) filter (where t.is_downpayment) as down_payments,
                coalesce(sum(abs(t.qty_invoiced)) filter (where t.is_downpayment), 0) as left_out")
            ->groupBy('t.company_id')
            ->orderBy('t.company_id')
            ->get();

        $findings = [];
        $downPayments = 0;
        $leftOut = '0';

        foreach ($rows as $row) {
            $downPayments += (int) $row->down_payments;
            $leftOut = bcadd($leftOut, (string) $row->left_out, 6);

            if ((int) $row->open_lines > 0) {
                $findings[] = $this->settledByReading($this->open($scope, $row));
            }
        }

        return $findings !== [] ? $findings : [$this->clean($this->settled($downPayments), [
            'down_payment_lines' => $downPayments,
            'quantity_excluded' => $leftOut,
        ], $this->mirrorWrittenAt($scope->connectionIds()))];
    }

    /** One company's lines that could be a down payment, with no word from Odoo. */
    private function open(QualityScope $scope, object $row): Finding
    {
        $companyId = (int) $row->company_id;
        $connectionId = $scope->connectionOf($companyId);
        $lines = (int) $row->open_lines;
        $answered = (int) $row->answered;

        $cause = $answered > 0
            ? [
                'en' => 'Other order lines of this company carry an answer, so this Odoo gives one, and these were copied before it was asked.',
                'ar' => 'وبنود أخرى في طلبات هذه الشركة تحمل جواباً، أي أن أودو هذا يجيب، وأن هذه البنود نُسخت قبل أن يُسأل.',
            ]
            : [
                'en' => 'No order line of this company carries an answer. Either all of them were copied before Odoo was asked, or this Odoo does not have the field.',
                'ar' => 'ولا بند في طلبات هذه الشركة يحمل جواباً. فإما أنها نُسخت كلها قبل أن يُسأل أودو، وإما أن أودو هذا لا يحمل الحقل.',
            ];

        return $this->unknown(
            [
                'en' => 'Odoo has not said of '.$lines.' order '.($lines === 1 ? 'line' : 'lines').' for a service, or for a product not known here, '
                    .'whether '.($lines === 1 ? 'it is' : 'they are').' a down payment. '.$cause['en'].' '
                    .($lines === 1 ? 'It is' : 'They are').' counted, and every quantity that counts '
                    .($lines === 1 ? 'it' : 'them').' is shown as an estimate. Lines of goods are not among them, because Odoo bills no '
                    .'down payment with goods. The amounts are not in doubt.',
                'ar' => 'لم يقل أودو عن '.$lines.' من بنود الطلبات، وهي لخدمة أو لمنتج غير معروف هنا، هل هي دفعة مقدَّمة. '
                    .$cause['ar'].' وهي محسوبة، وكل كمية تحسبها تُعرض على أنها تقديرية. وليست بينها بنود بضاعة، لأن أودو لا '
                    .'يفوتر دفعة مقدَّمة ببضاعة. أما المبالغ فليست موضع شك.',
            ],
            [
                'lines' => $lines,
                'documents' => (int) $row->open_orders,
                'lines_carrying_an_answer' => $answered,
            ],
            $connectionId,
            $scope->connectionName($connectionId),
            $companyId,
            $scope->companyName($companyId),
        );
    }

    /** @return array{en: string, ar: string} */
    private function settled(int $downPayments): array
    {
        return $downPayments === 0
            ? [
                'en' => 'No order line is a down payment, and none is left that could be one without Odoo having said so.',
                'ar' => 'ليس بين بنود الطلبات دفعة مقدَّمة، ولا بند يُحتمل أن يكون دفعة مقدَّمة دون أن يقول أودو ذلك.',
            ]
            : [
                'en' => $downPayments.' order '.($downPayments === 1 ? 'line is a down payment and is' : 'lines are down payments and are')
                    .' left out of every quantity. The amounts stay in every value. No line is left that could be one without Odoo having said so.',
                'ar' => ($downPayments === 1
                    ? 'بند واحد من بنود الطلبات دفعة مقدَّمة، وهو مستثنى من كل كمية، ويبقى مبلغه في كل قيمة.'
                    : $downPayments.' من بنود الطلبات دفعات مقدَّمة، وهي مستثناة من كل كمية، وتبقى مبالغها في كل قيمة.')
                    .' ولا بند آخر يُحتمل أن يكون دفعة مقدَّمة دون أن يقول أودو ذلك.',
            ];
    }
}
