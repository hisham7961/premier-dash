<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One thing that several sources tell of: what it is, what every source calls it, how we know, and what was decided.
 *
 * Things are linked and never merged. A link is ended and never removed, so that whatever was believed on a day can be
 * read again and taken back.
 */
return new class extends Migration
{
    private const KINDS = "('product', 'customer', 'supplier', 'order', 'campaign', 'project', 'place')";

    public function up(): void
    {
        Schema::create('fabric_entities', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('kind', 12);
            // What people call it. A customer has none: they are a number.
            $table->string('name', 500)->nullable();
            $table->string('state', 8)->default('stands');
            // The one it became part of, always the one that stands.
            $table->unsignedBigInteger('joined_into_id')->nullable();
            // What somebody read before they decided. It moves with every change of its links.
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestampsTz(6);

            $table->unique(['id', 'legal_entity_id', 'kind'], 'fabric_entities_whose');
            $table->index(['legal_entity_id', 'kind', 'state']);
            $table->index('joined_into_id');
        });
        DB::statement('ALTER TABLE fabric_entities
            ADD CONSTRAINT fabric_entities_kind_known CHECK (kind IN '.self::KINDS."),
            ADD CONSTRAINT fabric_entities_state_known CHECK (state IN ('stands', 'joined')),
            ADD CONSTRAINT fabric_entities_joined_says_where CHECK ((state = 'joined') = (joined_into_id IS NOT NULL) AND joined_into_id <> id),
            ADD CONSTRAINT fabric_entities_nobody_by_name CHECK (kind <> 'customer' OR name IS NULL),
            ADD CONSTRAINT fabric_entities_joined_into_its_own FOREIGN KEY (joined_into_id, legal_entity_id, kind) REFERENCES fabric_entities (id, legal_entity_id, kind)");
        DB::statement('CREATE INDEX fabric_entities_name_trgm ON fabric_entities USING gin (name gin_trgm_ops) WHERE name IS NOT NULL');

        Schema::create('fabric_entity_links', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->string('kind', 12);
            $table->unsignedBigInteger('fabric_entity_id');
            // `source:12` or `odoo:3`. The source stands beside it, so that the database knows whose it is.
            $table->string('origin', 28);
            $table->unsignedBigInteger('connect_source_id')->nullable();
            $table->string('key', 200);
            $table->string('state', 10);
            // How it was found: a number one side names, a code both carry, a person's digest, a rule, or somebody said so.
            $table->string('way', 8);
            $table->string('rule', 40);
            $table->unsignedSmallInteger('rule_version')->default(1);
            $table->string('sureness', 8);
            // What speaks for it and what against it, as codes with values that may be shown.
            $table->jsonb('evidence')->default('[]');
            $table->jsonb('against')->default('[]');
            // What this key said of itself when it was looked at, and what the others of the thing said. A decision holds as long as these do.
            $table->char('mark', 32);
            $table->jsonb('told')->default('{}');
            // The money of its sources that hangs on it, in one currency. Empty is not known or in several.
            $table->decimal('worth', 20, 6)->nullable();
            $table->char('currency', 3)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at', 6)->nullable();
            $table->string('why', 500)->nullable();
            $table->timestampTz('valid_from', 6)->useCurrent();
            $table->timestampTz('valid_to', 6)->nullable();

            // A key of its kind, in its own company, and of a source of that company. Not held by the program.
            $table->foreign(['fabric_entity_id', 'legal_entity_id', 'kind'], 'fabric_entity_links_of_its_kind')->references(['id', 'legal_entity_id', 'kind'])->on('fabric_entities')->restrictOnDelete();
            $table->foreign(['connect_source_id', 'legal_entity_id'], 'fabric_entity_links_of_its_source')->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->index(['fabric_entity_id', 'state']);
            $table->index(['connect_source_id', 'legal_entity_id']);
            $table->index('decided_by');
            $table->index(['legal_entity_id', 'kind', 'origin', 'key']);
            // The newest of a company, asked before every kept answer.
            $table->index(['legal_entity_id', 'id']);
        });
        DB::statement('ALTER TABLE fabric_entity_links
            ADD CONSTRAINT fabric_entity_links_kind_known CHECK (kind IN '.self::KINDS."),
            ADD CONSTRAINT fabric_entity_links_state_known CHECK (state IN ('proposed', 'linked', 'rejected', 'undone')),
            ADD CONSTRAINT fabric_entity_links_way_known CHECK (way IN ('number', 'code', 'rule', 'person', 'model')),
            ADD CONSTRAINT fabric_entity_links_sureness_known CHECK (sureness IN ('certain', 'likely', 'weak')),
            ADD CONSTRAINT fabric_entity_links_origin_told CHECK ((connect_source_id IS NULL AND origin ~ '^odoo:[1-9][0-9]*$') OR (connect_source_id IS NOT NULL AND origin = 'source:' || connect_source_id)),
            ADD CONSTRAINT fabric_entity_links_shaped CHECK (jsonb_typeof(evidence) = 'array' AND jsonb_typeof(against) = 'array' AND jsonb_typeof(told) = 'object'),
            ADD CONSTRAINT fabric_entity_links_worth_in_one_currency CHECK (worth IS NULL OR currency ~ '^[A-Z]{3}$'),
            ADD CONSTRAINT fabric_entity_links_undone_is_over CHECK (state <> 'undone' OR valid_to IS NOT NULL),
            ADD CONSTRAINT fabric_entity_links_over_after_it_began CHECK (valid_to IS NULL OR valid_to >= valid_from)");
        // One key of an origin hangs on one thing at a time, and one question about it is asked once.
        DB::statement("CREATE UNIQUE INDEX fabric_entity_links_one_thing_at_a_time ON fabric_entity_links (legal_entity_id, kind, origin, key) WHERE state = 'linked' AND valid_to IS NULL");
        DB::statement("CREATE UNIQUE INDEX fabric_entity_links_asked_once ON fabric_entity_links (fabric_entity_id, origin, key) WHERE state = 'proposed' AND valid_to IS NULL");
        DB::statement("CREATE UNIQUE INDEX fabric_entity_links_refused_once ON fabric_entity_links (fabric_entity_id, origin, key) WHERE state = 'rejected' AND valid_to IS NULL");
        // The queue: what is worth most first.
        DB::statement("CREATE INDEX fabric_entity_links_queue ON fabric_entity_links (legal_entity_id, (coalesce(worth, 0)) DESC, id) WHERE state = 'proposed' AND valid_to IS NULL");
        DB::statement("CREATE INDEX fabric_entity_links_queue_of_a_kind ON fabric_entity_links (legal_entity_id, kind, (coalesce(worth, 0)) DESC, id) WHERE state = 'proposed' AND valid_to IS NULL");

        Schema::create('fabric_entity_changes', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->string('kind', 12);
            $table->unsignedBigInteger('fabric_entity_id');
            // The other thing of it: the one that went into this one, or the one that was taken out of it.
            $table->unsignedBigInteger('other_entity_id')->nullable();
            $table->string('act', 8);
            // Which links it ended and which it began. Taking it back turns exactly these round.
            $table->jsonb('ended')->default('[]');
            $table->jsonb('begun')->default('[]');
            $table->string('why', 500);
            // Empty where a rule did it.
            $table->foreignId('made_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('made_at', 6)->useCurrent();
            $table->unsignedBigInteger('undone_by_id')->nullable();

            $table->foreign(['fabric_entity_id', 'legal_entity_id', 'kind'], 'fabric_entity_changes_of_its_kind')->references(['id', 'legal_entity_id', 'kind'])->on('fabric_entities')->restrictOnDelete();
            $table->foreign(['other_entity_id', 'legal_entity_id', 'kind'], 'fabric_entity_changes_other_of_its_kind')->references(['id', 'legal_entity_id', 'kind'])->on('fabric_entities')->restrictOnDelete();
            $table->foreign('undone_by_id')->references('id')->on('fabric_entity_changes')->restrictOnDelete();
            $table->index(['legal_entity_id', 'id']);
            $table->index('fabric_entity_id');
            $table->index('other_entity_id');
            $table->index('undone_by_id');
            $table->index('made_by');
        });
        DB::statement("ALTER TABLE fabric_entity_changes
            ADD CONSTRAINT fabric_entity_changes_act_known CHECK (act IN ('link', 'reject', 'split', 'join', 'undo')),
            ADD CONSTRAINT fabric_entity_changes_shaped CHECK (jsonb_typeof(ended) = 'array' AND jsonb_typeof(begun) = 'array')");
    }

    public function down(): void
    {
        Schema::dropIfExists('fabric_entity_changes');
        Schema::dropIfExists('fabric_entity_links');
        Schema::dropIfExists('fabric_entities');
    }
};
