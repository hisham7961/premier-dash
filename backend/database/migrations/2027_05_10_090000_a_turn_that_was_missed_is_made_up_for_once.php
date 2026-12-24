<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var array<string, string> since when each has waited, as far as the row says */
    private const COME_ROUND = [
        'report_schedules' => 'updated_at',
        'legal_standing_tasks' => 'updated_at',
        'legal_officer_mandates' => 'granted_at',
    ];

    public function up(): void
    {
        foreach (self::COME_ROUND as $name => $known) {
            Schema::table($name, static function (Blueprint $table) use ($name): void {
                $table->timestampTz('waits_since')->nullable();

                // The officer keeps a row for each run, and there it says for which day.
                if ($name !== 'legal_officer_mandates') {
                    $table->date('last_due_on')->nullable();
                }
            });

            DB::table($name)->update(['waits_since' => DB::raw($known)]);
        }

        Schema::table('legal_officer_runs', static function (Blueprint $table): void {
            $table->date('due_on')->nullable();
        });

        Schema::table('report_schedules', static function (Blueprint $table): void {
            // How often the last turn was begun. One that was cut off is begun once more, and not for ever.
            $table->smallInteger('last_attempts')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('report_schedules', static fn (Blueprint $table) => $table->dropColumn('last_attempts'));
        Schema::table('legal_officer_runs', static fn (Blueprint $table) => $table->dropColumn('due_on'));

        foreach (array_keys(self::COME_ROUND) as $name) {
            Schema::table($name, static fn (Blueprint $table) => $table->dropColumn(
                $name === 'legal_officer_mandates' ? ['waits_since'] : ['waits_since', 'last_due_on'],
            ));
        }
    }
};
