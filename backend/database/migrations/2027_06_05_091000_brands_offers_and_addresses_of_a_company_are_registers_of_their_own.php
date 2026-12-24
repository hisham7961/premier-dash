<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a company sells and under which names, and where the public finds it.
 *
 * A row is proposed until a person decides, and each belongs to one company: two companies that trade in
 * one brand have a row each and learn nothing of each other by it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('strategy_brands', static function (Blueprint $table): void {
            self::begin($table);
            // The brand of the installation it is, where the books know it.
            $table->foreignId('product_brand_id')->nullable()->constrained('product_brands')->nullOnDelete();
            $table->string('name', 255);
            $table->string('name_ar', 255)->nullable();
            $table->string('folded', 255);
            $table->text('note')->nullable();
            self::decide($table);

            $table->unique(['legal_entity_id', 'folded']);
            $table->index('product_brand_id');
        });
        DB::statement('CREATE UNIQUE INDEX strategy_brands_one_of_the_books ON strategy_brands (legal_entity_id, product_brand_id) WHERE product_brand_id IS NOT NULL');

        Schema::create('strategy_brand_roles', static function (Blueprint $table): void {
            self::begin($table);
            $table->unsignedBigInteger('strategy_brand_id');
            $table->string('role', 32);
            // Where it holds, or nothing where it is everywhere.
            $table->char('country', 2)->nullable();
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            // The paper or the registration of the compliance center that proves it.
            $table->foreignId('legal_document_id')->nullable()->constrained('legal_documents')->nullOnDelete();
            $table->foreignId('legal_entity_registration_id')->nullable()->constrained('legal_entity_registrations')->nullOnDelete();
            $table->text('note')->nullable();
            $table->foreignId('stated_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('withdrawn_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('withdrawn_at')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->index('strategy_brand_id');
            $table->index('legal_document_id');
            $table->index('legal_entity_registration_id');
            $table->index('stated_by');
            $table->index('withdrawn_by');
            $table->foreign(['strategy_brand_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_brands')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE strategy_brand_roles
            ADD CONSTRAINT strategy_brand_roles_role_known CHECK (role IN ('owner', 'own_label', 'licensee', 'agent', 'exclusive_distributor', 'distributor', 'reseller')),
            ADD CONSTRAINT strategy_brand_roles_ends_after_it_begins CHECK (valid_to IS NULL OR valid_from IS NULL OR valid_to >= valid_from),
            ADD CONSTRAINT strategy_brand_roles_withdrawn_by_somebody CHECK ((withdrawn_at IS NULL) = (withdrawn_by IS NULL))");

        Schema::create('strategy_offers', static function (Blueprint $table): void {
            self::begin($table);
            $table->unsignedBigInteger('strategy_brand_id')->nullable();
            $table->string('kind', 16);
            $table->string('name', 255);
            $table->string('name_ar', 255)->nullable();
            $table->string('folded', 255);
            $table->string('family', 255)->nullable();
            $table->string('category', 255)->nullable();
            $table->string('sku', 96)->nullable();
            $table->string('gtin', 14)->nullable();
            $table->string('unit', 48)->nullable();
            $table->string('pack', 96)->nullable();
            $table->unsignedSmallInteger('period_every')->nullable();
            $table->string('period_unit', 8)->nullable();
            // Of a plan: `name, name_ar, value`.
            $table->jsonb('features')->default('[]');
            $table->jsonb('limits')->default('[]');
            // Which record of which account it is: `account` and `number`, and `of` what kind.
            $table->jsonb('links')->default('[]');
            $table->text('note')->nullable();
            self::decide($table);

            $table->index('strategy_brand_id');
            $table->index(['legal_entity_id', 'folded']);
            $table->index(['legal_entity_id', 'sku']);
            $table->index(['legal_entity_id', 'gtin']);
            $table->foreign(['strategy_brand_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_brands')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE strategy_offers
            ADD CONSTRAINT strategy_offers_kind_known CHECK (kind IN ('product', 'service', 'plan', 'family', 'package', 'app')),
            ADD CONSTRAINT strategy_offers_period_known CHECK ((period_every IS NULL) = (period_unit IS NULL) AND (period_unit IS NULL OR period_unit IN ('day', 'week', 'month', 'year')))");
        DB::statement('CREATE INDEX strategy_offers_links ON strategy_offers USING gin (links jsonb_path_ops)');

        Schema::create('strategy_assets', static function (Blueprint $table): void {
            self::begin($table);
            $table->string('kind', 16);
            // As it was written, and in the one spelling it is compared by. A name or a word has neither.
            $table->string('address', 2048)->nullable();
            $table->string('host', 255)->nullable();
            $table->char('digest', 64);
            $table->string('name', 255)->nullable();
            $table->string('name_ar', 255)->nullable();
            $table->unsignedBigInteger('strategy_brand_id')->nullable();
            $table->unsignedBigInteger('strategy_offer_id')->nullable();
            $table->string('activity', 48)->nullable();
            $table->string('role', 16)->default('official');
            $table->char('country', 2)->nullable();
            $table->string('language', 5)->nullable();
            $table->string('audience', 16)->nullable();
            $table->string('looked_every', 8)->default('never');
            $table->timestampTz('looked_at')->nullable();
            $table->string('look_state', 24)->nullable();
            $table->string('look_reason', 64)->nullable();
            // What shows, beside the word of a person, that it is theirs.
            $table->jsonb('supported_by')->default('[]');
            $table->unsignedBigInteger('found_from_id')->nullable();
            $table->text('note')->nullable();
            self::decide($table);

            $table->unique(['legal_entity_id', 'digest']);
            $table->index('strategy_brand_id');
            $table->index('strategy_offer_id');
            $table->index('found_from_id');
            $table->foreign(['strategy_brand_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_brands')->restrictOnDelete();
            $table->foreign(['strategy_offer_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_offers')->restrictOnDelete();
            $table->foreign(['found_from_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_assets')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE strategy_assets
            ADD CONSTRAINT strategy_assets_kind_known CHECK (kind IN ('website', 'store', 'product_page', 'instagram', 'facebook', 'tiktok', 'snapchat', 'youtube', 'x', 'linkedin', 'marketplace', 'app_store', 'google_play', 'other', 'alias', 'keyword')),
            ADD CONSTRAINT strategy_assets_role_known CHECK (role IN ('official', 'reseller')),
            ADD CONSTRAINT strategy_assets_looked_every_known CHECK (looked_every IN ('never', 'day', 'week', 'month')),
            ADD CONSTRAINT strategy_assets_an_address_or_a_name CHECK ((kind IN ('alias', 'keyword') AND address IS NULL AND (name IS NOT NULL OR name_ar IS NOT NULL)) OR (kind NOT IN ('alias', 'keyword') AND address IS NOT NULL AND host IS NOT NULL))");

        foreach (['strategy_brands', 'strategy_offers', 'strategy_assets'] as $table) {
            DB::statement("ALTER TABLE {$table}
                ADD CONSTRAINT {$table}_state_known CHECK (state IN ('proposed', 'confirmed', 'refused', 'archived')),
                ADD CONSTRAINT {$table}_decided_by_somebody CHECK (state = 'proposed' OR (decided_by IS NOT NULL AND decided_at IS NOT NULL)),
                ADD CONSTRAINT {$table}_public_needs_nothing CHECK (NOT is_public OR needs = '[]'::jsonb)");
        }

        // What became of a row of the three, by whom and when.
        Schema::create('strategy_register_changes', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('record_type', 32);
            $table->unsignedBigInteger('record_id');
            $table->string('what', 24);
            $table->jsonb('changes')->default('{}');
            $table->text('because')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->index(['legal_entity_id', 'record_type', 'record_id']);
            $table->index('changed_by');
        });
        DB::unprepared('CREATE TRIGGER strategy_register_changes_are_kept BEFORE UPDATE ON strategy_register_changes FOR EACH ROW EXECUTE FUNCTION premier_strategy_row_is_kept()');

        Schema::create('strategy_evidence_imports', static function (Blueprint $table): void {
            self::begin($table);
            $table->string('kind', 16);
            $table->foreignId('ai_attachment_id')->constrained('ai_attachments')->restrictOnDelete();
            $table->string('file_name', 255);
            $table->char('file_sha256', 64);
            $table->string('state', 16)->default('read');
            $table->jsonb('columns')->default('[]');
            $table->jsonb('mapping')->default('{}');
            $table->jsonb('rows')->default('[]');
            $table->jsonb('counts')->default('{}');
            $table->foreignId('brought_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('taken_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('taken_at')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->index('ai_attachment_id');
            $table->index('brought_by');
            $table->index('taken_by');
        });
        DB::statement("ALTER TABLE strategy_evidence_imports
            ADD CONSTRAINT strategy_evidence_imports_kind_known CHECK (kind IN ('offers', 'assets', 'statements')),
            ADD CONSTRAINT strategy_evidence_imports_state_known CHECK (state IN ('read', 'taken', 'dropped')),
            ADD CONSTRAINT strategy_evidence_imports_taken_by_somebody CHECK ((state = 'taken') = (taken_at IS NOT NULL AND taken_by IS NOT NULL))");
        DB::statement("CREATE UNIQUE INDEX strategy_evidence_imports_a_file_once ON strategy_evidence_imports (legal_entity_id, kind, file_sha256) WHERE state <> 'dropped'");
    }

    public function down(): void
    {
        foreach (['strategy_evidence_imports', 'strategy_register_changes', 'strategy_assets', 'strategy_offers', 'strategy_brand_roles', 'strategy_brands'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private static function begin(Blueprint $table): void
    {
        $table->id();
        $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
        $table->unique(['id', 'legal_entity_id']);
    }

    private static function decide(Blueprint $table): void
    {
        $table->string('origin', 16);
        $table->jsonb('why')->default('[]');
        $table->string('state', 16)->default('proposed');
        $table->boolean('is_public')->default(false);
        $table->jsonb('needs')->default('[]');
        $table->foreignId('stated_by')->nullable()->constrained('users')->restrictOnDelete();
        $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
        $table->timestampTz('decided_at')->nullable();
        $table->text('decided_because')->nullable();
        $table->timestampsTz();

        $table->index(['legal_entity_id', 'state']);
        $table->index('stated_by');
        $table->index('decided_by');
    }
};
