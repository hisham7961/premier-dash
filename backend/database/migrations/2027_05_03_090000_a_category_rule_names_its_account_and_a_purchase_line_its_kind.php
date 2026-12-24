<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A rule on a product category names the Odoo account the category is in, because the number of a
 * category is another category in the next account. A rule that stands is given its account where
 * only one has that number. Where several have it nobody can say which was meant: the rule is
 * switched off, and the page of brands asks for the account.
 *
 * And a line of a purchase order keeps what Odoo says it is: a heading and a note are no goods.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_brand_mappings', function (Blueprint $table): void {
            $table->foreignId('odoo_connection_id')->nullable()->constrained('odoo_connections')->nullOnDelete();
            $table->dropUnique('product_brand_mappings_unique');
        });

        DB::statement("create unique index product_brand_mappings_unique on product_brand_mappings (product_brand_id, match_type, match_value) where match_type <> 'category'");
        DB::statement("create unique index product_brand_mappings_category_unique on product_brand_mappings (product_brand_id, match_value, odoo_connection_id) where match_type = 'category' and odoo_connection_id is not null");

        DB::statement(<<<'SQL'
            update product_brand_mappings as m
               set odoo_connection_id = found.account
              from (
                    select r.id, min(c.odoo_connection_id) as account
                      from product_brand_mappings as r
                      join (select odoo_connection_id, odoo_id from product_categories
                            union
                            select odoo_connection_id, category_odoo_id from products where category_odoo_id is not null) as c
                        on c.odoo_id::text = r.match_value
                     where r.match_type = 'category'
                     group by r.id
                    having count(distinct c.odoo_connection_id) = 1
                   ) as found
             where found.id = m.id
        SQL);

        // A category nobody has read yet can only be one of the only account there is.
        if (DB::table('odoo_connections')->count() === 1) {
            DB::table('product_brand_mappings')->where('match_type', 'category')->whereNull('odoo_connection_id')
                ->update(['odoo_connection_id' => DB::table('odoo_connections')->value('id')]);
        }

        DB::table('product_brand_mappings')->where('match_type', 'category')->whereNull('odoo_connection_id')->update(['is_active' => false]);

        // What the rule of one account gave to the same number of another one is taken back, unless a
        // person gave it. Every rule that does speak about such a product is applied to it again at the
        // end of the next synchronisation.
        DB::statement(<<<'SQL'
            update products as p
               set product_brand_id = null
              from product_brand_mappings as m
             where m.match_type = 'category'
               and m.is_active
               and m.odoo_connection_id is not null
               and p.odoo_connection_id <> m.odoo_connection_id
               and p.category_odoo_id::text = m.match_value
               and p.product_brand_id = m.product_brand_id
               and not p.brand_locked
               and not exists (select 1 from product_brand_mappings as own
                                where own.match_type = 'category' and own.product_brand_id = m.product_brand_id
                                  and own.match_value = m.match_value and own.odoo_connection_id = p.odoo_connection_id)
        SQL);

        Schema::table('purchase_order_items', function (Blueprint $table): void {
            $table->string('display_type', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_order_items', function (Blueprint $table): void {
            $table->dropColumn('display_type');
        });

        DB::table('product_brand_mappings')->where('match_type', 'category')->whereNull('odoo_connection_id')->update(['is_active' => true]);
        DB::statement('drop index product_brand_mappings_unique');
        DB::statement('drop index product_brand_mappings_category_unique');

        // Without the account, one rule for the same number in two accounts is the same rule twice.
        DB::statement('delete from product_brand_mappings where id not in (select min(id) from product_brand_mappings group by product_brand_id, match_type, match_value)');

        Schema::table('product_brand_mappings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('odoo_connection_id');
            $table->unique(['product_brand_id', 'match_type', 'match_value'], 'product_brand_mappings_unique');
        });
    }
};
