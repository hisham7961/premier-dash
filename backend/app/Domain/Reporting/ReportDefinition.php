<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Access\Permissions;

/**
 * What can be exported, and what each report is allowed to contain.
 *
 * A report is defined here rather than assembled from request parameters. An export endpoint
 * that takes a table name and a column list is a query builder with a download button, and the
 * permission checks that guard the rest of the platform would have nothing to attach to.
 */
final class ReportDefinition
{
    /**
     * @return array<string, array{
     *     name: string, name_ar: string, permission: string, sensitive_permission: ?string,
     *     description: string, description_ar: string
     * }>
     */
    public static function catalogue(): array
    {
        return [
            'sales_orders' => [
                'name' => 'Sales orders',
                'name_ar' => 'طلبات البيع',
                'permission' => Permissions::SALES_VIEW,
                'sensitive_permission' => null,
                'description' => 'Confirmed orders with customer, date, state and amounts.',
                'description_ar' => 'الطلبات المؤكدة مع العميل والتاريخ والحالة والمبالغ.',
            ],
            'invoices' => [
                'name' => 'Customer invoices',
                'name_ar' => 'فواتير العملاء',
                'permission' => Permissions::FINANCE_VIEW,
                'sensitive_permission' => null,
                'description' => 'Posted invoices and credit notes with outstanding balances.',
                'description_ar' => 'الفواتير المرحّلة والإشعارات الدائنة مع المبالغ المستحقة.',
            ],
            'receivables_ageing' => [
                'name' => 'Receivables ageing',
                'name_ar' => 'أعمار الذمم المدينة',
                'permission' => Permissions::FINANCE_VIEW_RECEIVABLES,
                'sensitive_permission' => null,
                'description' => 'Outstanding customer balances by how overdue they are.',
                'description_ar' => 'أرصدة العملاء المستحقة مرتّبة حسب مدة التأخر.',
            ],
            'inventory_balances' => [
                'name' => 'Stock on hand',
                'name_ar' => 'المخزون المتوفر',
                'permission' => Permissions::INVENTORY_VIEW,
                'sensitive_permission' => Permissions::INVENTORY_VIEW_VALUATION,
                'description' => 'Quantities by product, warehouse and lot. Values included only with valuation permission.',
                'description_ar' => 'الكميات حسب المنتج والمستودع والدفعة. القيم تظهر فقط مع صلاحية تقييم المخزون.',
            ],
            'products' => [
                'name' => 'Products',
                'name_ar' => 'المنتجات',
                'permission' => Permissions::PRODUCTS_VIEW,
                'sensitive_permission' => Permissions::PRODUCTS_VIEW_COST,
                'description' => 'Catalogue with prices. Costs included only with cost permission.',
                'description_ar' => 'قائمة المنتجات مع الأسعار. التكاليف تظهر فقط مع صلاحية عرض التكلفة.',
            ],
            'financial_summary' => [
                'name' => 'Financial summary',
                'name_ar' => 'الملخص المالي',
                'permission' => Permissions::FINANCE_VIEW,
                'sensitive_permission' => Permissions::FINANCE_VIEW_PROFIT,
                'description' => 'The dashboard\'s finance figures for a period, including the ones that are unavailable and the reason each is.',
                'description_ar' => 'أرقام المالية في اللوحة لفترة محددة، بما فيها الأرقام غير المتاحة وسبب عدم توفر كل منها.',
            ],
        ];
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::catalogue());
    }

    public static function formats(): array
    {
        return ['csv', 'xlsx', 'pdf'];
    }

    public static function permissionFor(string $key): ?string
    {
        return self::catalogue()[$key]['permission'] ?? null;
    }
}
