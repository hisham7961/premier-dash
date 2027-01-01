<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Intelligence\Reorder\Decision;
use App\Domain\Intelligence\Reorder\ReorderRecommendation;
use App\Domain\Intelligence\ValueType;
use Generator;

/**
 * V3 §34's reorder list as a file.
 *
 * §34 asks for an export, and this is the one screen in the platform where a file is the natural
 * end of the work: a buyer takes the list to a supplier, a manager takes it to a meeting, and
 * neither of them does that inside a browser tab.
 *
 * Three things are deliberate about the shape.
 *
 * **Every term, not just the answer.** A file carrying `suggested_quantity` and nothing else is a
 * figure with no argument behind it, and the reader of a spreadsheet three weeks from now has no
 * screen to go back to. So each of §34's named display fields gets a column, and the explanation
 * travels with the row.
 *
 * **The refusals are in it.** A product the engine would not size is a row, with its reason, rather
 * than a gap. Dropping those would turn "eleven products could not be assessed" into a file that
 * looks complete, which is the one failure mode a reorder list cannot have.
 *
 * **The local decision is in it, and says it is local.** The decision columns are this platform's
 * own record of what somebody decided, and the file says so in its notes, because a column headed
 * "Ordered" in a spreadsheet read by somebody who was not there will otherwise be taken for a
 * purchase order in Odoo. There is none: §34 and §58 both forbid writing one.
 */
final class ReorderView
{
    public const TITLE = ['en' => 'Reorder recommendations', 'ar' => 'توصيات إعادة الطلب'];

    /**
     * The columns, in the order a buyer reads them: what and how urgent, then the shelf, then the
     * arithmetic, then the money, then who decided what.
     *
     * @var list<array{key: string, type: string, en: string, ar: string}>
     */
    private const COLUMNS = [
        ['key' => 'company', 'type' => 'text', 'en' => 'Company', 'ar' => 'الشركة'],
        ['key' => 'product', 'type' => 'text', 'en' => 'Product', 'ar' => 'المنتج'],
        ['key' => 'risk', 'type' => 'text', 'en' => 'Risk', 'ar' => 'الخطورة'],
        ['key' => 'unit', 'type' => 'text', 'en' => 'Unit', 'ar' => 'الوحدة'],

        ['key' => 'on_hand', 'type' => ValueType::QUANTITY, 'en' => 'On hand', 'ar' => 'في المخزن'],
        ['key' => 'free', 'type' => ValueType::QUANTITY, 'en' => 'Free to promise', 'ar' => 'المتاح للبيع'],
        ['key' => 'incoming', 'type' => ValueType::QUANTITY, 'en' => 'Incoming', 'ar' => 'وارد'],
        ['key' => 'next_incoming_date', 'type' => 'date', 'en' => 'Next arrival', 'ar' => 'أقرب وصول'],
        ['key' => 'inventory_position', 'type' => ValueType::QUANTITY, 'en' => 'Inventory position', 'ar' => 'مركز المخزون'],

        ['key' => 'demand_per_day', 'type' => ValueType::QUANTITY, 'en' => 'Demand per day', 'ar' => 'الطلب يومياً'],
        ['key' => 'cover_days', 'type' => ValueType::COUNT, 'en' => 'Days to cover', 'ar' => 'أيام التغطية'],
        ['key' => 'expected_demand_over_cover', 'type' => ValueType::QUANTITY, 'en' => 'Demand over cover', 'ar' => 'الطلب خلال التغطية'],
        ['key' => 'safety_stock', 'type' => ValueType::QUANTITY, 'en' => 'Safety stock', 'ar' => 'مخزون الأمان'],
        ['key' => 'safety_basis', 'type' => 'text', 'en' => 'Safety stock basis', 'ar' => 'أساس مخزون الأمان'],
        ['key' => 'reorder_point', 'type' => ValueType::QUANTITY, 'en' => 'Reorder point', 'ar' => 'نقطة إعادة الطلب'],
        ['key' => 'order_up_to', 'type' => ValueType::QUANTITY, 'en' => 'Order up to', 'ar' => 'مستوى التوريد'],
        ['key' => 'suggested_quantity', 'type' => ValueType::QUANTITY, 'en' => 'Suggested quantity', 'ar' => 'الكمية المقترحة'],
        ['key' => 'depletion_date', 'type' => 'date', 'en' => 'Estimated depletion', 'ar' => 'النفاد المتوقع'],
        ['key' => 'recommended_order_date', 'type' => 'date', 'en' => 'Order by', 'ar' => 'يُطلب بحلول'],

        ['key' => 'estimated_cost', 'type' => ValueType::MONEY, 'en' => 'Estimated cost', 'ar' => 'التكلفة التقديرية'],
        ['key' => 'cost_currency', 'type' => 'text', 'en' => 'Cost currency', 'ar' => 'عملة التكلفة'],
        ['key' => 'cost_basis_date', 'type' => 'date', 'en' => 'Cost priced on', 'ar' => 'تاريخ تسعير التكلفة'],

        ['key' => 'supplier', 'type' => 'text', 'en' => 'Supplier', 'ar' => 'المورّد'],
        ['key' => 'lead_time_days', 'type' => ValueType::DECIMAL, 'en' => 'Lead time (days)', 'ar' => 'مهلة التوريد (أيام)'],
        ['key' => 'lead_time_basis', 'type' => 'text', 'en' => 'Lead time basis', 'ar' => 'أساس المهلة'],

        ['key' => 'decision', 'type' => 'text', 'en' => 'Local decision', 'ar' => 'القرار المحلي'],
        ['key' => 'decided_by', 'type' => 'text', 'en' => 'Decided by', 'ar' => 'قرّره'],
        ['key' => 'decided_at', 'type' => 'date', 'en' => 'Decided on', 'ar' => 'تاريخ القرار'],
        ['key' => 'decided_against', 'type' => ValueType::QUANTITY, 'en' => 'Decided against', 'ar' => 'اتُّخذ مقابل'],
        ['key' => 'decision_moved', 'type' => 'text', 'en' => 'Figure moved since', 'ar' => 'تغيّر الرقم منذئذ'],
        ['key' => 'decision_note', 'type' => 'text', 'en' => 'Note', 'ar' => 'ملاحظة'],

        ['key' => 'explanation', 'type' => 'text', 'en' => 'Explanation', 'ar' => 'الشرح'],
    ];

