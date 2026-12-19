<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drop the four image columns nothing ever wrote.
 *
 *   companies.logo_path · product_brands.logo_path · products.image_path · products.image_checksum
 *
 * All four were created by the first migration batch, for an image-mirroring feature that was
 * never built: no mapper sets them, no resource publishes them, no screen on either client reads
 * them, and a census of all 1,573 columns in the migrated schema finds these four — and only
 * these four, outside Laravel's own tables — named nowhere but in the migration that created
 * them. `tests/Architecture/SchemaColumnUseTest` is that census, made permanent.
 *
 * `image_checksum` is the one that matters most to remove. A checksum promises an integrity
 * mechanism — that an image was fetched, hashed, and will be re-fetched when the hash moves — and
 * there is no such mechanism anywhere in this codebase. A column that describes a guarantee the
 * product does not make is worse than a missing feature: the next engineer reads the schema and
 * believes it.
 *
 * ## Why dropping rather than filling
 *
 * Mirroring images is a feature, not a column: it needs a mapper, a disk, a retention story, a
 * size ceiling, and an answer about what happens to the owner's bandwidth when a product
 * catalogue of forty thousand items is re-synced. If V4 wants it, it belongs to that work. What
 * it does not belong to is a promise left over from the first batch. `ModelRegistry` is corrected
 * in the same change: `res.company`'s optional field list asked Odoo for `logo` — a base64 image
 * on every company read — and the mapper discarded it.
 *
 * Nothing is lost: all four columns are null in every row, in every database, because nothing has
 * ever written one. `down()` recreates them exactly as the first batch declared them, so the
 * previous schema is reachable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn('logo_path');
        });

        Schema::table('product_brands', function (Blueprint $table): void {
            $table->dropColumn('logo_path');
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn(['image_path', 'image_checksum']);
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->string('logo_path')->nullable()->after('legal_name');
        });

        Schema::table('product_brands', function (Blueprint $table): void {
            $table->string('logo_path')->nullable()->after('slug');
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->string('image_path')->nullable()->after('currency_code');
            $table->string('image_checksum', 64)->nullable()->after('image_path');
        });
    }
};
