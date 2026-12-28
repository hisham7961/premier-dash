<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Metrics;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Intelligence\ValueType;

/** What the payers say they sent, and what the bank says came. The two are never one figure. */
final class OfPayoutsAndBank implements MetricsOfAnArea
{
    use Defines;

    private const PERMISSION = Permissions::ENTERPRISE_VIEW_TREASURY;

    private const GROUP = 'bank';

    private const RECORDS = 'told_facts';

    public static function all(): array
    {
        $payouts = ToldSources::PAYOUTS;
        $bank = ToldSources::MOVEMENTS;
        $atTheBank = ['alsoNeeds' => [Permissions::FINANCE_VIEW_BANK_BALANCES]];
        $holds = "f.state = 'booked' and f.reverses_key is null";
        // A bank may leave a movement as booked and take it back, whole or in part, with one that names it.
        $left = '(f.amount + coalesce((select sum(back.amount) from fabric_movements as back where back.connect_source_id = f.connect_source_id and back.legal_entity_id = f.legal_entity_id
            and back.reverses_key = f.key and back.currency = f.currency and back.state = \'booked\' and back.gone_at is null), 0))';

        return [
            self::read('settled', ['en' => 'Settled by the payers', 'ar' => 'المسوّى من المزوّدين'], [
                'en' => 'Payouts that payment companies, marketplaces and carriers call paid. It is their word: whether it arrived is told by the bank alone, under another name.',
                'ar' => 'التحويلات التي تذكر شركات الدفع والأسواق وشركات التوصيل أنها دُفعت. وهذا قولها هي، أما وصولها فيذكره البنك وحده باسم آخر.',
            ], $payouts, ValueType::MONEY, "sum(f.amount) filter (where f.state = 'paid')"),
            self::read('payouts_paid', ['en' => 'Payouts paid', 'ar' => 'عدد التحويلات المدفوعة'], [
                'en' => 'How many payouts the payers call paid.', 'ar' => 'عدد التحويلات التي يذكر المزوّدون أنها دُفعت.',
            ], $payouts, ValueType::COUNT, "count(*) filter (where f.state = 'paid')"),
            self::read('payouts_coming', ['en' => 'Payouts on their way', 'ar' => 'تحويلات في الطريق'], [
                'en' => 'Payouts that are planned or were sent and are not called paid yet.', 'ar' => 'التحويلات المخططة أو المرسلة التي لم يُذكر أنها دُفعت بعد.',
            ], $payouts, ValueType::MONEY, "sum(f.amount) filter (where f.state in ('planned','on_the_way'))"),
            self::read('payouts_held', ['en' => 'Payouts held or failed', 'ar' => 'تحويلات محجوزة أو فاشلة'], [
                'en' => 'Payouts the payer holds back or could not carry out.', 'ar' => 'التحويلات التي يحجزها المزوّد أو تعذّر عليه تنفيذها.',
            ], $payouts, ValueType::MONEY, "sum(f.amount) filter (where f.state in ('held','failed'))", ['higherIsBetter' => false]),
            self::read('payout_fees', ['en' => 'Kept from payouts', 'ar' => 'المقتطع من التحويلات'], [
                'en' => 'The fees a payout itself names as kept from it. They are the fees of the payments in it once more, not further ones.',
                'ar' => 'الرسوم التي يذكر التحويل نفسه أنها اقتُطعت منه. وهي رسوم المدفوعات التي فيه مرة أخرى وليست رسوماً إضافية.',
            ], $payouts, ValueType::MONEY, "sum(f.fees) filter (where f.state not in ('failed','cancelled'))", self::unlessUntold('amount', "count(*) filter (where f.state not in ('failed','cancelled') and f.fees is null)", "count(*) filter (where f.state not in ('failed','cancelled'))") + ['higherIsBetter' => false]),
            self::read('payout_parts', ['en' => 'What payouts are made of', 'ar' => 'مكوّنات التحويلات'], [
                'en' => 'The items of the payouts with the sign the payer gives them. Divided by kind it shows what was added and what was taken off.',
                'ar' => 'بنود التحويلات بالإشارة التي يعطيها المزوّد. وعند تقسيمها حسب النوع تُظهر ما أُضيف وما خُصم.',
            ], ToldSources::PAYOUT_ITEMS, ValueType::MONEY, 'sum(f.amount)'),
            self::read('received', ['en' => 'Received at the bank', 'ar' => 'الوارد إلى البنك'], [
                'en' => 'What the bank booked as coming in, whoever sent it. A transfer between two accounts of the company comes in at one of them and is among it.',
                'ar' => 'ما قيّده البنك وارداً، أياً كان مرسله. والتحويل بين حسابين للشركة نفسها يرد إلى أحدهما ويدخل فيه.',
            ], $bank, ValueType::MONEY, "sum({$left}) filter (where {$holds} and f.amount > 0)", $atTheBank),
            self::read('received_from_payouts', ['en' => 'Received from payouts', 'ar' => 'الوارد من التحويلات'], [
                'en' => 'What the bank itself calls the payout of a payment company, a marketplace or a carrier. A payout the bank writes down as a plain transfer is not in it.',
                'ar' => 'ما يصفه البنك نفسه بأنه تحويل من شركة دفع أو سوق أو شركة توصيل. ولا يدخل فيه ما قيّده البنك تحويلاً عادياً.',
            ], $bank, ValueType::MONEY, "sum({$left}) filter (where {$holds} and f.amount > 0 and f.kind = 'payout')", $atTheBank),
            self::read('paid_from_bank', ['en' => 'Paid out of the bank', 'ar' => 'الصادر من البنك'], [
                'en' => 'What the bank booked as going out.', 'ar' => 'ما قيّده البنك صادراً.',
            ], $bank, ValueType::MONEY, "sum(-{$left}) filter (where {$holds} and f.amount < 0)", $atTheBank + ['higherIsBetter' => false]),
            self::read('bank_net', ['en' => 'Net movement at the bank', 'ar' => 'صافي حركة البنك'], [
                'en' => 'In less out, with every reversal beside what it reverses.', 'ar' => 'الوارد ناقص الصادر، وكل عكس إلى جانب ما عكسه.',
            ], $bank, ValueType::MONEY, 'sum(f.amount)', $atTheBank),
            self::read('bank_fees', ['en' => 'Fees of the bank', 'ar' => 'رسوم البنك'], [
                'en' => 'What the bank booked as its own fees.', 'ar' => 'ما قيّده البنك رسوماً له.',
            ], $bank, ValueType::MONEY, "sum(-{$left}) filter (where {$holds} and f.kind = 'fee')", $atTheBank + ['higherIsBetter' => false]),
        ];
    }
}
