<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The certificate itself, on the record that says there is one.
 *
 * A proof quotes a certificate's number, which is what a later reader takes back to the registry,
 * and had nowhere to put the paper. A company is not promoted to registered on a number somebody
 * typed, so the paper is a document of the same company, named on the proof and frozen with it.
 *
 * The freeze is the function `2027_01_02_090000` wrote, with this column added to the list it
 * refuses to change. It is restated whole because a trigger function cannot be amended.
 */
return new class extends Migration
{
    /** Every column of a proof but the three its withdrawal writes. */
    private const FROZEN = [
        'legal_governance_act_id', 'legal_entity_id', 'authority_id', 'external_party', 'jurisdiction_id',
        'requirement', 'requirement_rule_version_id', 'requirement_basis', 'outcome', 'filed_on', 'registered_on',
        'authority_reference', 'instrument_kind', 'evidence_reference', 'legal_entity_registration_id',
        'legal_entity_establishment_id', 'provenance', 'confidence', 'verified_by', 'verified_at', 'approval_id',
        'recorded_at', 'recorded_by',
    ];

    public function up(): void
    {
        Schema::table('legal_governance_act_registrations', function (Blueprint $table): void {
            $table->unsignedBigInteger('evidence_document_id')->nullable()->index();
        });

        DB::statement(
            'alter table legal_governance_act_registrations add constraint legal_governance_act_registrations_evidence_foreign'
            .' foreign key (evidence_document_id, legal_entity_id)'
            .' references legal_documents (id, legal_entity_id) on delete set null (evidence_document_id)'
        );

        $this->freeze([...self::FROZEN, 'evidence_document_id']);
    }

    public function down(): void
    {
        $this->freeze(self::FROZEN);

        DB::statement('alter table legal_governance_act_registrations drop constraint if exists legal_governance_act_registrations_evidence_foreign');

        Schema::table('legal_governance_act_registrations', function (Blueprint $table): void {
            $table->dropColumn('evidence_document_id');
        });
    }

    /** @param  list<string>  $columns */
    private function freeze(array $columns): void
    {
        $changed = implode("\n                   or ", array_map(
            static fn (string $column): string => "new.{$column} is distinct from old.{$column}",
            $columns,
        ));

        DB::unprepared(<<<SQL
            create or replace function premier_act_registration_is_frozen() returns trigger as \$\$
            begin
                if old.withdrawn_at is not null and new.withdrawn_at is distinct from old.withdrawn_at then
                    raise exception 'a withdrawn registration stays withdrawn (row %)', old.id
                        using errcode = 'check_violation';
                end if;

                if {$changed}
                then
                    raise exception 'a registration is withdrawn and replaced, never rewritten (row %)', old.id
                        using errcode = 'check_violation';
                end if;
                return new;
            end;
            \$\$ language plpgsql;
        SQL);
    }
};
