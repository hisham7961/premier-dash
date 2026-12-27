<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Metrics;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Aggregation;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Intelligence\ValueType;

/** What the carriers brought, what they brought back, the cash they took, and stock that stands with somebody else. */
final class OfParcels implements MetricsOfAnArea
{
    use Defines;

    private const PERMISSION = Permissions::ENTERPRISE_VIEW_SUPPLY;

    private const GROUP = 'parcels';

    private const RECORDS = 'told_facts';

    public static function all(): array
    {
        $parcels = ToldSources::PARCELS;
        $worse = ['higherIsBetter' => false];
        $there = "f.state = 'delivered'";
        $from = 'coalesce(f.picked_at, f.made_at)';
        $timed = "{$there} and f.delivered_at is not null and {$from} is not null";
        $cash = ['permission' => Permissions::ENTERPRISE_VIEW_TREASURY];
        $standing = ['aggregation' => Aggregation::SEMI_ADDITIVE];

        return [
            self::read('parcels_sent', ['en' => 'Parcels sent', 'ar' => 'الطرود المرسلة'], [
                'en' => 'Parcels made for customers, whatever became of them. Cancelled ones are not among them.', 'ar' => 'الطرود التي أُنشئت للعملاء أياً كان مصيرها، دون الملغى منها.',
            ], $parcels, ValueType::COUNT, 'count(*)'),
            self::read('parcels_delivered', ['en' => 'Parcels delivered', 'ar' => 'الطرود المسلّمة'], [
                'en' => 'Parcels of these days that reached the customer.', 'ar' => 'طرود هذه الأيام التي وصلت إلى العميل.',
            ], $parcels, ValueType::COUNT, "count(*) filter (where {$there})"),
            self::ratio('parcel_delivery_rate', ['en' => 'Share of parcels delivered', 'ar' => 'نسبة الطرود المسلّمة'], [
                'en' => 'Delivered out of every hundred sent. Parcels of the last days are still on their way and lower it.', 'ar' => 'المسلّم من كل مئة طرد مرسل. وطرود الأيام الأخيرة ما زالت في الطريق فتخفّضه.',
            ], $parcels, ValueType::PERCENT, ['parcels_delivered', 'parcels_sent']),
            self::read('parcels_first_try', ['en' => 'Delivered at the first try', 'ar' => 'مسلّمة من المحاولة الأولى'], [
                'en' => 'Delivered parcels whose carrier says it took one try.', 'ar' => 'الطرود المسلّمة التي تذكر شركة التوصيل أنها احتاجت محاولة واحدة.',
            ], $parcels, ValueType::COUNT, "count(*) filter (where {$there} and f.tries = 1)"),
            self::read('parcels_tries_told', ['en' => 'Delivered parcels whose tries are told', 'ar' => 'طرود مسلّمة ذُكر عدد محاولاتها'], [
                'en' => 'Delivered parcels whose carrier says how many tries it took.', 'ar' => 'الطرود المسلّمة التي تذكر شركة التوصيل عدد محاولاتها.',
            ], $parcels, ValueType::COUNT, "count(*) filter (where {$there} and f.tries is not null)"),
            self::ratio('parcel_first_try_rate', ['en' => 'Share delivered at the first try', 'ar' => 'نسبة التسليم من المحاولة الأولى'], [
                'en' => 'Out of every hundred delivered parcels whose tries are told.', 'ar' => 'من كل مئة طرد مسلّم ذُكر عدد محاولاته.',
            ], $parcels, ValueType::PERCENT, ['parcels_first_try', 'parcels_tries_told']),
            self::read('parcels_timed', ['en' => 'Delivered parcels whose days are told', 'ar' => 'طرود مسلّمة ذُكرت مدتها'], [
                'en' => 'Delivered parcels that say when they set out and when they arrived.', 'ar' => 'الطرود المسلّمة التي تذكر وقت خروجها ووقت وصولها.',
            ], $parcels, ValueType::COUNT, "count(*) filter (where {$timed})"),
            self::read('parcel_days', ['en' => 'Days parcels were on the way', 'ar' => 'مجموع أيام الطرود في الطريق'], [
                'en' => 'From being picked up, or made where that is not told, to being delivered, over all delivered parcels.', 'ar' => 'من الاستلام، أو من الإنشاء حيث لم يُذكر الاستلام، إلى التسليم، لكل الطرود المسلّمة.',
            ], $parcels, ValueType::DECIMAL, "coalesce(round((sum(extract(epoch from (f.delivered_at - {$from}))) filter (where {$timed})) / 86400, 4), 0)", $worse),
            self::ratio('average_parcel_days', ['en' => 'Days on the way', 'ar' => 'متوسط أيام التوصيل'], [
                'en' => 'How many days a delivered parcel was on the way.', 'ar' => 'كم يوماً بقي الطرد المسلّم في الطريق.',
            ], $parcels, ValueType::DECIMAL, ['parcel_days', 'parcels_timed'], $worse),
            self::read('parcels_returned', ['en' => 'Parcels that came back', 'ar' => 'الطرود العائدة'], [
                'en' => 'Parcels that never reached the customer and came back or are on their way back.', 'ar' => 'الطرود التي لم تصل إلى العميل وعادت أو هي في طريق العودة.',
            ], $parcels, ValueType::COUNT, "count(*) filter (where f.state in ('returning','returned'))", $worse),
            self::ratio('parcel_return_rate', ['en' => 'Share of parcels that came back', 'ar' => 'نسبة الطرود العائدة'], [
                'en' => 'Came back out of every hundred sent.', 'ar' => 'العائد من كل مئة طرد مرسل.',
            ], $parcels, ValueType::PERCENT, ['parcels_returned', 'parcels_sent'], $worse),
            self::read('parcels_lost', ['en' => 'Parcels lost', 'ar' => 'الطرود المفقودة'], [
                'en' => 'Parcels the carrier calls lost.', 'ar' => 'الطرود التي تذكر شركة التوصيل أنها فُقدت.',
            ], $parcels, ValueType::COUNT, "count(*) filter (where f.state = 'lost')", $worse),
            self::read('parcel_cost', ['en' => 'Charged by the carriers', 'ar' => 'ما تتقاضاه شركات التوصيل'], [
                'en' => 'What the carriers charge for these parcels. What the customer paid for delivery is another figure.', 'ar' => 'ما تتقاضاه شركات التوصيل عن هذه الطرود. أما ما دفعه العميل مقابل التوصيل فرقم آخر.',
            ], $parcels, ValueType::MONEY, 'sum(f.price)', self::unlessUntold('price', 'count(*) filter (where f.price is null)', 'count(*)') + $worse),
            self::read('parcels_priced', ['en' => 'Parcels whose price is told', 'ar' => 'طرود ذُكر سعر توصيلها'], [
                'en' => 'Parcels of which the carrier says what it charges.', 'ar' => 'الطرود التي تذكر شركة التوصيل ما تتقاضاه عنها.',
            ], $parcels, ValueType::COUNT, 'count(f.price)'),
            self::ratio('average_parcel_cost', ['en' => 'Cost of a parcel', 'ar' => 'تكلفة الطرد'], [
                'en' => 'What the carriers charge for one parcel, over those whose price is told.', 'ar' => 'ما تتقاضاه شركات التوصيل عن الطرد الواحد، على الطرود التي ذُكر سعرها.',
            ], $parcels, ValueType::MONEY, ['parcel_cost', 'parcels_priced'], $worse),
            self::read('cod_to_collect', ['en' => 'Cash due at the door', 'ar' => 'نقد مستحق عند التسليم'], [
                'en' => 'Cash the parcels of these days are to bring. Those that came back or were lost bring none and are not in it.', 'ar' => 'النقد الذي على طرود هذه الأيام تحصيله. ولا يدخل فيه ما عاد أو فُقد لأنه لا يجلب شيئاً.',
            ], ToldSources::PARCEL_CASH, ValueType::MONEY, "sum(f.cod_amount) filter (where f.state not in ('returning','returned','lost'))", $cash),
            self::read('cod_collected', ['en' => 'Cash the carriers took', 'ar' => 'نقد حصّلته شركات التوصيل'], [
                'en' => 'Cash the carriers say they took from customers at the door.', 'ar' => 'النقد الذي تذكر شركات التوصيل أنها استلمته من العملاء عند التسليم.',
            ], ToldSources::PARCEL_CASH, ValueType::MONEY, 'sum(f.cod_amount) filter (where f.cod_collected_at is not null)', $cash),
            self::read('cod_handed_over', ['en' => 'Cash handed over by the carriers', 'ar' => 'نقد سلّمته شركات التوصيل'], [
                'en' => 'Cash that stands in a payout the carrier names. Whether that payout arrived is told by the bank.', 'ar' => 'النقد الداخل في تحويل تذكره شركة التوصيل. أما وصول التحويل فيذكره البنك.',
            ], ToldSources::PARCEL_CASH, ValueType::MONEY, 'sum(f.cod_amount) filter (where f.cod_payout_key is not null)', $cash),
            self::read('cod_with_carriers', ['en' => 'Cash still with the carriers', 'ar' => 'نقد ما زال لدى شركات التوصيل'], [
                'en' => 'Cash that was taken at the door and stands in no payout.', 'ar' => 'النقد الذي استُلم عند التسليم ولم يدخل في أي تحويل.',
            ], ToldSources::PARCEL_CASH, ValueType::MONEY, 'sum(f.cod_amount) filter (where f.cod_collected_at is not null and f.cod_payout_key is null)', $cash + $worse),
            self::read('stock_with_others', ['en' => 'Pieces with others', 'ar' => 'قطع لدى الغير'], [
                'en' => 'Pieces on hand on the last day each connected warehouse, carrier, marketplace or store told of. It is their count and may be the same goods the books hold too.',
                'ar' => 'القطع الموجودة في آخر يوم ذكره كل مستودع أو شركة توصيل أو سوق أو متجر متصل. وهو عدّهم، وقد تكون البضاعة نفسها مسجلة في الدفاتر أيضاً.',
            ], ToldSources::STOCK, ValueType::QUANTITY, 'sum(f.on_hand)', self::unlessUntold('on_hand', 'count(*) filter (where f.on_hand is null)', 'count(*)') + $standing),
            self::read('stock_with_others_free', ['en' => 'Pieces with others, free to sell', 'ar' => 'قطع متاحة للبيع لدى الغير'], [
                'en' => 'Of these, the pieces nobody has reserved.', 'ar' => 'ما لم يُحجز منها.',
            ], ToldSources::STOCK, ValueType::QUANTITY, 'sum(f.free)', self::unlessUntold('free', 'count(*) filter (where f.free is null)', 'count(*)') + $standing),
            self::read('stock_with_others_damaged', ['en' => 'Damaged pieces with others', 'ar' => 'قطع تالفة لدى الغير'], [
                'en' => 'Pieces they call damaged.', 'ar' => 'القطع التي يصفونها بالتالفة.',
            ], ToldSources::STOCK, ValueType::QUANTITY, 'coalesce(sum(f.damaged), 0)', self::unlessUntold('damaged', 'count(*) filter (where f.damaged is null)', 'count(*)') + $standing + $worse),
            self::read('stock_with_others_value', ['en' => 'Value of stock with others', 'ar' => 'قيمة المخزون لدى الغير'], [
                'en' => 'Pieces on hand at the value of a piece they were told. It is no valuation out of the books.', 'ar' => 'القطع الموجودة بقيمة القطعة التي ذُكرت لهم. وليس تقييماً من الدفاتر.',
            ], ToldSources::STOCK, ValueType::MONEY, 'sum(f.on_hand * f.unit_value)', self::unlessUntold('value', 'count(*) filter (where f.on_hand is null or (f.unit_value is null and f.on_hand <> 0))', 'count(*)') + $standing + ['alsoNeeds' => [Permissions::INVENTORY_VIEW_VALUATION]]),
        ];
    }
}
