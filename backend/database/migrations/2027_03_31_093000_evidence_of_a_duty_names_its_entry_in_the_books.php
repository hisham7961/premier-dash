<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A duty that was met by paying is shown by the payment, and the payment is in the books.
 *
 * Until now such evidence was a number somebody typed. It now names the payment or the bill itself,
 * so that a reader gets from the duty to the money. The words stay as they are: where an account is
 * removed with its entries, the piece still says what it was.
 */
return new class extends Migration
{
    private const TABLE = 'legal_obligation_evidence';

    public function up(): void
    {
        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->foreignId('payment_id')->nullable()->index()->constrained('payments')->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->index()->constrained('invoices')->nullOnDelete();
        });

        DB::statement(<<<'SQL'
            alter table legal_obligation_evidence add constraint legal_obligation_evidence_names_one_entry
                check (payment_id is null or invoice_id is null)
        SQL);
        DB::statement(<<<'SQL'
            alter table legal_obligation_evidence add constraint legal_obligation_evidence_entry_is_a_transaction
                check ((payment_id is null and invoice_id is null) or kind = 'transaction')
        SQL);

        $this->keep(<<<'SQL'
            or (NEW.payment_id is distinct from OLD.payment_id and NEW.payment_id is not null)
            or (NEW.invoice_id is distinct from OLD.invoice_id and NEW.invoice_id is not null)
        SQL);
    }

    public function down(): void
    {
        $this->keep('');
        DB::statement('alter table legal_obligation_evidence drop constraint if exists legal_obligation_evidence_entry_is_a_transaction');
        DB::statement('alter table legal_obligation_evidence drop constraint if exists legal_obligation_evidence_names_one_entry');

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->dropConstrainedForeignId('payment_id');
            $table->dropConstrainedForeignId('invoice_id');
        });
    }

    /** What was decided stays as it was decided, which entry of the books it names included. */
    private function keep(string $more): void
    {
        DB::unprepared(<<<SQL
            create or replace function premier_obligation_evidence_is_kept() returns trigger as \$\$
            begin
                if OLD.review_state <> 'awaiting' and (
                    NEW.kind is distinct from OLD.kind
                    or NEW.reference is distinct from OLD.reference
                    or NEW.description is distinct from OLD.description
                    or NEW.occurred_on is distinct from OLD.occurred_on
                    or NEW.recorded_at is distinct from OLD.recorded_at
                    or NEW.provenance is distinct from OLD.provenance
                    or NEW.shows is distinct from OLD.shows
                    or NEW.sha256 is distinct from OLD.sha256
                    or NEW.valid_until is distinct from OLD.valid_until
                    or NEW.version is distinct from OLD.version
                    or NEW.replaces_id is distinct from OLD.replaces_id
                    or NEW.legal_source_version_id is distinct from OLD.legal_source_version_id
                    or NEW.accepted_rule_version_id is distinct from OLD.accepted_rule_version_id
                    or NEW.legal_obligation_id is distinct from OLD.legal_obligation_id
                    or NEW.legal_entity_id is distinct from OLD.legal_entity_id
                    or (NEW.reviewed_at is distinct from OLD.reviewed_at and NEW.review_state = OLD.review_state)
                    or (NEW.legal_document_id is distinct from OLD.legal_document_id and NEW.legal_document_id is not null)
                    {$more}
                ) then
                    raise exception 'Evidence % has been decided and cannot be edited. Record a new version of it instead.', OLD.id;
                end if;

                if OLD.review_state in ('rejected', 'replaced', 'withdrawn') and NEW.review_state <> OLD.review_state then
                    raise exception 'Evidence % is already % and stays that way.', OLD.id, OLD.review_state;
                end if;

                if OLD.review_state = 'accepted' and NEW.review_state not in ('accepted', 'replaced', 'withdrawn') then
                    raise exception 'Evidence % was accepted. It can be replaced or withdrawn, not returned to %.', OLD.id, NEW.review_state;
                end if;

                return NEW;
            end;
            \$\$ language plpgsql;
        SQL);
    }
};
