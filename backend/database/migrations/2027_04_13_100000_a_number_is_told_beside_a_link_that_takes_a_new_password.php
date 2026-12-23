<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Where a person comes back into their account and chooses a new password, there is a number besides the
 * link, told to them by whoever made it. The row keeps its digest for as long as the link stands.
 *
 * A link of that kind that was given out before has no number. Its recovery goes on, and whoever opened
 * it makes another link.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('account_recoveries', function (Blueprint $table): void {
            $table->string('spoken_hash')->nullable();
        });

        DB::table('account_recoveries')
            ->where('state', 'issued')
            ->where('password_mode', 'set')
            ->update(['state' => 'ready', 'link_hash' => null, 'link_expires_at' => null]);

        DB::statement('alter table account_recoveries add constraint account_recoveries_spoken_check '
            ."check ((spoken_hash is not null) = (state = 'issued' and password_mode = 'set'))");
    }

    public function down(): void
    {
        DB::statement('alter table account_recoveries drop constraint if exists account_recoveries_spoken_check');

        Schema::table('account_recoveries', function (Blueprint $table): void {
            $table->dropColumn('spoken_hash');
        });
    }
};
