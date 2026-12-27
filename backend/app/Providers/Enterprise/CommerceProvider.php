<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Commerce\Elsewhere;
use App\Domain\Enterprise\Commerce\PriceRules;
use App\Domain\Enterprise\Commerce\Views;
use App\Domain\Strategy\Chances\Finders\Finder;
use Illuminate\Support\ServiceProvider;

/** Selling: stores, marketplaces, products, orders and customers. */
final class CommerceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([Views\Selling::class, Views\OrdersLeft::class, Views\AuditOfSelling::class, Views\Channels::class, Views\Marketplaces::class, Views\Products::class, Views\Prices::class, Views\Returns::class, Views\Customers::class, Views\Catalogue::class], Areas::VIEWS);
        $this->app->tag(Elsewhere::class, Finder::class);
        $this->app->afterResolving(DecisionRules::class, static function (DecisionRules $rules): void {
            $rules->register(ApprovalOperation::ENTERPRISE_PRICE_RULE_CHANGE, PriceRules::class);
        });
    }
}
