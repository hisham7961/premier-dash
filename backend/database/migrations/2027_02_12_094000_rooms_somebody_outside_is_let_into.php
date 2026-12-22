<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A room of papers for one recipient, for one purpose and until one day, and the links that open it.
 *
 * A paper stands in it at the version it had when it was put there, by its number and by the hash of
 * its bytes. What stays here is the record that it was shared: a room that is over, a link that was
 * taken back and a paper that was taken out all keep their rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_data_rooms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('recipient', 190);
            $table->string('purpose', 500);
            $table->timestampTz('opens_at');
            $table->timestampTz('closes_at');
            $table->foreignId('made_by')->nullable()->constrained('users')->nullOnDelete();
            // The first time somebody agreed that what is in it goes out. Before that nothing does.
            $table->timestampTz('released_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('ended_reason', 500)->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'legal_entity_id'], 'legal_data_rooms_id_entity_unique');
            $table->index(['legal_entity_id', 'closes_at']);
        });

        $this->hold('legal_data_rooms', [
            'words_are_there' => "check (btrim(name) <> '' and btrim(recipient) <> '' and btrim(purpose) <> '')",
            'ends_after_it_begins' => 'check (closes_at > opens_at)',
            'an_end_says_why' => "check ((ended_at is null and ended_reason is null) or (ended_at is not null and btrim(coalesce(ended_reason, '')) <> ''))",
        ]);

        Schema::create('legal_data_room_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->unsignedBigInteger('legal_data_room_id');
            $table->unsignedBigInteger('legal_document_id');
            // The version that was put here. A later one is another document, and it is not here.
            $table->unsignedInteger('version');
            $table->char('sha256', 64);
            $table->string('allows', 10);
            $table->unsignedSmallInteger('download_limit')->nullable();
            $table->unsignedSmallInteger('downloads')->default(0);
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            // The yes under which it went out. One that has none has gone to nobody.
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->nullOnDelete();
            $table->timestampTz('removed_at')->nullable();
            $table->foreignId('removed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            // The database itself refuses a paper, or a room, of another legal person.
            $table->foreign(['legal_data_room_id', 'legal_entity_id'], 'legal_data_room_documents_room_foreign')
                ->references(['id', 'legal_entity_id'])->on('legal_data_rooms')->cascadeOnDelete();
            $table->foreign(['legal_document_id', 'legal_entity_id'], 'legal_data_room_documents_document_foreign')
                ->references(['id', 'legal_entity_id'])->on('legal_documents');
            $table->index('legal_document_id');
        });

        $this->hold('legal_data_room_documents', [
            'allows_known' => "check (allows in ('view', 'print', 'download'))",
            'hash_is_hex' => "check (sha256 ~ '^[0-9a-f]{64}$')",
            'a_download_has_a_limit' => "check ((allows = 'download') = (download_limit is not null) and (download_limit is null or download_limit >= 1))",
            'never_past_its_limit' => 'check (downloads <= coalesce(download_limit, 0))',
        ]);
        DB::statement('create unique index legal_data_room_documents_once on legal_data_room_documents (legal_data_room_id, legal_document_id) where removed_at is null');

        Schema::create('legal_data_room_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->unsignedBigInteger('legal_data_room_id');
            $table->string('holder', 190);
            // The word itself is shown once, to whoever made it, and is not kept.
            $table->char('token_hash', 64)->unique();
            $table->timestampTz('expires_at');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('first_opened_at')->nullable();
            $table->timestampTz('last_opened_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->foreign(['legal_data_room_id', 'legal_entity_id'], 'legal_data_room_links_room_foreign')
                ->references(['id', 'legal_entity_id'])->on('legal_data_rooms')->cascadeOnDelete();
            $table->index(['legal_data_room_id', 'expires_at']);
        });

        $this->hold('legal_data_room_links', [
            'holder_is_named' => "check (btrim(holder) <> '')",
            'hash_is_hex' => "check (token_hash ~ '^[0-9a-f]{64}$')",
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_data_room_links');
        Schema::dropIfExists('legal_data_room_documents');
        Schema::dropIfExists('legal_data_rooms');
    }

    /** @param  array<string, string>  $rules */
    private function hold(string $table, array $rules): void
    {
        foreach ($rules as $name => $rule) {
            DB::statement("alter table {$table} add constraint {$table}_{$name} {$rule}");
        }
    }
};
