<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A connector written here. What is being worked on is a proposal and may change; what was handed in is a version and
 * never changes again: another wording is another version, with its own approval.
 *
 * `told` is json and not jsonb, because the order of its words belongs to it and its digest is made of the text.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('connect_manifests', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('key', 63);
            $table->unsignedInteger('version');
            $table->json('told');
            $table->char('digest', 64);
            $table->string('state', 12)->default('waiting');
            $table->string('because', 1000);
            // Everybody who wrote or changed something in it. None of them approves it.
            $table->jsonb('authors');
            // By dataset: what an invented answer gave when it was played, without the answer itself.
            $table->jsonb('proven')->default('{}');
            $table->foreignId('written_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('written_at')->useCurrent();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            // Other companies may read by it. Said for each version anew.
            $table->foreignId('shared_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('shared_at')->nullable();
            $table->timestampsTz();

            $table->unique(['id', 'legal_entity_id']);
            $table->unique(['key', 'version']);
            $table->index(['legal_entity_id', 'key']);

            foreach (['written_by', 'approval_id', 'decided_by', 'shared_by'] as $by) {
                $table->index($by);
            }
        });
        DB::statement("ALTER TABLE connect_manifests
            ADD CONSTRAINT connect_manifests_state_known CHECK (state IN ('waiting', 'in_force', 'replaced', 'left', 'refused', 'withdrawn', 'stopped')),
            ADD CONSTRAINT connect_manifests_key_of_its_company CHECK (key ~ ('^own' || legal_entity_id || '_[a-z0-9_]{2,40}$')),
            ADD CONSTRAINT connect_manifests_by_somebody_else CHECK (state NOT IN ('in_force', 'replaced', 'left') OR (decided_by IS NOT NULL AND NOT authors @> to_jsonb(decided_by))),
            ADD CONSTRAINT connect_manifests_authors_listed CHECK (jsonb_typeof(authors) = 'array' AND jsonb_array_length(authors) > 0),
            ADD CONSTRAINT connect_manifests_proof_named CHECK (jsonb_typeof(proven) = 'object'),
            ADD CONSTRAINT connect_manifests_shared_once_approved CHECK ((shared_at IS NULL) = (shared_by IS NULL) AND (shared_at IS NULL OR decided_at IS NOT NULL))");
        DB::statement("CREATE UNIQUE INDEX connect_manifests_one_in_force ON connect_manifests (key) WHERE state = 'in_force'");
        DB::unprepared("
            CREATE OR REPLACE FUNCTION connect_manifests_never_change() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.told::text <> OLD.told::text OR NEW.digest <> OLD.digest OR NEW.key <> OLD.key OR NEW.version <> OLD.version
                    OR NEW.legal_entity_id <> OLD.legal_entity_id OR NEW.authors <> OLD.authors OR NEW.proven <> OLD.proven OR NEW.written_by <> OLD.written_by THEN
                    RAISE EXCEPTION 'A version of a connector never changes once it is written.';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER connect_manifests_are_kept BEFORE UPDATE ON connect_manifests FOR EACH ROW EXECUTE FUNCTION connect_manifests_never_change();
        ");

        Schema::create('connect_proposals', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('key', 63);
            $table->string('came_from', 16);
            $table->string('state', 12)->default('open');
            $table->json('told');
            // Each line somebody or something proposed, with the passage it rests on, and what a person said to it.
            $table->jsonb('lines')->default('[]');
            // What was read and is not in it: counted, with the reason.
            $table->jsonb('left_out')->default('{}');
            $table->jsonb('proven')->default('{}');
            $table->jsonb('authors');
            // Which addresses are being read, and what came of each.
            $table->jsonb('pages')->default('[]');
            // The version it goes on from, and the one it became.
            $table->unsignedBigInteger('follows_id')->nullable();
            $table->unsignedBigInteger('became_id')->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->foreign(['follows_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_manifests')->restrictOnDelete();
            $table->foreign(['became_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_manifests')->restrictOnDelete();
            $table->index(['legal_entity_id', 'state']);
            $table->index('key');
            $table->index(['follows_id', 'legal_entity_id']);
            $table->index(['became_id', 'legal_entity_id']);
            $table->index('created_by');
        });
        DB::statement("ALTER TABLE connect_proposals
            ADD CONSTRAINT connect_proposals_state_known CHECK (state IN ('open', 'reading', 'written', 'dropped')),
            ADD CONSTRAINT connect_proposals_came_from_known CHECK (came_from IN ('person', 'contract', 'description', 'pages', 'version')),
            ADD CONSTRAINT connect_proposals_key_of_its_company CHECK (key ~ ('^own' || legal_entity_id || '_[a-z0-9_]{2,40}$')),
            ADD CONSTRAINT connect_proposals_became_one CHECK ((state = 'written') = (became_id IS NOT NULL)),
            ADD CONSTRAINT connect_proposals_lists CHECK (jsonb_typeof(lines) = 'array' AND jsonb_typeof(authors) = 'array' AND jsonb_array_length(authors) > 0 AND jsonb_typeof(pages) = 'array')");
        // One is worked on at a time: two that go on from the same version would each forget what the other changed.
        DB::statement("CREATE UNIQUE INDEX connect_proposals_one_open ON connect_proposals (key) WHERE state IN ('open', 'reading')");
    }

    public function down(): void
    {
        Schema::dropIfExists('connect_proposals');
        Schema::dropIfExists('connect_manifests');
        DB::unprepared('DROP FUNCTION IF EXISTS connect_manifests_never_change()');
    }
};
