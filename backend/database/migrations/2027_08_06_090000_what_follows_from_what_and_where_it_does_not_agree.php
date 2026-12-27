<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which payment pays which order, which payout pays which payments, which movement of the bank is which payout, and the
 * cases where two sides that belong together do not say the same.
 *
 * A side is a fact of a source or a record of the mirror, named by its number and never copied. A tie is ended and never
 * removed, and so is a case: whatever was believed on a day can be read again.
 */
return new class extends Migration
{
    private const SIDES = "('order', 'invoice', 'charge', 'refund', 'dispute', 'payout', 'movement', 'parcel', 'return', 'supply', 'freight')";

    private const KINDS = "('order_invoice', 'invoice_payment', 'payment_payout', 'payout_bank', 'refund', 'cod', 'stock', 'fee')";

    /** An order goes by its number among people, with or without a hash before it. */
    private const NUMBERS = ['fabric_orders' => 'number', 'fabric_charges' => 'order_number', 'fabric_parcels' => 'order_number'];

    public function up(): void
    {
        foreach (self::NUMBERS as $table => $column) {
            DB::statement("CREATE INDEX {$table}_plain_number ON {$table} (legal_entity_id, (lower(btrim({$column}, ' #')))) WHERE {$column} IS NOT NULL");
        }

        Schema::create('fabric_ties', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();

            foreach (['from', 'to'] as $side) {
                $table->string($side.'_kind', 10);
                // `source:12` or `odoo:3`. The source stands beside it, so that the database knows whose it is.
                $table->string($side.'_origin', 28);
                $table->unsignedBigInteger($side.'_source_id')->nullable();
                $table->string($side.'_key', 200);
                // The day of that side, so that what usually takes how long can be counted.
                $table->date($side.'_day');
                $table->foreign([$side.'_source_id', 'legal_entity_id'], 'fabric_ties_'.$side.'_its_source')->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
                $table->index([$side.'_source_id', 'legal_entity_id']);
                $table->index(['legal_entity_id', $side.'_day']);
            }

            $table->string('how', 14);
            $table->string('rule', 40);
            $table->unsignedSmallInteger('rule_version')->default(1);
            // What part of the first side belongs to the second, in the currency of the first. Empty is not known.
            $table->decimal('amount', 20, 6)->nullable();
            $table->char('currency', 3)->nullable();
            // What the second side has of it, in its own currency, after what was kept back of this very part.
            $table->decimal('to_amount', 20, 6)->nullable();
            $table->char('to_currency', 3)->nullable();
            $table->decimal('rate', 24, 12)->nullable();
            $table->date('rate_on')->nullable();
            $table->string('state', 8);
            $table->jsonb('evidence')->default('[]');
            $table->jsonb('against')->default('[]');
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at', 6)->nullable();
            $table->string('why', 500)->nullable();
            $table->timestampTz('valid_from', 6)->useCurrent();
            $table->timestampTz('valid_to', 6)->nullable();
            $table->index('decided_by');
        });
        DB::statement('ALTER TABLE fabric_ties
            ADD CONSTRAINT fabric_ties_from_known CHECK (from_kind IN '.self::SIDES.'),
            ADD CONSTRAINT fabric_ties_to_known CHECK (to_kind IN '.self::SIDES."),
            ADD CONSTRAINT fabric_ties_how_known CHECK (how IN ('reference', 'batch', 'amount_and_day', 'person')),
            ADD CONSTRAINT fabric_ties_state_known CHECK (state IN ('proposed', 'tied', 'refused', 'undone')),
            ADD CONSTRAINT fabric_ties_from_told CHECK ((from_source_id IS NULL AND from_origin ~ '^odoo:[1-9][0-9]*$') OR (from_source_id IS NOT NULL AND from_origin = 'source:' || from_source_id)),
            ADD CONSTRAINT fabric_ties_to_told CHECK ((to_source_id IS NULL AND to_origin ~ '^odoo:[1-9][0-9]*$') OR (to_source_id IS NOT NULL AND to_origin = 'source:' || to_source_id)),
            ADD CONSTRAINT fabric_ties_two_sides CHECK ((from_kind, from_origin, from_key) IS DISTINCT FROM (to_kind, to_origin, to_key)),
            ADD CONSTRAINT fabric_ties_an_equal_amount_proves_nothing CHECK (how <> 'amount_and_day' OR state <> 'tied' OR decided_by IS NOT NULL),
            ADD CONSTRAINT fabric_ties_a_person_says_why CHECK ((how <> 'person' AND state <> 'refused') OR (decided_by IS NOT NULL AND why IS NOT NULL)),
            ADD CONSTRAINT fabric_ties_an_amount_has_its_currency CHECK ((amount IS NULL OR currency ~ '^[A-Z]{3}$') AND (to_amount IS NULL OR to_currency ~ '^[A-Z]{3}$')),
            ADD CONSTRAINT fabric_ties_a_rate_has_its_day CHECK ((rate IS NULL) = (rate_on IS NULL) AND (rate IS NULL OR rate > 0)),
            ADD CONSTRAINT fabric_ties_shaped CHECK (jsonb_typeof(evidence) = 'array' AND jsonb_typeof(against) = 'array'),
            ADD CONSTRAINT fabric_ties_undone_is_over CHECK (state <> 'undone' OR valid_to IS NOT NULL),
            ADD CONSTRAINT fabric_ties_over_after_it_began CHECK (valid_to IS NULL OR valid_to >= valid_from)");
        // The same pair stands once, whoever found it.
        DB::statement('CREATE UNIQUE INDEX fabric_ties_a_pair_once ON fabric_ties (legal_entity_id, from_origin, from_key, to_origin, to_key, from_kind, to_kind) WHERE valid_to IS NULL');
        DB::statement('CREATE INDEX fabric_ties_by_the_second ON fabric_ties (legal_entity_id, to_origin, to_key, to_kind) WHERE valid_to IS NULL');
        DB::statement("CREATE INDEX fabric_ties_asked ON fabric_ties (legal_entity_id, to_kind, id) WHERE state = 'proposed' AND valid_to IS NULL");

        Schema::create('fabric_tie_looks', static function (Blueprint $table): void {
            $table->foreignId('legal_entity_id')->primary()->constrained('legal_entities')->restrictOnDelete();
            // What came in up to this moment was looked at.
            $table->timestampTz('seen_until', 6);
            $table->timestampTz('looked_at', 6);
        });

        Schema::create('fabric_case_rules', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            // A kind of case with the difference that is let pass, or `by_hand` with the amount one person alone may accept.
            $table->string('kind', 16);
            $table->unsignedInteger('version');
            $table->decimal('amount', 20, 6);
            $table->char('currency', 3);
            $table->decimal('percent', 7, 4)->nullable();
            $table->string('state', 8)->default('proposed');
            $table->string('why', 500);
            $table->foreignId('proposed_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('proposed_at', 6)->useCurrent();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('approved_at', 6)->nullable();
            $table->timestampTz('ended_at', 6)->nullable();

            $table->unique(['legal_entity_id', 'kind', 'version']);
            $table->unique(['id', 'legal_entity_id'], 'fabric_case_rules_whose');
            $table->index('proposed_by');
            $table->index('approval_id');
            $table->index('approved_by');
        });
        DB::statement("ALTER TABLE fabric_case_rules
            ADD CONSTRAINT fabric_case_rules_kind_known CHECK (kind = 'by_hand' OR kind IN ".self::KINDS."),
            ADD CONSTRAINT fabric_case_rules_state_known CHECK (state IN ('proposed', 'approved', 'refused', 'ended')),
            ADD CONSTRAINT fabric_case_rules_amount_said CHECK (amount >= 0 AND currency ~ '^[A-Z]{3}$' AND (percent IS NULL OR percent BETWEEN 0 AND 100)),
            ADD CONSTRAINT fabric_case_rules_approved_by_somebody CHECK (state NOT IN ('approved', 'ended') OR (approved_by IS NOT NULL AND approved_at IS NOT NULL))");
        DB::statement("CREATE UNIQUE INDEX fabric_case_rules_one_in_force ON fabric_case_rules (legal_entity_id, kind) WHERE state = 'approved'");

        Schema::create('fabric_cases', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('kind', 16);
            // What it is about: one fact by its number, or all of a day that wait for the same (`day:2027-02-28`).
            $table->string('about_kind', 10);
            $table->string('about_origin', 28);
            $table->unsignedBigInteger('connect_source_id')->nullable();
            $table->string('about_key', 200);
            // `KWD`, or `pcs` where it is counted and not paid.
            $table->char('currency', 3);
            $table->decimal('expected', 20, 6)->nullable();
            $table->decimal('observed', 20, 6)->nullable();
            $table->decimal('difference', 20, 6);
            $table->decimal('tolerance', 20, 6);
            $table->unsignedBigInteger('fabric_case_rule_id')->nullable();
            $table->string('reason', 20);
            // What of the way from one side to the other is known: `[{code, amount}]`.
            $table->jsonb('parts')->default('[]');
            $table->jsonb('evidence')->default('{}');
            // How many facts are in it.
            $table->unsignedInteger('counted')->default(1);
            $table->date('on_day');
            // Up to here it is only late, and not wrong. Empty where nobody knows how long this one usually takes.
            $table->date('due_on')->nullable();
            $table->string('state', 10);
            $table->char('mark', 32);
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestampTz('opened_at', 6)->useCurrent();
            $table->timestampTz('moved_at', 6)->useCurrent();
            $table->timestampTz('closed_at', 6)->nullable();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->string('why', 500)->nullable();

            $table->unique(['legal_entity_id', 'kind', 'about_origin', 'about_kind', 'about_key', 'currency'], 'fabric_cases_one_for_one_thing');
            $table->unique(['id', 'legal_entity_id'], 'fabric_cases_whose');
            $table->foreign(['connect_source_id', 'legal_entity_id'], 'fabric_cases_of_its_source')->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->foreign(['fabric_case_rule_id', 'legal_entity_id'], 'fabric_cases_by_its_rule')->references(['id', 'legal_entity_id'])->on('fabric_case_rules')->restrictOnDelete();
            $table->index(['connect_source_id', 'legal_entity_id']);
            $table->index(['fabric_case_rule_id', 'legal_entity_id']);
            $table->index('accepted_by');
            $table->index('approval_id');
            $table->index(['legal_entity_id', 'state', 'kind', 'on_day']);
            $table->index(['legal_entity_id', 'moved_at']);
        });
        DB::statement('ALTER TABLE fabric_cases
            ADD CONSTRAINT fabric_cases_kind_known CHECK (kind IN '.self::KINDS.'),
            ADD CONSTRAINT fabric_cases_about_known CHECK (about_kind IN '.self::SIDES."),
            ADD CONSTRAINT fabric_cases_origin_told CHECK ((connect_source_id IS NULL AND about_origin ~ '^odoo:[1-9][0-9]*$') OR (connect_source_id IS NOT NULL AND about_origin = 'source:' || connect_source_id)),
            ADD CONSTRAINT fabric_cases_reason_known CHECK (reason IN ('timing', 'fee', 'fx', 'split', 'reserve', 'discrepancy', 'not_enough_evidence', 'agreed', 'gone')),
            ADD CONSTRAINT fabric_cases_state_known CHECK (state IN ('open', 'explained', 'settled', 'accepted', 'reopened')),
            ADD CONSTRAINT fabric_cases_two_sides CHECK (currency ~ '^([A-Z]{3}|pcs)$' AND difference = coalesce(expected, 0) - coalesce(observed, 0) AND tolerance >= 0),
            ADD CONSTRAINT fabric_cases_shaped CHECK (jsonb_typeof(parts) = 'array' AND jsonb_typeof(evidence) = 'object'),
            ADD CONSTRAINT fabric_cases_accepted_by_somebody CHECK ((state = 'accepted') = (accepted_by IS NOT NULL) AND (state <> 'accepted' OR why IS NOT NULL)),
            ADD CONSTRAINT fabric_cases_closed_has_its_day CHECK ((state IN ('settled', 'accepted')) = (closed_at IS NOT NULL))");
        // The page of a company: the largest first, in one currency or all.
        DB::statement("CREATE INDEX fabric_cases_unsettled ON fabric_cases (legal_entity_id, (abs(difference)) DESC, id) WHERE state IN ('open', 'reopened', 'explained')");

        Schema::create('fabric_case_steps', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('fabric_case_id');
            $table->string('what', 10);
            $table->string('state', 10);
            $table->string('reason', 20);
            $table->decimal('expected', 20, 6)->nullable();
            $table->decimal('observed', 20, 6)->nullable();
            // The person, or empty where what was read moved it.
            $table->foreignId('made_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('why', 500)->nullable();
            // The tie a person made or took back in it.
            $table->unsignedBigInteger('fabric_tie_id')->nullable();
            $table->timestampTz('made_at', 6)->useCurrent();

            $table->foreign(['fabric_case_id', 'legal_entity_id'], 'fabric_case_steps_of_its_case')->references(['id', 'legal_entity_id'])->on('fabric_cases')->cascadeOnDelete();
            $table->foreign('fabric_tie_id')->references('id')->on('fabric_ties')->nullOnDelete();
            $table->index(['fabric_case_id', 'legal_entity_id', 'id']);
            $table->index('fabric_tie_id');
            $table->index('made_by');
        });
        DB::statement("ALTER TABLE fabric_case_steps
            ADD CONSTRAINT fabric_case_steps_what_known CHECK (what IN ('opened', 'moved', 'explained', 'settled', 'reopened', 'accepted', 'asked', 'refused', 'tied', 'untied')),
            ADD CONSTRAINT fabric_case_steps_state_known CHECK (state IN ('open', 'explained', 'settled', 'accepted', 'reopened')),
            ADD CONSTRAINT fabric_case_steps_by_hand_says_why CHECK (what NOT IN ('accepted', 'asked', 'refused', 'tied', 'untied') OR (made_by IS NOT NULL AND why IS NOT NULL))");
    }

    public function down(): void
    {
        foreach (['fabric_case_steps', 'fabric_cases', 'fabric_case_rules', 'fabric_tie_looks', 'fabric_ties'] as $table) {
            Schema::dropIfExists($table);
        }

        foreach (array_keys(self::NUMBERS) as $table) {
            DB::statement("DROP INDEX IF EXISTS {$table}_plain_number");
        }
    }
};
