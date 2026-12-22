<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Give an uploaded file an owner that is not a chat — V4 §22, R22.1.
 *
 * `ai_attachments` is the one place in this application that writes uploaded bytes to a disk, and
 * §22's prohibition on "a second uploader" means a legal document's bytes belong here too. The
 * table could not hold one: `ai_conversation_id` was a NOT NULL foreign key, so every file had to
 * be hung off a chat, and a commercial licence is not a chat.
 *
 * ## Nullable, with a CHECK that puts the floor back
 *
 * A nullable scope column is the shape of every cross-tenant leak this platform has closed, so the
 * column is not simply relaxed. The CHECK requires exactly one owner: a conversation, or a legal
 * entity, never both and never neither. A row with no owner would be a file nothing reaches and
 * nothing deletes, which is worse than a refused insert; a row with two would be a file reachable
 * through two different grants, which is the leak.
 *
 * `company_ids` stays as it is and keeps doing its job. `AiAttachment::stillReadableBy()` tests
 * that array against the reader's live company scope on every read, and a legal document gets the
 * same treatment: the companies written there are the ones its legal entity was verifiably linked
 * to when the file arrived, so losing a company loses the file, exactly as it does for a chat.
 *
 * ## The delete rules differ, deliberately
 *
 * A conversation cascades: delete the chat, delete its files. A legal entity cascades too — a legal
 * person removed from the platform takes its paperwork — but `legal_documents` sits between them
 * and refuses the delete first when a legal hold is set. That is in the next migration, because the
 * refusal belongs to the legal record and not to the bytes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_attachments', function (Blueprint $table): void {
            // Who the bytes belong to when no chat does. Cascades for the same reason the
            // conversation does: a legal person deleted here leaves nothing behind on the disk.
            $table->foreignId('legal_entity_id')->nullable()->after('ai_conversation_id')
                ->constrained('legal_entities')->cascadeOnDelete();
        });

        // Laravel cannot relax a constrained FK's nullability without doctrine/dbal, and the
        // column is a plain bigint underneath, so this is the one statement that does it.
        DB::statement('ALTER TABLE ai_attachments ALTER COLUMN ai_conversation_id DROP NOT NULL');

        DB::statement(<<<'SQL'
            ALTER TABLE ai_attachments
            ADD CONSTRAINT ai_attachments_has_exactly_one_owner
            CHECK ((ai_conversation_id IS NOT NULL) <> (legal_entity_id IS NOT NULL))
        SQL);

        Schema::table('ai_attachments', function (Blueprint $table): void {
            $table->index(['legal_entity_id', 'id'], 'ai_attachments_by_legal_entity');
        });
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE ai_attachments DROP CONSTRAINT IF EXISTS ai_attachments_has_exactly_one_owner');

        // Nothing here can say whose they are any more. The files themselves stay on the disk.
        DB::table('ai_attachments')->whereNull('ai_conversation_id')->delete();

        Schema::table('ai_attachments', function (Blueprint $table): void {
            $table->dropIndex('ai_attachments_by_legal_entity');
            $table->dropConstrainedForeignId('legal_entity_id');
        });

        DB::statement('ALTER TABLE ai_attachments ALTER COLUMN ai_conversation_id SET NOT NULL');
    }
};
