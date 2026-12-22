<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a notice asks of its reader beyond the permission of its type, kept beside it so that it can
 * be asked again when the notice is opened, and the matter it is one of several reminders of, so
 * that taking the matter on answers all of them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table): void {
            $table->jsonb('also_requires')->default('[]');
            $table->boolean('company_decides')->default(false);
            $table->string('matter', 191)->nullable();
            $table->index('matter');
        });

        DB::statement("alter table notifications add constraint notifications_also_requires_is_a_list check (coalesce(jsonb_typeof(also_requires) = 'array', false))");
    }

    public function down(): void
    {
        DB::statement('alter table notifications drop constraint if exists notifications_also_requires_is_a_list');

        Schema::table('notifications', function (Blueprint $table): void {
            $table->dropIndex(['matter']);
            $table->dropColumn(['also_requires', 'company_decides', 'matter']);
        });
    }
};
