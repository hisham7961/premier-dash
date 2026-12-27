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
        // Whoever does not read the payouts, or tells one without what is in it, says of no payment whether it was paid out.
        $isUnclear = "(exists (select 1 from fabric_payouts p where p.legal_entity_id = f.legal_entity_id and p.connect_source_id = f.connect_source_id and p.on_day >= f.on_day and p.gone_at is null and p.state not in ('failed','cancelled') and (not exists (select 1 from fabric_payout_items i where i.parent_id = p.id) or exists (select 1 from fabric_payout_items i where i.parent_id = p.id and i.kind = 'charge' and i.for_key is null)) and not exists (select 1 from fabric_charges c where c.legal_entity_id = p.legal_entity_id and c.connect_source_id = p.connect_source_id and c.payout_key = p.key))"
            ." or (exists (select 1 from connect_streams s where s.connect_source_id = f.connect_source_id and s.dataset = 'charges') and not exists (select 1 from connect_streams s where s.connect_source_id = f.connect_source_id and s.dataset = 'payouts' and s.is_on and s.whole_at is not null)))";
        $isOpen = "{$taken} and f.payout_key is null and not {$isPaidOut}";
        $isWaiting = "{$isOpen} and not {$isUnclear}";
        $ofRefunds = "from fabric_refunds r where r.legal_entity_id = f.legal_entity_id and r.connect_source_id = f.connect_source_id and r.gone_at is null and r.state = 'done'";
        // Where the payment does not say what was given back of it, its refunds do. One that names no payment can be of any before it.
        $givenBack = "coalesce(f.refunded, (select sum(r.amount) {$ofRefunds} and r.charge_key = f.key and r.currency = f.currency), 0)";
        $isBackUntold = "f.refunded is null and exists (select 1 {$ofRefunds} and r.charge_key is null and r.on_day >= f.on_day)";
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
            self::read('captured_with_fee', ['en' => 'Taken where the fee is told', 'ar' => 'محصّل ذُكرت رسومه'], [
                'en' => 'What was taken by payments of which the payment company says what it kept.',
                'ar' => 'ما سُحب بمدفوعات تذكر شركة الدفع ما احتفظت به منها.',
            ], $charges, ValueType::MONEY, "coalesce(sum({$amount}) filter (where {$taken} and f.fee is not null), 0)", $noAmount + ['taxBasis' => 'gross']),
            self::ratio('payment_fee_rate', ['en' => 'Fees out of what was taken', 'ar' => 'نسبة الرسوم من المحصّل'], [
                'en' => 'What the payment companies keep of every hundred they take, over payments whose fee is told.',
                'ar' => 'ما تحتفظ به شركات الدفع من كل مئة تسحبها، على المدفوعات التي ذُكرت رسومها.',
            ], $charges, ValueType::PERCENT, ['payment_fees', 'captured_with_fee'], ['higherIsBetter' => false]),
            self::read('payments_not_settled', ['en' => 'Taken and in no payout yet', 'ar' => 'محصّل لم يدخل في أي تحويل بعد'], [
                'en' => 'What was taken in these days and stands in no payout the payment company told of, after what was given back and after fees where they are told. A payment of which nobody says whether it was paid out is not in it.',
                'ar' => 'ما سُحب في هذه الأيام ولم يُذكر في أي تحويل من شركة الدفع، بعد ما أُعيد وبعد الرسوم حيث ذُكرت. ولا تدخل فيه دفعة لا يذكر أحد هل حُوّلت.',
            ], $charges, ValueType::MONEY, "sum({$amount} - {$givenBack} - coalesce(f.fee, 0) - coalesce(f.fee_tax, 0)) filter (where {$isWaiting})", self::unlessUntold('fee', "count(*) filter (where {$isWaiting} and f.fee is null)", "count(*) filter (where {$isOpen})", [
                'settled' => "count(*) filter (where {$isOpen} and {$isUnclear})",
            ], ['given_back' => "count(*) filter (where {$isWaiting} and {$isBackUntold})"]) + ['higherIsBetter' => false]),
            self::read('payments_only_held', ['en' => 'Held on cards and not taken', 'ar' => 'محجوز على البطاقات ولم يُسحب'], [
                'en' => 'Payments that were only allowed. Nothing was taken yet, and what is not taken in time is released.',
                'ar' => 'مدفوعات سُمح بها فقط. لم يُسحب منها شيء بعد، وما لا يُسحب في وقته يُلغى حجزه.',
            ], $charges, ValueType::MONEY, "sum(f.amount) filter (where f.state = 'authorised')", ['taxBasis' => 'gross']),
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
            self::read('disputes_waiting', ['en' => 'Still disputed', 'ar' => 'اعتراضات لم تُحسم'], [
                'en' => 'What the disputes come to that nobody decided yet. The payment company mostly keeps this money back until then.',
                'ar' => 'قيمة الاعتراضات التي لم يُبتّ فيها بعد. وتحتجز شركة الدفع هذا المبلغ غالباً حتى ذلك الحين.',
            ], ToldSources::DISPUTES, ValueType::MONEY, "sum(f.amount) filter (where f.state in ('open','in_review'))", ['higherIsBetter' => false]),
            self::read('disputes_recovered', ['en' => 'Came back from disputes', 'ar' => 'المسترد من الاعتراضات'], [
                'en' => 'What came back to the company of disputed payments, where the payment company tells it.',
                'ar' => 'ما عاد إلى الشركة من المدفوعات المعترض عليها، حيث تذكره شركة الدفع.',
            ], ToldSources::DISPUTES, ValueType::MONEY, 'sum(f.recovered)', self::unlessUntold('recovered', "count(*) filter (where f.recovered is null and f.state in ('won','lost'))", "count(*) filter (where f.state in ('won','lost'))")),
            self::read('dispute_fees', ['en' => 'Fees of disputes', 'ar' => 'رسوم الاعتراضات'], [
                'en' => 'What the payment companies charge for each dispute, won or lost.',
                'ar' => 'ما تتقاضاه شركات الدفع عن كل اعتراض، كُسب أم خُسر.',
            ], ToldSources::DISPUTES, ValueType::MONEY, 'sum(f.fee)', self::unlessUntold('fee', 'count(*) filter (where f.fee is null)', 'count(*)') + ['higherIsBetter' => false]),
            self::read('disputes_lost', ['en' => 'Lost to disputes', 'ar' => 'خسائر الاعتراضات'], [
                'en' => 'What was lost with the disputes the company lost, less what came back of it, and with their fees where they are told.',
                'ar' => 'ما خسرته الشركة في الاعتراضات التي لم تكسبها، بعد خصم ما استُرد، ومع رسومها حيث ذُكرت.',
            ], ToldSources::DISPUTES, ValueType::MONEY, "sum(f.amount + coalesce(f.fee, 0) - coalesce(f.recovered, 0)) filter (where f.state = 'lost')", ['higherIsBetter' => false]),
        ];
    }
}