    /**
     * @param  list<ReorderRecommendation>  $recommendations
     * @param  array<int, array<int, Decision>>  $decisions  company id, then product id
     * @param  array<int, string>  $companyNames
     * @return array{
     *     title: string,
     *     columns: list<string>,
     *     types: list<string>,
     *     headers: list<string>,
     *     rows: Generator,
     *     notes: list<string>,
     *     words: array<string, array<string, string>>
     * }
     */
    public function build(array $recommendations, array $decisions, array $companyNames, string $locale): array
    {
        $arabic = $locale === 'ar';

        return [
            'title' => self::TITLE[$arabic ? 'ar' : 'en'],
            'columns' => array_map(static fn (array $c): string => $c['key'], self::COLUMNS),
            'types' => array_map(static fn (array $c): string => $c['type'], self::COLUMNS),
            'headers' => array_map(
                static fn (array $c): string => $arabic ? $c['ar'] : $c['en'],
                self::COLUMNS,
            ),
            'rows' => self::rows($recommendations, $decisions, $companyNames, $arabic),
            'notes' => self::notes($recommendations, $arabic),
            // In Arabic the word stands in every file already.
            'words' => ['risk' => [
                ReorderRecommendation::OUT_OF_STOCK => 'Out of stock',
                ReorderRecommendation::CRITICAL => 'Critical',
                ReorderRecommendation::AT_RISK => 'At risk',
                ReorderRecommendation::ADEQUATE => 'Adequate',
                ReorderRecommendation::NOT_ASSESSABLE => 'Could not be assessed',
            ]],
        ];
    }

