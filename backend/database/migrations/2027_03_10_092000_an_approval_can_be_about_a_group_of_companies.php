<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A fourth kind of thing an approval can belong to: a consolidation group.
 *
 * What a group's figures rest on is no one company's to approve. Filing such a request under the
 * company at the head would show it to whoever holds that company alone, and filing it under nobody
 * would show it to everybody. It belongs to the group, and only a reader who holds every company in
 * the group is told of it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('approvals', function (Blueprint $table): void {
            $table->foreignId('consolidation_group_id')->nullable()->constrained('consolidation_groups')->cascadeOnDelete();
            $table->index(['consolidation_group_id', 'status']);
        });

        $this->kinds("scope_kind in ('global', 'company', 'legal_entity', 'consolidation')");
        DB::statement(<<<'SQL'
            alter table approvals add constraint approvals_consolidation_scope_agrees
            check ((scope_kind = 'consolidation') = (consolidation_group_id is not null))
        SQL);
    }

    public function down(): void
    {
        DB::table('approvals')->where('scope_kind', 'consolidation')->delete();
        DB::statement('alter table approvals drop constraint if exists approvals_consolidation_scope_agrees');
        $this->kinds("scope_kind in ('global', 'company', 'legal_entity')");

        Schema::table('approvals', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('consolidation_group_id');
        });
    }

    private function kinds(string $known): void
    {
        DB::statement('alter table approvals drop constraint if exists approvals_scope_kind_known');
        DB::statement("alter table approvals add constraint approvals_scope_kind_known check ({$known})");
    }
};
