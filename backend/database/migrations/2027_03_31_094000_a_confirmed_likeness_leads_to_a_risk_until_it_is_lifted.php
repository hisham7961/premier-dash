<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A party somebody confirmed to be on a sanctions list is marked and has a risk open about it.
 *
 * Until now the confirmation was a word on a row that no page showed. The row names the risk it led
 * to, and the mark goes only when a named person takes it off and says why. The decision itself is
 * never rewritten.
 */
return new class extends Migration
{
    private const TABLE = 'sanctions_potential_matches';

    public function up(): void
    {
        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->unsignedBigInteger('legal_risk_id')->nullable();
            $table->timestampTz('lifted_at')->nullable();
            $table->foreignId('lifted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('lift_reason')->nullable();
            $table->index(['legal_risk_id', 'legal_entity_id'], 'sanctions_potential_matches_risk_index');
        });

        // The entity is part of the key and may not be emptied, so only the risk is.
        DB::statement(<<<'SQL'
            alter table sanctions_potential_matches add constraint sanctions_potential_matches_risk_foreign
                foreign key (legal_risk_id, legal_entity_id) references legal_risks (id, legal_entity_id)
                on delete set null (legal_risk_id)
        SQL);
        DB::statement(<<<'SQL'
            alter table sanctions_potential_matches add constraint sanctions_potential_matches_only_a_confirmed_one_leads_on
                check (adjudication = 'confirmed' or (legal_risk_id is null and lifted_at is null))
        SQL);
        DB::statement(<<<'SQL'
            alter table sanctions_potential_matches add constraint sanctions_potential_matches_a_lifting_says_why
                check ((lifted_at is null and lifted_by is null and lift_reason is null)
                    or (lifted_at is not null and lift_reason is not null and btrim(lift_reason) <> ''))
        SQL);
        // Every page that names a party asks which of them stand confirmed.
        DB::statement(<<<'SQL'
            create index sanctions_potential_matches_marked_index on sanctions_potential_matches (legal_entity_id)
                where adjudication = 'confirmed' and lifted_at is null
        SQL);
    }

    public function down(): void
    {
        DB::statement('drop index if exists sanctions_potential_matches_marked_index');

        foreach (['a_lifting_says_why', 'only_a_confirmed_one_leads_on', 'risk_foreign'] as $name) {
            DB::statement('alter table sanctions_potential_matches drop constraint if exists sanctions_potential_matches_'.$name);
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->dropIndex('sanctions_potential_matches_risk_index');
            $table->dropConstrainedForeignId('lifted_by');
            $table->dropColumn(['legal_risk_id', 'lifted_at', 'lift_reason']);
        });
    }
};