    /**
     * @param  list<ReorderRecommendation>  $recommendations
     * @param  array<int, array<int, Decision>>  $decisions
     * @param  array<int, string>  $companyNames
     * @return Generator<int, list<string>>
     */
    private static function rows(array $recommendations, array $decisions, array $companyNames, bool $arabic): Generator
    {
        foreach ($recommendations as $recommendation) {
            $payload = $recommendation->jsonSerialize();
            $decision = $decisions[$recommendation->companyId][$recommendation->productId] ?? null;
            $moved = $decision?->movedSince($recommendation->suggestedQuantity);

            $cells = [
                'company' => $companyNames[$recommendation->companyId] ?? (string) $recommendation->companyId,
                'product' => $recommendation->productName,
                'risk' => $arabic ? self::riskAr($recommendation->risk) : $recommendation->risk,
                'unit' => $recommendation->position->unit,

                'on_hand' => $payload['on_hand'],
                'free' => $payload['free'],
                'incoming' => $payload['incoming'],
                'next_incoming_date' => $payload['next_incoming_date'],
                'inventory_position' => $payload['inventory_position'],

                'demand_per_day' => $payload['demand_per_day'],
                'cover_days' => $recommendation->coverDays === 0 ? null : (string) $recommendation->coverDays,
                'expected_demand_over_cover' => $payload['expected_demand_over_cover'],
                'safety_stock' => $payload['safety_stock'],
                'safety_basis' => $payload['safety_stock'] === null && $payload['safety_basis'] === ReorderRecommendation::SAFETY_UNMEASURABLE
                    ? ($arabic ? 'تعذّر قياسه' : 'could not be measured')
                    : $payload['safety_basis'],
                'reorder_point' => $payload['reorder_point'],
                'order_up_to' => $payload['order_up_to'],
                'suggested_quantity' => $payload['suggested_quantity'],
                'depletion_date' => $payload['depletion_date'],
                'recommended_order_date' => $payload['recommended_order_date'],

                'estimated_cost' => $payload['estimated_cost'],
                'cost_currency' => $payload['cost_currency'],
                'cost_basis_date' => $payload['cost_basis_date'],

                'supplier' => $recommendation->leadTime->supplierName,
                'lead_time_days' => $recommendation->leadTime->days?->__toString(),
                'lead_time_basis' => $recommendation->leadTime->source,

                'decision' => $decision === null
                    ? null
                    : ($arabic
                        ? (string) $decision->jsonSerialize()['status_label_ar']
                        : (string) $decision->jsonSerialize()['status_label']),
                'decided_by' => $decision?->decidedByName,
                'decided_at' => $decision?->decidedAt->toDateString(),
                'decided_against' => $decision === null
                    ? null
                    : (string) $decision->jsonSerialize()['decided_against']['quantity'],
                'decision_moved' => $moved === null ? null : ($arabic ? $moved['ar'] : $moved['en']),
                'decision_note' => $decision?->note,

                'explanation' => $recommendation->explain()[$arabic ? 1 : 0],
            ];

            yield array_map(
                static fn (array $column): string => (string) ($cells[$column['key']] ?? ''),
                self::COLUMNS,
            );
        }
    }

    /**
     * What a reader needs to know about the file before they trust a figure in it.
     *
     * @param  list<ReorderRecommendation>  $recommendations
     * @return list<string>
     */
    private static function notes(array $recommendations, bool $arabic): array
    {
        $refused = count(array_filter(
            $recommendations,
            static fn (ReorderRecommendation $r): bool => $r->risk === ReorderRecommendation::NOT_ASSESSABLE,
        ));

        $notes = [
            $arabic
                ? 'هذه توصيات لا طلبات شراء. لم يُكتب شيء في أودو، ولم يُنشأ أي طلب شراء.'
                : 'These are recommendations, not purchase orders. Nothing was written to Odoo and no '
                    .'purchase order was raised.',
            $arabic
                ? 'أعمدة القرار سجلّ هذه المنصّة نفسها: من قرّر ومتى ومقابل أي رقم. ولا تعني أن شيئاً '
                    .'طُلب فعلاً من مورّد.'
                : 'The decision columns are this platform\'s own record — who decided, when, and against '
                    .'which figure. They do not mean anything was actually ordered from a supplier.',
            $arabic
                ? 'الكميات بوحدة كل منتج ولا تُجمع عبر منتجات. والتكاليف بعملة آخر شراء فعلي ولم '
                    .'تُحوَّل.'
                : 'Quantities are in each product\'s own unit and do not add across products. Costs are '
                    .'in the currency of the last purchase actually made and were not converted.',
        ];

        if ($refused > 0) {
            $notes[] = $arabic
                ? "تعذّر تحديد حجم طلب لعدد {$refused} من المنتجات؛ وهي مدرجة بسببها في عمود الشرح "
                    .'لا محذوفة.'
                : "Products that could not be sized: {$refused}. They are listed with the reason in the "
                    .'explanation column rather than dropped.';
        }

        return $notes;
    }

    private static function riskAr(string $risk): string
    {
        return match ($risk) {
            ReorderRecommendation::OUT_OF_STOCK => 'نفد',
            ReorderRecommendation::CRITICAL => 'حرِج',
            ReorderRecommendation::AT_RISK => 'معرّض للنفاد',
            ReorderRecommendation::ADEQUATE => 'كافٍ',
            default => 'غير قابل للتقييم',
        };
    }
}
