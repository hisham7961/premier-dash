<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Supply\RulesMoved;
use App\Domain\Enterprise\Supply\SupplyRules;
use App\Domain\Enterprise\Supply\Views;
use App\Domain\Enterprise\Views\Kept\SaysWhatMoved;
use Illuminate\Support\ServiceProvider;

/** Suppliers, goods on their way, stores, lots, parcels and returns. */
final class SupplyProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([
            Views\WayOfGoods::class, Views\Landed::class, Views\ConsignmentsView::class, Views\LotsAndDays::class, Views\StoresView::class, Views\SuppliersView::class, Views\Buying::class, Views\Delivery::class, Views\ReturnsView::class,
        ], Areas::VIEWS);
        $this->app->tag([RulesMoved::class], SaysWhatMoved::TAG);
        $this->app->afterResolving(DecisionRules::class, static function (DecisionRules $rules): void {
            $rules->register(ApprovalOperation::ENTERPRISE_SUPPLY_RULE_CHANGE, SupplyRules::class);
        });
    }
}
