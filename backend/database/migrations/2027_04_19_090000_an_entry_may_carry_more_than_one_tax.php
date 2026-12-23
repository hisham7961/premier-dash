<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How much of an entry one tax is, and what shows that the entry is this tax.
 *
 * One entry may be posted for several taxes, so each says its part of it. An entry that does not show by
 * itself that it is the tax waits for a paper or a second person. What was tied before goes on standing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_tax_book_entries', function (Blueprint $table): void {
            $table->decimal('share', 24, 6)->nullable();
            $table->string('state', 12)->default('stands');
            $table->unsignedBigInteger('document_id')->nullable();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->timestampTz('settled_at')->nullable();
            // A paper is the entity's own, or it is no evidence of this.
            $table->foreign(['document_id', 'legal_entity_id'], 'legal_tax_book_entries_document_id_foreign')
                ->references(['id', 'legal_entity_id'])->on('legal_documents')->noActionOnDelete();
            $table->index(['company_id', 'odoo_connection_id', 'move_odoo_id'], 'legal_tax_book_entries_of_an_entry_idx');
        });

        DB::statement(<<<'SQL'
            alter table legal_tax_book_entries
                add constraint legal_tax_book_entries_share_is_an_amount check (share is null or share > 0),
                add constraint legal_tax_book_entries_state_known check (state in ('waiting', 'stands')),
                add constraint legal_tax_book_entries_waits_until_shown
                    check (state = 'stands' or (document_id is null and settled_at is null))
        SQL);
    }

    public function down(): void
    {
        // The older release counts every tie that is there, so one that nobody agreed to does not stay.
        DB::statement(<<<'SQL'
            update legal_tax_book_entries
            set withdrawn_at = now(), withdrawal_reason = 'Nobody had agreed to it when the release was taken back. / لم يكن أحد قد وافق عليه حين أُعيد الإصدار السابق.'
            where state = 'waiting' and withdrawn_at is null
        SQL);

        DB::statement(<<<'SQL'
            alter table legal_tax_book_entries
                drop constraint legal_tax_book_entries_waits_until_shown,
                drop constraint legal_tax_book_entries_state_known,
                drop constraint legal_tax_book_entries_share_is_an_amount
        SQL);

        Schema::table('legal_tax_book_entries', function (Blueprint $table): void {
            $table->dropForeign('legal_tax_book_entries_document_id_foreign');
            $table->dropIndex('legal_tax_book_entries_of_an_entry_idx');
            $table->dropConstrainedForeignId('approval_id');
            $table->dropColumn(['share', 'state', 'document_id', 'settled_at']);
        });
    }
};
