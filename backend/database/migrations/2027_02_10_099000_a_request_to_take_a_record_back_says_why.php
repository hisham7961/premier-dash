<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Why somebody asked for a decision, or the proof of one, to be taken back.
 *
 * The request holds a digest of the reason and not its words, because a reason can name a party. So
 * the words stand beside the decision they are about, under the same mask as the rest of it: whoever
 * is asked to agree can read them, and whoever carries it out does not type them a second time.
 */
return new class extends Migration
{
    private const TABLES = ['legal_governance_acts', 'legal_governance_act_registrations'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, static function (Blueprint $table): void {
                $table->text('withdrawal_asked_because')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, static function (Blueprint $table): void {
                $table->dropColumn('withdrawal_asked_because');
            });
        }
    }
};
