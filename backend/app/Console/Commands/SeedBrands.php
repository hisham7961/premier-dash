<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Sync\PostSyncPasses;
use App\Models\OdooConnection;
use App\Models\Product;
use Illuminate\Console\Command;

/**
 * Bootstraps the local brand list from product SKU prefixes.
 *
 * Brands do not exist in Odoo: they are a local grouping the owner controls. This command
 * is a starting point, not a source of truth — it proposes brands from the SKU patterns
 * already in the catalogue so the owner can rename, merge or delete them rather than
 * typing the first version by hand. It never touches a product whose brand was set
 * manually (brand_locked).
 */
class SeedBrands extends Command
{
    protected $signature = 'premier:seed-brands';

    protected $description = 'Propose brands from product SKU prefixes and assign unlocked products';

    public function handle(OdooConnection $connection): int
    {
        $created = PostSyncPasses::seedBrandsFromSkuPrefixes($connection);
        $assigned = (new PostSyncPasses($connection))->assignBrands();

        if ($assigned > 0) {
            KpiCacheVersion::raise((int) $connection->id);
        }

        $unassigned = Product::query()->whereNull('product_brand_id')->count();
        $locked = Product::query()->where('brand_locked', true)->count();

        $this->info("{$created} brand(s) proposed, {$assigned} product(s) assigned.");
        $this->line("{$unassigned} product(s) still without a brand; {$locked} assigned manually and left alone.");
        $this->newLine();
        $this->line('Review and rename these in Admin → Brands. Nothing here is written back to Odoo.');

        return self::SUCCESS;
    }
}
