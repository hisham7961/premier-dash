<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Metrics;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Intelligence\ValueType;

/** What was paid, as whoever took the payment tells it. Taken is not settled, and settled has not reached the bank. */
final class OfMoneyTaken implements MetricsOfAnArea
{
    use Defines;

    private const PERMISSION = Permissions::ENTERPRISE_VIEW_TREASURY;

    private const GROUP = 'gateways';

    private const RECORDS = 'told_facts';

    public static function all(): array
    {
        $charges = ToldSources::CHARGES;
        $taken = "f.state in ('captured','partly_captured')";
        // Most payment companies name the payout on the payment nowhere and list the payments with the payout instead.
        $isPaidOut = "exists (select 1 from fabric_payout_items i join fabric_payouts p on p.id = i.parent_id where i.legal_entity_id = f.legal_entity_id and i.for_key = f.key and i.connect_source_id = f.connect_source_id and i.for_kind = 'charge' and i.kind = 'charge' and p.state not in ('failed','cancelled'))";
        $count = "count(*) filter (where {$taken})";
        // Taken whole is the whole amount, where only that is told. Taken in part without saying how much is not known.
        $amount = "coalesce(f.captured, case when f.state = 'captured' then f.amount end)";
        $noFee = self::unlessUntold('fee', "count(*) filter (where {$taken} and f.fee is null)", $count);
        $noAmount = self::unlessUntold('amount', "count(*) filter (where {$taken} and {$amount} is null)", $count);

        return [
            self::read('captured', ['en' => 'Taken from customers', 'ar' => 'المحصّل من العملاء عبر مزوّدي الدفع'], [
                'en' => 'What the payment companies say they took from customers, before what was given back and before their fees. It has not reached the bank by that.',
                'ar' => 'ما تذكر شركات الدفع أنها سحبته من العملاء، قبل ما أُعيد وقبل رسومها. ولا يعني ذلك أنه وصل إلى البنك.',
            ], $charges, ValueType::MONEY, "sum({$amount}) filter (where {$taken})", $noAmount + ['taxBasis' => 'gross']),
            self::read('payments_taken', ['en' => 'Payments taken', 'ar' => 'عدد المدفوعات المستلمة'], [
                'en' => 'How many payments were taken, whole or in part.',
                'ar' => 'عدد المدفوعات التي سُحبت كلياً أو جزئياً.',
            ], $charges, ValueType::COUNT, $count),
            self::read('payments_tried', ['en' => 'Payments tried', 'ar' => 'محاولات الدفع'], [
                'en' => 'Every payment a customer tried, those that failed among them.',
                'ar' => 'كل دفعة حاولها عميل، بما فيها ما فشل.',
            ], $charges, ValueType::COUNT, 'count(*)'),
            self::read('payments_failed', ['en' => 'Payments that failed', 'ar' => 'مدفوعات فشلت'], [
                'en' => 'Payments that were refused or broke off.',
                'ar' => 'المدفوعات التي رُفضت أو انقطعت.',
            ], $charges, ValueType::COUNT, "count(*) filter (where f.state = 'failed')", ['higherIsBetter' => false]),
            self::ratio('payment_failure_rate', ['en' => 'Share of payments that failed', 'ar' => 'نسبة المدفوعات الفاشلة'], [
                'en' => 'Failed payments out of every hundred tried.',
                'ar' => 'المدفوعات الفاشلة من كل مئة محاولة.',
            ], $charges, ValueType::PERCENT, ['payments_failed', 'payments_tried'], ['higherIsBetter' => false]),
            self::read('payment_fees', ['en' => 'Fees of taking payments', 'ar' => 'رسوم تحصيل المدفوعات'], [
                'en' => 'What the payment companies keep of each payment, with the tax on their fee.',
                'ar' => 'ما تحتفظ به شركات الدفع من كل دفعة، مع الضريبة على رسومها.',
            ], $charges, ValueType::MONEY, "sum(f.fee + coalesce(f.fee_tax, 0)) filter (where {$taken})", $noFee + ['higherIsBetter' => false]),
            self::ratio('payment_fee_rate', ['en' => 'Fees out of what was taken', 'ar' => 'نسبة الرسوم من المحصّل'], [
                'en' => 'What the payment companies keep of every hundred they take.',
                'ar' => 'ما تحتفظ به شركات الدفع من كل مئة تسحبها.',
            ], $charges, ValueType::PERCENT, ['payment_fees', 'captured'], ['higherIsBetter' => false]),
            self::read('payments_not_settled', ['en' => 'Taken and in no payout yet', 'ar' => 'محصّل لم يدخل في أي تحويل بعد'], [
                'en' => 'What was taken in these days and stands in no payout the payment company told of, after what was given back and after fees where they are told.',
                'ar' => 'ما سُحب في هذه الأيام ولم يُذكر في أي تحويل من شركة الدفع، بعد ما أُعيد وبعد الرسوم حيث ذُكرت.',
            ], $charges, ValueType::MONEY, "sum({$amount} - coalesce(f.refunded, 0) - coalesce(f.fee, 0) - coalesce(f.fee_tax, 0)) filter (where {$taken} and f.payout_key is null and not {$isPaidOut})", $noFee + ['higherIsBetter' => false]),
            self::read('payments_refunded', ['en' => 'Given back to customers', 'ar' => 'المعاد إلى العملاء'], [
                'en' => 'What the payment companies paid back, on the day they did. The payment itself is mostly of an earlier day.',
                'ar' => 'ما أعادته شركات الدفع إلى العملاء، بيوم الإعادة. أما الدفعة نفسها فغالباً من يوم سابق.',
            ], ToldSources::CHARGE_REFUNDS, ValueType::MONEY, "sum(f.amount) filter (where f.state = 'done')", ['higherIsBetter' => false, 'taxBasis' => 'gross']),
            self::read('payment_refunds', ['en' => 'Refunds paid', 'ar' => 'عدد المبالغ المعادة'], [
                'en' => 'How many refunds the payment companies paid.',
                'ar' => 'عدد مرات الإعادة التي نفّذتها شركات الدفع.',
            ], ToldSources::CHARGE_REFUNDS, ValueType::COUNT, "count(*) filter (where f.state = 'done')", ['higherIsBetter' => false]),
            self::read('disputes_opened', ['en' => 'Payments disputed', 'ar' => 'مدفوعات مُعترض عليها'], [
                'en' => 'Payments a customer disputed with their bank, however it ended.',
                'ar' => 'المدفوعات التي اعترض عليها العملاء لدى بنوكهم، أياً كانت النتيجة.',
            ], ToldSources::DISPUTES, ValueType::COUNT, 'count(*)', ['higherIsBetter' => false]),
            self::read('disputed_amount', ['en' => 'Amount disputed', 'ar' => 'قيمة المدفوعات المعترض عليها'], [
                'en' => 'What the disputed payments come to, won and lost ones alike.',
                'ar' => 'ما تبلغه المدفوعات المعترض عليها، ما كُسب منها وما خُسر.',
            ], ToldSources::DISPUTES, ValueType::MONEY, 'sum(f.amount)', ['higherIsBetter' => false]),
            self::read('disputes_lost', ['en' => 'Lost to disputes', 'ar' => 'خسائر الاعتراضات'], [
                'en' => 'What was lost with the disputes the company lost, less what came back of it, and with their fees where they are told.',
                'ar' => 'ما خسرته الشركة في الاعتراضات التي لم تكسبها، بعد خصم ما استُرد، ومع رسومها حيث ذُكرت.',
            ], ToldSources::DISPUTES, ValueType::MONEY, "sum(f.amount + coalesce(f.fee, 0) - coalesce(f.recovered, 0)) filter (where f.state = 'lost')", ['higherIsBetter' => false]),
        ];
    }
}
