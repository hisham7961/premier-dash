<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A taxonomy breaks what it has names for down by axes of its own: by place, by class of asset, by
 * whether the accounts are of one company or of a group. A figure is given its name together with the
 * members it is reported for, and can have one name for each such part.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_taxonomy_mappings', static function (Blueprint $table): void {
            // [{axis_namespace, axis_name, member_namespace, member_name, container}]
            $table->jsonb('members')->default('[]');
            // Of which members those are, whatever order they were chosen in. Empty where there are none.
            $table->string('members_digest', 64)->default('');
            $table->dropUnique(['taxonomy_id', 'figure']);
            $table->unique(['taxonomy_id', 'figure', 'members_digest'], 'legal_taxonomy_mappings_one_name_for_each_part');
        });

        DB::statement(<<<'SQL'
            alter table legal_taxonomy_mappings
                add constraint legal_taxonomy_mappings_members_is_a_list check (jsonb_typeof(members) = 'array'),
                add constraint legal_taxonomy_mappings_members_are_told_apart check ((members = '[]'::jsonb) = (members_digest = ''))
        SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            alter table legal_taxonomy_mappings
                drop constraint if exists legal_taxonomy_mappings_members_are_told_apart,
                drop constraint if exists legal_taxonomy_mappings_members_is_a_list
        SQL);
        DB::table('legal_taxonomy_mappings')->where('members_digest', '<>', '')->delete();

        Schema::table('legal_taxonomy_mappings', static function (Blueprint $table): void {
            $table->dropUnique('legal_taxonomy_mappings_one_name_for_each_part');
            $table->dropColumn(['members', 'members_digest']);
            $table->unique(['taxonomy_id', 'figure']);
        });
    }
};
