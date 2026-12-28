<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Some providers lay a report in a storage whose name their documentation does not say. The whole name they answered with
 * is kept, and a person says yes to just that one for just this account. Never the address: whoever has it has the report.
 */
return new class extends Migration
{
    private const NEW = ['storage_approved', 'storage_refused', 'storage_taken_back'];

    public function up(): void
    {
        Schema::create('connect_storages', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('connect_account_id');
            $table->foreign(['connect_account_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_accounts')->restrictOnDelete();
            $table->string('host', 253);
            $table->string('state', 12)->default('asked');
            $table->timestampTz('seen_at')->useCurrent();
            $table->timestampTz('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['connect_account_id', 'host']);
            $table->index(['connect_account_id', 'legal_entity_id']);
            $table->index('legal_entity_id');
            $table->index('decided_by');
        });
        DB::statement("ALTER TABLE connect_storages
            ADD CONSTRAINT connect_storages_state_known CHECK (state IN ('asked', 'approved', 'refused', 'taken_back')),
            ADD CONSTRAINT connect_storages_a_plain_name CHECK (host = lower(host) AND host ~ '^[a-z0-9.-]+$'),
            ADD CONSTRAINT connect_storages_says_who CHECK ((state = 'asked') = (decided_at IS NULL) AND (state = 'asked') = (decided_by IS NULL))");
        // One waits at a time. A provider that names another each time fills no table.
        DB::statement("CREATE UNIQUE INDEX connect_storages_one_waits ON connect_storages (connect_account_id) WHERE state = 'asked'");
        $this->changesKnow([...array_diff($this->known(), self::NEW), ...self::NEW]);
    }

    public function down(): void
    {
        DB::table('connect_changes')->whereIn('what', self::NEW)->delete();
        $this->changesKnow(array_values(array_diff($this->known(), self::NEW)));
        Schema::dropIfExists('connect_storages');
    }

    /** @return list<string> what a change may be called now, whoever wrote it last */
    private function known(): array
    {
        $told = (string) DB::scalar("SELECT pg_get_constraintdef(oid) FROM pg_constraint WHERE conname = 'connect_changes_what_known'");
        preg_match_all("/'([a-z_]+)'/", $told, $met);

        return $met[1];
    }

    /** @param  list<string>  $words */
    private function changesKnow(array $words): void
    {
        DB::statement('ALTER TABLE connect_changes DROP CONSTRAINT connect_changes_what_known');
        DB::statement("ALTER TABLE connect_changes ADD CONSTRAINT connect_changes_what_known CHECK (what IN ('".implode("', '", $words)."'))");
    }
};
