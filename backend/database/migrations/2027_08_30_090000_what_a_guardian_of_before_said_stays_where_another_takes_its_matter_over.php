<?php

declare(strict_types=1);

use App\Domain\Platform\Upgrade\MattersInOlderWords;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A guardian of a connected area may go on with a matter that one of before no longer sees. What that one last said of it
 * is kept, so that the release before, which knows only that one, finds its matter as it left it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('strategy_incidents', static fn (Blueprint $table) => $table->jsonb('as_before')->nullable());
    }

    public function down(): void
    {
        MattersInOlderWords::forGood();
        Schema::table('strategy_incidents', static fn (Blueprint $table) => $table->dropColumn('as_before'));
    }
};
