<?php

declare(strict_types=1);

namespace App\Providers\Intelligence;

use App\Domain\Analytics\KpiCacheVersion;
use App\Models\Budget;
use App\Models\BudgetPlan;
use App\Models\CashFlowAssumption;
use App\Models\CompanyTaxSetting;
use App\Models\ExpenseAccountCategory;
use App\Models\ExpenseKindClassification;
use App\Models\InventoryThreshold;
use App\Models\OdooConnection;
use App\Models\ProductBrand;
use App\Models\ProductBrandMapping;
use App\Models\RevenueAccountCategory;
use App\Models\SalesTarget;
use App\Models\TaxCategoryAssignment;
use Illuminate\Database\Eloquent\Model;

/**
 * What somebody writes down by hand and a figure is worked out from: saving or removing one of them moves the
 * number every kept answer carries, whichever door it was saved through.
 *
 * A statement that writes many rows at once tells no model of it, so whoever runs one says so itself.
 */
final class FiguresRestOn
{
    /** @var list<class-string<Model>> */
    public const SET_BY_HAND = [
        Budget::class, BudgetPlan::class, CashFlowAssumption::class, CompanyTaxSetting::class, ExpenseAccountCategory::class,
        ExpenseKindClassification::class, InventoryThreshold::class, ProductBrand::class, ProductBrandMapping::class,
        RevenueAccountCategory::class, SalesTarget::class, TaxCategoryAssignment::class,
    ];

    /** What an answer says of the account itself, and nothing a check of its health writes. */
    private const OF_AN_ACCOUNT = ['name', 'is_active', 'provider', 'initial_sync_completed_at', 'subscription_state', 'subscription_shape'];

    public static function watch(): void
    {
        foreach (self::SET_BY_HAND as $model) {
            // Saving what is as it was tells nobody, and leaves what was kept.
            foreach (['created', 'updated', 'deleted'] as $event) {
                $model::{$event}(static fn () => KpiCacheVersion::bump());
            }
        }

        OdooConnection::updated(static fn (OdooConnection $account) => $account->wasChanged(self::OF_AN_ACCOUNT) ? KpiCacheVersion::raise((int) $account->id) : null);
    }
}
