<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A request for the office of a group is about none of its companies alone, and only for whoever holds them all. */
return new class extends Migration
{
    private const KINDS = ['global', 'company', 'legal_entity', 'consolidation'];

    public function up(): void
    {
        Schema::table('approvals', static function (Blueprint $table): void {
            $table->foreignId('workforce_office_id')->nullable()->constrained('workforce_offices')->restrictOnDelete();
            $table->index(['workforce_office_id', 'status']);
        });
        $this->kinds([...self::KINDS, 'office']);
        DB::statement("alter table approvals add constraint approvals_office_scope_agrees check ((scope_kind = 'office') = (workforce_office_id is not null))");
    }

    public function down(): void
    {
        DB::statement('alter table approvals drop constraint if exists approvals_office_scope_agrees');
        // Tables that stand until a later step hold their numbers. The way back of the first migration takes them away with
        // every other request of the center, since the release before cannot show them.
        DB::statement("update approvals set scope_kind = 'global', workforce_office_id = null where scope_kind = 'office'");
        $this->kinds(self::KINDS);
        Schema::table('approvals', static function (Blueprint $table): void {
            $table->dropConstrainedForeignId('workforce_office_id');
        });
    }

    /** @param  list<string>  $known */
    private function kinds(array $known): void
    {
        DB::statement('alter table approvals drop constraint if exists approvals_scope_kind_known');
        DB::statement("alter table approvals add constraint approvals_scope_kind_known check (scope_kind in ('".implode("', '", $known)."'))");
    }
};
