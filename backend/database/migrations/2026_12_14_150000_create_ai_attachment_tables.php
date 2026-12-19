<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Files the reader attaches to a conversation, and what was read out of them.
 *
 * Two rules from the brief shape every column here.
 *
 * *"Uploaded files are supplementary analysis material. They must not overwrite imported Odoo
 * records."* Nothing in this schema touches a business table. An attachment is its own row, in
 * its own table, holding its own text, and no synchroniser reads it. A figure that appears in
 * an uploaded spreadsheet stays a figure in an uploaded spreadsheet.
 *
 * *"Do not claim scanned documents were processed successfully when no suitable extraction
 * capability is available."* Hence `state` and `failure`, which are not decoration: a PDF with
 * no text layer is stored with `state = no_text_layer`, its `text` left null, and both clients
 * say so in words. There is no state that means "probably fine".
 *
 * `company_ids` is here for the same reason it is on a message. A file uploaded while two
 * companies were in scope may hold figures from either, so the read path re-authorises it
 * against today's grants: *"if company access is revoked, prevent the user from recovering
 * restricted data through old conversations, summaries, attachments, embeddings, cached
 * responses, or reports."*
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_attachments', function (Blueprint $table): void {
            $table->id();
            // Goes when the conversation goes. A reader who deletes the conversation has
            // deleted the files they attached to it, not orphaned them on disk under a row
            // nothing points at. The disk copy is removed by the model's own deleting hook.
            $table->foreignId('ai_conversation_id')->constrained()->cascadeOnDelete();
            // Repeated from the conversation so ownership can be checked without a join, and
            // so it survives any later change to how conversations are reached.
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // The scope at the moment of upload, as a sorted list of company ids.
            $table->json('company_ids');

            // The reader's own file name, kept for the screen and never used as a path.
            $table->string('original_name', 255);
            // What the file turned out to be, read from its bytes with fileinfo — never the
            // content type the client claimed. A client's word on this decides nothing.
            $table->string('mime', 128);
            $table->string('extension', 16);
            $table->unsignedBigInteger('bytes');
            // Content hash: two uploads of the same file are two rows, but the hash lets the
            // screen say so, and lets an audit tie an answer to the exact bytes it read.
            $table->string('sha256', 64);
            // Where the original sits on the private disk. Null once it has been purged.
            $table->string('path', 255)->nullable();

            // Which reader was used: delimited, workbook, document, pdf, text.
            $table->string('kind', 24);
            // extracted | empty | no_text_layer | unreadable_text | unsupported | too_large | failed
            $table->string('state', 24);
            $table->string('failure', 48)->nullable();

            // What was found. Null where the format has no such notion — a CSV has no pages,
            // a PDF has no rows — rather than zero, which would read as "none".
            $table->unsignedInteger('pages')->nullable();
            $table->unsignedInteger('rows')->nullable();
            $table->unsignedSmallInteger('columns')->nullable();
            $table->unsignedSmallInteger('sheets')->nullable();

            // The text that was read out, capped. Treated as quoted material everywhere it is
            // used: it is never placed in a system prompt and never read as an instruction.
            $table->longText('text')->nullable();
            $table->boolean('truncated')->default(false);
            // Structure the application itself described: sheet names, column headers, how
            // many rows each sheet held, which cells held formulas that were read as values
            // and never evaluated.
            $table->json('summary')->nullable();
            // Text in the file that tries to address the assistant rather than describe the
            // business. Recorded so the reader is told, and so a test can prove it was found.
            $table->json('flags')->nullable();

            $table->timestamp('created_at')->nullable();

            $table->index(['ai_conversation_id', 'id']);
            $table->index(['user_id', 'created_at']);
        });

        // Which files a particular question carried. A conversation may hold ten files and a
        // question may be about one of them; without this the read-back cannot say which.
        Schema::create('ai_message_attachments', function (Blueprint $table): void {
            $table->foreignId('ai_message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ai_attachment_id')->constrained()->cascadeOnDelete();

            $table->primary(['ai_message_id', 'ai_attachment_id']);
            $table->index('ai_attachment_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_message_attachments');
        Schema::dropIfExists('ai_attachments');
    }
};
