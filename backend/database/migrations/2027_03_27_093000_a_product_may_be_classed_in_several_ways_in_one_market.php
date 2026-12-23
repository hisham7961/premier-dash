<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One market can ask how a product is classed more than once: a customs code, the class of a device.
 *
 * The file of a product held one class, without its days, and a new one wrote over it. Each class is
 * now a row of its own, with the scheme, the accepted text it was read in and the days it holds. A
 * scheme has one class on any day. What it was classed as before stays, and so does a class that was
 * recorded by mistake, which says that it was.
 *
 * The classes already on file come over as they are. Nobody ever said since when they hold, so they
 * go on saying that nobody did.
 */
return new class extends Migration
{
    private const FILES = 'product_compliance_profiles';

    public function up(): void
    {
        DB::statement('create extension if not exists btree_gist');

        Schema::table(self::FILES, function (Blueprint $table): void {
            $table->unique(['id', 'legal_entity_id'], 'product_compliance_profiles_id_entity_unique');
        });

        Schema::create('product_classifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('product_compliance_profile_id');
            $table->string('scheme', 96);
            $table->string('code', 96);
            $table->foreignId('legal_source_version_id')->constrained('legal_source_versions')->restrictOnDelete();

            // The days it holds. Empty is not known, and is never filled with the day it was typed.
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();

            // The class that took over from it, where that is what ended it. Without that one it goes on.
            $table->foreignId('ended_by_id')->nullable()->constrained('product_classifications')->nullOnDelete();

            // Recorded by mistake: it holds on no day, and it stays with what took its place or why it went.
            $table->timestampTz('set_aside_at')->nullable();
            $table->foreignId('set_aside_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('set_aside_because')->nullable();
            $table->foreignId('replaced_by_id')->nullable()->constrained('product_classifications')->nullOnDelete();

            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('recorded_at')->nullable();
            $table->timestamps();

            $table->foreign(['product_compliance_profile_id', 'legal_entity_id'], 'product_classifications_file_foreign')
                ->references(['id', 'legal_entity_id'])->on(self::FILES)->cascadeOnDelete();
            $table->index('product_compliance_profile_id');
            $table->index('legal_entity_id');
        });

        DB::statement("alter table product_classifications
            add constraint product_classifications_is_whole check (btrim(scheme) <> '' and btrim(code) <> ''),
            add constraint product_classifications_period_ordered check (effective_to is null or effective_from is null or effective_to >= effective_from),
            add constraint product_classifications_taken_over_on_a_day check (ended_by_id is null or effective_to is not null),
            add constraint product_classifications_set_aside_is_dated check (set_aside_at is not null or (set_aside_because is null and replaced_by_id is null)),
            add constraint product_classifications_one_of_a_scheme exclude using gist (
                product_compliance_profile_id with =, lower(scheme) with =, daterange(effective_from, effective_to, '[]') with &&
            ) where (set_aside_at is null)");

        DB::statement('insert into product_classifications
            (legal_entity_id, product_compliance_profile_id, scheme, code, legal_source_version_id, created_at, updated_at)
            select legal_entity_id, id, classification_scheme, classification_code, classification_source_version_id, now(), now()
            from '.self::FILES.' where classification_scheme is not null order by id');

        Schema::table(self::FILES, function (Blueprint $table): void {
            // Its two checks are about these columns only and go with them.
            $table->dropColumn(['classification_scheme', 'classification_code', 'classification_source_version_id']);
        });
    }

    public function down(): void
    {
        Schema::table(self::FILES, function (Blueprint $table): void {
            $table->string('classification_scheme', 48)->nullable();
            $table->string('classification_code', 64)->nullable();
            $table->foreignId('classification_source_version_id')->nullable()->constrained('legal_source_versions')->restrictOnDelete();
        });

        // A file had room for one, so it keeps the last that was recorded among those still holding.
        DB::statement('update '.self::FILES.' as file
            set classification_scheme = kept.scheme, classification_code = kept.code, classification_source_version_id = kept.legal_source_version_id
            from (
                select distinct on (product_compliance_profile_id) product_compliance_profile_id, scheme, code, legal_source_version_id
                from product_classifications
                where set_aside_at is null and effective_to is null and length(scheme) <= 48 and length(code) <= 64
                order by product_compliance_profile_id, id desc
            ) as kept
            where kept.product_compliance_profile_id = file.id');

        DB::statement('alter table '.self::FILES.'
            add constraint product_compliance_profiles_classification_is_whole check ((classification_scheme is null) = (classification_code is null)),
            add constraint product_compliance_profiles_classification_cites_a_source check (classification_scheme is null or classification_source_version_id is not null)');

        Schema::dropIfExists('product_classifications');

        Schema::table(self::FILES, function (Blueprint $table): void {
            $table->dropUnique('product_compliance_profiles_id_entity_unique');
        });
    }
};
