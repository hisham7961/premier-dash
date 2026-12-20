<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A brand rule is one rule, and the database says so.
 *
 * `PostSyncPasses::seedBrandsFromSkuPrefixes()` keys `firstOrCreate` on
 * (product_brand_id, match_type, match_value) and nothing underneath enforced it: the table
 * carried its primary key and an index on (match_type, is_active), and no unique constraint at
 * all. `product_brands` does carry `product_brands_slug_unique`, so the brand could not double
 * while its rule could.
 *
 * No reported figure moves either way — `PostSyncPasses` applies the rules as a loop of
 * independent UPDATEs filtered on `product_brand_id IS NULL`, so the second copy of a rule
 * matches nothing and no quantity, value or count is doubled. What doubles is the row in the
 * owner's brand editor, which then has to be deleted by hand.
 *
 * The reachable path is the admin screen rather than the sync race the finding described:
 * `seedBrandsFromSkuPrefixes` is static with exactly one caller, the `premier:seed-brands`
 * console command, which no schedule and no job runs — so "two concurrent post-sync passes"
 * cannot happen. `BrandController::storeMapping()` had no uniqueness rule and simply saved,
 * so two clicks made two rules. That controller answers 422 now; this index is what makes the
 * answer true rather than hopeful, and what makes `firstOrCreate` either win or raise.
 *
 * `match_field` is deliberately NOT in the key. It qualifies a `category` or `name_contains`
 * match rather than identifying it, the application never keys on it, and including it would
 * let the same rule exist twice over a NULL and an empty string.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Collapse what has already accumulated, before the key can be enforced. The LOWEST id
        // per group wins, because the rows behave identically and the first one is the one the
        // owner created — the opposite choice from `2026_12_13_180000`, where a later sync meant
        // a later and better rate. Here there is no later reading, only a duplicate.
        $removed = DB::delete(<<<'SQL'
            DELETE FROM product_brand_mappings
            WHERE id NOT IN (
                SELECT MIN(id)
                FROM product_brand_mappings
                GROUP BY product_brand_id, match_type, match_value
            )
        SQL);

        if ($removed > 0) {
            logger()->warning('Collapsed duplicate brand mappings.', ['rows' => $removed]);
        }

        Schema::table('product_brand_mappings', function ($table): void {
            $table->unique(['product_brand_id', 'match_type', 'match_value'], 'product_brand_mappings_unique');
        });
    }

    public function down(): void
    {
        Schema::table('product_brand_mappings', function ($table): void {
            $table->dropUnique('product_brand_mappings_unique');
        });
    }
};
