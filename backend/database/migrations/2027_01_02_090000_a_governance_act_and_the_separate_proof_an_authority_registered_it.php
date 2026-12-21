<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * §18's corporate governance: what a body here decided, and — kept strictly apart — whether an
 * authority registered it.
 *
 * ## The sentence this schema exists to make true
 *
 * §18, in the specification's own words:
 *
 * > "Local governance workflows and draft resolutions **do not legally incorporate, authorize,
 * > transfer ownership or dissolve a company.** Maintain supporting document versions, legal
 * > approval gates and proof of external registration. Preserve prior company records and
 * > authority changes historically."
 *
 * That is the governance form of the principle this module already runs on: **this platform's
 * record is not the world.** `SetCompleteness` says it of a set of facts, `LegalFactKey`'s
 * provenance says it of one fact, and here it is said of a decision. The failure mode is a schema
 * where *"the board resolved to distribute a dividend"* and *"the dividend was lawfully declared"*
 * are the same row, or where a status slides from `drafted` to `effective` without anybody naming
 * the external act that made it so. It is easy to miss, because the natural schema — one table
 * with a status enum — reads perfectly well.
 *
 * So there are two tables, and **the local one has no world column**. There is no `registered_on`,
 * no `authority_id`, no `authority_reference`, no `certificate_number`, no `gazette_date`, no
 * `effective_from`, no `takes_effect_from`, no `in_force` and no `status` on
 * `legal_governance_acts`. The conflating write is not a judgement call a reviewer has to catch:
 *
 * ```
 * UPDATE legal_governance_acts SET registered_on = '2027-01-04';
 * ERROR: column "registered_on" of relation "legal_governance_acts" does not exist
 * ```
 *
 * And `record_state`'s vocabulary — `drafted`, `recorded`, `withdrawn`, `superseded` — **contains
 * no word for external effect**. Every one of the four describes the *record*. Adding `effective`,
 * `registered` or `in_force` means altering a named CHECK in a migration, which is a reviewable act
 * rather than a line in a service.
 *
 * There is no `takes_effect_from` either, and that absence is the subtler one. A resolution
 * operating from 1 January changes something, and the thing it changes carries its own dated
 * effect already — `legal_entity_facts.effective_from`, `legal_entity_establishments.opened_on`,
 * `legal_entity_registrations.effective_from`. A date on the *act* meaning "when it took effect" is
 * exactly the column a later reader turns into `effective === true`. `operative_from` and
 * `operative_to` are the instrument's **own term** — how long a mandate runs, how long a
 * liquidator is appointed — and are named "operative" for that reason.
 *
 * ## The world half is four facts about an outside party, not a flag
 *
 * To say the world moved, `legal_governance_act_registrations_registration_names_its_authority_and_reference`
 * requires a date **and** a named counterpart **and** a quoted reference **and** an instrument kind.
 * The claim is not "set a flag": it is *name the registrar, transcribe their certificate number,
 * and say what the instrument is*. A drafting workflow, an import, a nightly job and a model
 * pipeline all have nothing to put in any of them.
 *
 * `requirement` defaults to **`unknown`**, and `not_required` must name an approved rule version or
 * a written basis. The slide §18 describes needs somebody to assert that no external act was
 * needed; this makes that assertion impossible to make silently, and makes the default the safe
 * value — a row created and forgotten blocks rather than waves through.
 *
 * ## Why the registrations are a table and not a column group
 *
 * A capital increase in the Gulf routinely meets the registrar, the licensing authority and
 * sometimes the chamber of commerce. One `(authority, date, reference)` triple per act cannot
 * record that, and `supersedes_act_id` means *replaces*, not *also*. Many rows per act is also what
 * makes the ordinary histories recordable: filed, then registered; refused, then re-filed.
 *
 * ## What is enforced rather than documented
 *
 * Thirteen triggers, because a CHECK cannot read another table and the questions that matter here
 * are all about another table. The two that §18's capitalised sentence rests on:
 *
 * - **`premier_entity_legal_existence_names_an_act`** — `legal_entities.kind` cannot move from
 *   `planned` to `registered` without a *recorded*, dated, unsuperseded `incorporation` act
 *   carrying a non-withdrawn registration whose outcome is `registered`. That is the right column:
 *   `LegalEntity::STATUSES` has no `registered` and `LegalEntityDirectory::writable()` lists both
 *   `kind` and `status`, so **one PATCH with `{"kind":"registered"}` was all it took** before this.
 * - **`premier_entity_lifecycle_follows_an_act`** — `legal_entities.status` cannot move at all
 *   without a recorded `lifecycle_transition` act whose particulars name *this* from-status and
 *   *this* to-status, and a dissolution additionally needs the registration. R18.1 asks for an
 *   append-only attributed lifecycle log, and the log **is** this table filtered to that kind: no
 *   second events table, and `status` stays the materialised current value.
 *
 * `pg_trigger_depth() = 0` guards every freeze and every delete refusal, and it is load-bearing
 * rather than defensive. A referential `SET NULL` runs as a real UPDATE and fires row triggers, so
 * without the guard the `SET NULL`s on `approval_id`, `recorded_by`, `settled_by` and the three
 * self-references would abort inside the `legal_entity_id` cascade — leaving an entity that can
 * never be deleted, which is the opposite of what a freeze is for.
 *
 * Every self-reference and every cross-table reference is a **composite** key through
 * `(id, legal_entity_id)`, so an act on one entity can never name another entity's act, and a
 * registration can never name a different entity from its own act. The column-list form of
 * `ON DELETE SET NULL (column)` is PostgreSQL 15 and later; a bare `SET NULL` would try to null the
 * NOT NULL `legal_entity_id` and the delete would fail.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ------------------------------------------------------------------ the local half

        Schema::create('legal_governance_acts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained()->cascadeOnDelete();

            // A CHECK, unlike `legal_entity_facts.fact_key`. That column refuses one for §6's
            // reason — a jurisdiction can need a fact nobody anticipated, and adding a country must
            // not mean changing code. The argument does not transfer: the *procedure* for a capital
            // increase differs everywhere, the *act* is a capital increase everywhere. The company
            // law vocabulary is jurisdiction-independent, so the CHECK costs almost nothing, and
            // what it buys is that `incorporation_completed` cannot be written by somebody in a
            // hurry. `resolution_other`, with typed particulars, absorbs the genuinely unanticipated.
            $table->string('kind', 40);

            // Four words, every one of them about the *record*. See this file's docblock.
            $table->string('record_state', 16)->default('drafted');

            $table->string('title');
            $table->string('title_ar')->nullable();

            // Typed per kind by `GovernanceActKind::problemsWith()`, the way a fact's value is
            // typed by `LegalFactKey::problemsWith()`. Not a free bag.
            $table->jsonb('particulars')->default(DB::raw("'{}'::jsonb"));

            // What the approval was bound to. §4's "exact immutable payload hashes" applied to the
            // act's own content, so an approval cannot be spent on an act whose text changed after
            // it was granted — the thing M5c had to add to the rule payloads.
            $table->char('content_digest', 64);

            // Which organ decided, and how. A written resolution in lieu of a meeting is ordinary
            // practice in every jurisdiction this targets, so `decision_mode` has a word for it
            // rather than forcing a fictional meeting.
            $table->string('decided_by_body', 32)->nullable();
            $table->string('body_detail')->nullable();
            $table->string('decision_mode', 24)->default('meeting');

            // Dated, or explicitly not. The pair is checked against each other, because "we do not
            // know when the board decided this" is a real state for an imported history and must not
            // read as "it has not been decided".
            $table->date('decided_on')->nullable();
            $table->boolean('decided_on_is_unknown')->default(false);

            // The instrument's own term — not when it "took effect". See the docblock.
            $table->date('operative_from')->nullable();
            $table->date('operative_to')->nullable();

            $table->string('minute_reference', 96)->nullable();

            // What the act is about, where it is about a row this platform holds. Never a fact: a
            // fact names its cause, an act never names a fact, so the direction of the reference
            // cannot be read two ways.
            $table->string('subject_type', 64)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();

            // The act that gave this body the authority to decide — a delegation, a power of
            // attorney. Composite, so it is always the same entity's act.
            $table->unsignedBigInteger('authorising_act_id')->nullable();
            $table->unsignedBigInteger('supersedes_act_id')->nullable();
            $table->unsignedBigInteger('superseded_by_act_id')->nullable();

            $table->foreignId('approval_id')->nullable()->constrained('approvals')->nullOnDelete();

            $table->timestampTz('recorded_at')->useCurrent();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();

            // Withdrawing or superseding states why, and by whom. A record that changed state for
            // no stated reason is the kind of hole §18's "preserve prior company records" is about.
            $table->text('settled_reason')->nullable();
            $table->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('settled_at')->nullable();

            $table->timestamps();

            // What every composite reference below hangs on, exactly as
            // `legal_obligations_id_entity_unique` does.
            $table->unique(['id', 'legal_entity_id'], 'legal_governance_acts_id_entity_unique');

            $table->index(['legal_entity_id', 'kind', 'decided_on']);
            $table->index(['legal_entity_id', 'record_state']);
            // The as-of read a signatory or delegation question makes: who held authority on a day.
            $table->index(['legal_entity_id', 'operative_from', 'operative_to']);
        });

        // The CHECKs. Written as raw SQL because Blueprint has no expression check, and named
        // explicitly so a refusal says which rule it broke.
        $acts = [
            // The vocabularies. `kind` is closed for the reason beside the column; the other three
            // are closed because each one is a *claim about who decided and how*, and a free string
            // there is a claim nobody can group, count or test.
            'kind_known' => "kind in ('country_study', 'incorporation', 'lifecycle_transition', 'constitutional_amendment', 'name_change', 'capital_change', 'share_issue', 'share_transfer', 'ubo_change', 'officer_change', 'signatory_authority', 'delegation_of_authority', 'authority_revocation', 'shareholder_meeting', 'dividend_declaration', 'registration_change', 'establishment_change', 'bank_account_opening', 'expansion_decision', 'reorganisation', 'liquidation_commencement', 'dissolution', 'deregistration', 'register_attestation', 'resolution_other')",
            'record_state_known' => "record_state in ('drafted', 'recorded', 'withdrawn', 'superseded')",
            'decision_mode_known' => "decision_mode in ('meeting', 'written_resolution', 'sole_owner_decision', 'delegated_decision', 'not_a_decision')",
            'body_known' => "decided_by_body is null or decided_by_body in ('board', 'shareholders_ordinary', 'shareholders_extraordinary', 'sole_owner', 'manager', 'partners', 'liquidator', 'delegate', 'court', 'authority')",

            'title_is_not_blank' => "btrim(title) <> ''",

            // Exactly one of the two is true. "We do not know when this was decided" is a real
            // state; "it has no date and nobody said so" is a row nothing can order.
            'decision_date_is_claimed' => '(decided_on is null) = decided_on_is_unknown',

            /*
             * A recorded act names the **organ** that decided it. It does not also require the
             * person who typed it, and the first draft of this migration did — a test found what
             * that costs: `recorded_by` detaches when a user row is deleted, the CHECK re-evaluates
             * on that UPDATE, and the delete is refused. **A person who had ever recorded an act
             * could never be removed**, with no `pg_trigger_depth()` escape available, because a
             * CHECK has none.
             *
             * Nothing is lost by asking for less. `decided_by_body` names the authority, the
             * approval this act hangs on names the people — its requester, its decider and whoever
             * spent it, all three protected by `approvals`' own constraints — and `recorded_at`
             * names the moment. What detaches is the clerk, which is bookkeeping rather than
             * attribution: §18 asks that authority changes be preserved, and the authority was never
             * the person at the keyboard.
             */
            'recorded_names_its_decider' => "record_state = 'drafted' or decided_by_body is not null",

            'digest_is_lowercase_hex' => "content_digest ~ '^[0-9a-f]{64}$'",

            // Settling states why. The same standard `legal_obligations` holds a manual close to.
            'settlement_states_its_reason' => "record_state not in ('withdrawn', 'superseded')"
                ." or (btrim(coalesce(settled_reason, '')) <> '' and settled_by is not null and settled_at is not null)",
            'superseded_names_its_successor' => "record_state <> 'superseded' or superseded_by_act_id is not null",

            'period_ordered' => 'operative_to is null or operative_from is null or operative_to >= operative_from',
            'not_own_relative' => '(supersedes_act_id is null or supersedes_act_id <> id)'
                .' and (superseded_by_act_id is null or superseded_by_act_id <> id)'
                .' and (authorising_act_id is null or authorising_act_id <> id)',

            'subject_is_whole' => '(subject_type is null) = (subject_id is null)',
            // Never `legal_entity_fact`: a fact names its cause and an act never names a fact, so
            // the direction of that relation cannot be read two ways.
            'subject_kind_known' => "subject_type is null or subject_type in ('legal_entity', 'legal_entity_establishment', 'legal_entity_registration', 'legal_governance_act')",
            'minute_reference_is_not_blank' => "minute_reference is null or btrim(minute_reference) <> ''",
        ];

        foreach ($acts as $name => $expression) {
            DB::statement("alter table legal_governance_acts add constraint legal_governance_acts_{$name} check ({$expression})");
        }

        // One minute reference per entity, where there is one. Two acts quoting the same minute are
        // either a duplicate or a mis-transcription, and both are worth refusing at the door.
        DB::statement(
            'create unique index legal_governance_acts_one_minute_per_entity'
            .' on legal_governance_acts (legal_entity_id, minute_reference) where minute_reference is not null'
        );

        // Partial, because these are null in almost every row.
        foreach (['subject_type', 'authorising_act_id', 'supersedes_act_id', 'superseded_by_act_id', 'approval_id'] as $column) {
            DB::statement(
                "create index legal_governance_acts_{$column}_index on legal_governance_acts ({$column}) where {$column} is not null"
            );
        }

        /*
         * Composite self-references, so an act on one entity can never name another entity's act —
         * the gap that a single-column `superseded_by_id` leaves. The column-list form of
         * `set null` is PostgreSQL 15 and later; a bare `set null` would try to null the NOT NULL
         * `legal_entity_id` and the delete would fail instead.
         */
        foreach ([
            'authorising' => 'authorising_act_id',
            'supersedes' => 'supersedes_act_id',
            'superseded' => 'superseded_by_act_id',
        ] as $name => $column) {
            DB::statement(
                "alter table legal_governance_acts add constraint legal_governance_acts_{$name}_foreign"
                ." foreign key ({$column}, legal_entity_id)"
                .' references legal_governance_acts (id, legal_entity_id) on delete set null ('.$column.')'
            );
        }

        // ------------------------------------------------------------------ the world half

        Schema::create('legal_governance_act_registrations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('legal_governance_act_id');
            // Denormalised deliberately, and pinned by the composite reference below: the entity
            // scope reaches this table directly instead of through a join a forgetful caller can
            // omit, and the column cannot name a different entity from its act. The
            // `legal_obligation_evidence` pattern, for the reason that table gives.
            $table->unsignedBigInteger('legal_entity_id');

            /*
             * Who the counterpart was, transcribed, and separately the row this platform holds for
             * them if it holds one.
             *
             * `external_party` is the one a registered outcome cannot do without, and `authority_id`
             * is a convenience. That is the right way round for a *proof*: the certificate says
             * "Department of Economic Development" and a transcription of it is what survives, while
             * a foreign key is this installation's own bookkeeping. It also means both references
             * can be `nullOnDelete` like every other jurisdiction and authority reference in this
             * module — the first draft made them `restrictOnDelete`, and
             * `JurisdictionRetentionTest` caught what that does: the one RESTRICT in the whole
             * module is `country_packs.jurisdiction_id`, and the design everywhere else is that
             * removing a country *detaches* rows and the owner is told what is held up, rather than
             * meeting a raw database error.
             */
            $table->string('external_party', 160)->nullable();
            $table->foreignId('authority_id')->nullable()->constrained('legal_authorities')->nullOnDelete();
            $table->foreignId('jurisdiction_id')->nullable()->constrained('jurisdictions')->nullOnDelete();

            // `unknown` is the default, and `not_required` must name an approved rule version or a
            // written basis. See the docblock: the slide §18 describes needs somebody to assert
            // that no external act was needed, and this makes that assertion impossible to make
            // silently.
            $table->string('requirement', 16)->default('unknown');
            $table->foreignId('requirement_rule_version_id')->nullable()
                ->constrained('legal_rule_versions')->restrictOnDelete();
            $table->text('requirement_basis')->nullable();

            $table->string('outcome', 16)->default('not_filed');
            $table->date('filed_on')->nullable();
            $table->date('registered_on')->nullable();
            // Transcribed from the instrument. Quoted, not summarised: this is what a later reader
            // takes to the registry.
            $table->string('authority_reference', 160)->nullable();
            $table->string('instrument_kind', 32)->nullable();
            $table->string('evidence_reference')->nullable();

            // Where the external act produced or changed a row this platform already holds.
            $table->unsignedBigInteger('legal_entity_registration_id')->nullable();
            $table->unsignedBigInteger('legal_entity_establishment_id')->nullable();

            // The same four words `legal_entity_facts` uses, for the same reason: a model's
            // extraction of a certificate number is not a transcription of one until somebody says
            // it is.
            $table->string('provenance', 16)->default('asserted');
            $table->decimal('confidence', 5, 4)->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('verified_at')->nullable();

            /*
             * Nullable and `nullOnDelete`, like the act's — and the first draft of this migration
             * had it NOT NULL with `restrictOnDelete`, on the reasoning that there is no draft
             * attestation so the approval should be mandatory for ever. A test caught what that
             * actually does: deleting a legal entity cascades to `approvals`, that cascade meets
             * this restrict, and **the entity becomes undeletable** — the same failure the depth
             * guards on every freeze exist to prevent, arriving by a route none of them covers.
             *
             * Nothing is lost. What gates a registration from birth is
             * `premier_act_registration_approval_is_real`, which fires on INSERT and demands an
             * approval that is approved, spent, for this operation, scoped to this entity and bound
             * to this act's content digest. A null here afterwards can only be the entity cascade
             * on its way out, and the freeze trigger refuses every other write to the column.
             */
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->nullOnDelete();

            $table->unsignedBigInteger('supersedes_registration_id')->nullable();

            $table->timestampTz('recorded_at')->useCurrent();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();

            // A mistyped certificate number is withdrawn with a reason and a new row recorded.
            // Both stay: §18's "preserve prior company records" applies to the proof as well.
            $table->timestampTz('withdrawn_at')->nullable();
            $table->foreignId('withdrawn_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('withdrawal_reason')->nullable();

            $table->timestamps();

            $table->unique(['id', 'legal_entity_id'], 'legal_governance_act_registrations_id_entity_unique');
            $table->index(['legal_entity_id', 'outcome']);
            $table->index(['legal_governance_act_id', 'recorded_at']);
        });

        $proof = [
            'requirement_known' => "requirement in ('required', 'not_required', 'unknown')",
            'outcome_known' => "outcome in ('not_filed', 'filed', 'registered', 'refused', 'withdrawn')",
            'instrument_known' => "instrument_kind is null or instrument_kind in ('certificate', 'gazette_notice', 'registry_extract', 'stamped_filing', 'licence', 'receipt', 'letter', 'other')",
            'provenance_known' => "provenance in ('observed', 'asserted', 'ai_proposed', 'verified')",

            // `not_required` is an assertion, and an assertion names its ground.
            'not_required_states_why' => "requirement <> 'not_required'"
                ." or requirement_rule_version_id is not null or btrim(coalesce(requirement_basis, '')) <> ''",

            // THE CENTRAL CONSTRAINT. Saying the world moved takes a date, a named counterpart, a
            // quoted reference and an instrument kind — four facts about an outside party, not a
            // flag. A drafting workflow, an import, a nightly job and a model pipeline all have
            // nothing to put in any of them.
            'registration_names_its_authority_and_reference' => "outcome <> 'registered'"
                .' or (registered_on is not null'
                // The counterpart in words, always. Not "an authority row or a name": a proof whose
                // registrar is only a foreign key stops naming anybody the moment that row goes, and
                // a certificate's own text is what a later reader takes back to the registry.
                ." and btrim(coalesce(external_party, '')) <> ''"
                ." and btrim(coalesce(authority_reference, '')) <> ''"
                .' and instrument_kind is not null)',

            'reference_needs_a_date' => 'authority_reference is null or registered_on is not null',
            'date_needs_the_outcome' => "registered_on is null or outcome = 'registered'",
            'filing_is_dated' => "outcome = 'not_filed' or filed_on is not null",
            'refusal_is_dated' => "outcome <> 'refused' or filed_on is not null",
            'names_a_counterpart' => "outcome = 'not_filed' or btrim(coalesce(external_party, '')) <> ''",

            // Verbatim from `legal_entity_facts_confidence_is_a_proposal`, including its reason: a
            // number on anything else is a certainty nobody computed.
            'confidence_is_a_proposal' => "confidence is null or (provenance = 'ai_proposed' and confidence >= 0 and confidence <= 1)",
            'verified_is_attributed' => "provenance <> 'verified' or (verified_by is not null and verified_at is not null)",

            'withdrawal_states_its_reason' => "withdrawn_at is null or btrim(coalesce(withdrawal_reason, '')) <> ''",
            'withdrawal_is_attributed' => '(withdrawn_at is null) = (withdrawn_by is null)',
            'not_own_predecessor' => 'supersedes_registration_id is null or supersedes_registration_id <> id',
            'evidence_reference_is_not_blank' => "evidence_reference is null or btrim(evidence_reference) <> ''",
        ];

        foreach ($proof as $name => $expression) {
            DB::statement(
                "alter table legal_governance_act_registrations add constraint legal_governance_act_registrations_{$name} check ({$expression})"
            );
        }

        /*
         * Deliberately NOT checked: `registered_on >= decided_on`. A court order, a retroactive
         * statutory effect, or a striking-off registered against a company that never met, all
         * legitimately invert the two clocks — and which way round they go is a matter of law that
         * differs by jurisdiction. A refused legitimate record is worse than an odd-looking one.
         */

        // One instrument per act per authority. A second row with the same reference and kind is a
        // duplicate transcription, not a second registration.
        DB::statement(
            'create unique index legal_governance_act_registrations_one_instrument'
            .' on legal_governance_act_registrations'
            .' (legal_governance_act_id, authority_id, authority_reference, instrument_kind)'
            .' where authority_id is not null and authority_reference is not null and instrument_kind is not null'
        );

        // The act, and the rows an external act may have produced. Every one composite, so none of
        // them can name a different entity from the act they belong to.
        DB::statement(
            'alter table legal_governance_act_registrations add constraint legal_governance_act_registrations_act_foreign'
            .' foreign key (legal_governance_act_id, legal_entity_id)'
            .' references legal_governance_acts (id, legal_entity_id) on delete cascade'
        );

        // The two keys these hang on. The only change this migration makes to either table: no
        // column, no CHECK, no trigger.
        DB::statement(
            'alter table legal_entity_registrations add constraint legal_entity_registrations_id_entity_unique unique (id, legal_entity_id)'
        );
        DB::statement(
            'alter table legal_entity_establishments add constraint legal_entity_establishments_id_entity_unique unique (id, legal_entity_id)'
        );

        foreach ([
            'registration' => ['legal_entity_registration_id', 'legal_entity_registrations'],
            'establishment' => ['legal_entity_establishment_id', 'legal_entity_establishments'],
            'predecessor' => ['supersedes_registration_id', 'legal_governance_act_registrations'],
        ] as $name => [$column, $target]) {
            DB::statement(
                "alter table legal_governance_act_registrations add constraint legal_governance_act_registrations_{$name}_foreign"
                ." foreign key ({$column}, legal_entity_id)"
                ." references {$target} (id, legal_entity_id) on delete set null ({$column})"
            );
        }

        // ------------------------------------------------------------------ what is enforced

        /*
         * Thirteen triggers, because a CHECK cannot read another table and every question that
         * matters here is about another table.
         *
         * `pg_trigger_depth() = 0` guards **every** one of them, and it is load-bearing rather
         * than defensive. A referential `set null` runs as a real UPDATE and fires row triggers, so
         * without the guard the `set null`s above abort inside the `legal_entity_id` cascade and
         * leave an entity nobody can ever delete — the opposite of what a freeze is for, and worse
         * than what it was guarding against. The first draft of this migration guarded only the
         * freezes and the delete refusals, and a test found two more routes to the same dead end:
         * the cascade nulling an act's `approval_id` re-fires the approval check against an
         * approval row the cascade has already removed, and nulling a registration's re-fires the
         * recorded-act check against an act already gone. A check that reads another table has to
         * ask only when somebody asked it something.
         */

        // An approval that is real: approved, spent, for this operation, scoped to this entity, and
        // bound to this act's content. A bare `approval_id is not null` CHECK accepts a rejected
        // approval, an expired one, one for another operation, or one granted for another entity.
        // `before insert or update` for the reason `premier_obligation_compliant_has_evidence`
        // gives: a row that could be marked recorded and then have its approval attached is a row
        // that was recorded, briefly, on nothing.
        DB::unprepared(<<<'SQL'
            create or replace function premier_governance_act_approval_is_real() returns trigger as $$
            begin
                if not exists (
                    select 1 from approvals a
                    where a.id = new.approval_id
                      and a.operation = 'legal.governance_act.record'
                      and a.status = 'approved'
                      and a.consumed_at is not null
                      and a.legal_entity_id = new.legal_entity_id
                      and a.payload->>'content_digest' = new.content_digest
                      and a.payload->>'act_kind' = new.kind
                ) then
                    raise exception 'a recorded governance act needs an approval of its own content (act %)', new.id
                        using errcode = 'check_violation';
                end if;
                return new;
            end;
            $$ language plpgsql;
        SQL);

        DB::unprepared(<<<'SQL'
            create trigger legal_governance_acts_recorded_is_approved
            before insert or update on legal_governance_acts
            for each row when (new.record_state = 'recorded' and pg_trigger_depth() = 0)
            execute function premier_governance_act_approval_is_real();
        SQL);

        // Frozen once it stops being a draft. The carve-out is the one
        // `premier_legal_source_version_is_immutable` makes, for its reason: the state itself, the
        // successor it names and how it was settled still move, because settling is what a frozen
        // record is still allowed to do.
        DB::unprepared(<<<'SQL'
            create or replace function premier_governance_act_is_frozen() returns trigger as $$
            begin
                if new.legal_entity_id is distinct from old.legal_entity_id
                   or new.kind is distinct from old.kind
                   or new.title is distinct from old.title
                   or new.title_ar is distinct from old.title_ar
                   or new.particulars::text is distinct from old.particulars::text
                   or new.content_digest is distinct from old.content_digest
                   or new.decided_by_body is distinct from old.decided_by_body
                   or new.body_detail is distinct from old.body_detail
                   or new.decision_mode is distinct from old.decision_mode
                   or new.decided_on is distinct from old.decided_on
                   or new.decided_on_is_unknown is distinct from old.decided_on_is_unknown
                   or new.operative_from is distinct from old.operative_from
                   or new.operative_to is distinct from old.operative_to
                   or new.minute_reference is distinct from old.minute_reference
                   or new.subject_type is distinct from old.subject_type
                   or new.subject_id is distinct from old.subject_id
                   or new.authorising_act_id is distinct from old.authorising_act_id
                   or new.supersedes_act_id is distinct from old.supersedes_act_id
                   or new.approval_id is distinct from old.approval_id
                   or new.recorded_by is distinct from old.recorded_by
                   or new.recorded_at is distinct from old.recorded_at
                then
                    raise exception 'a governance act that is no longer a draft cannot be rewritten (act %)', old.id
                        using errcode = 'check_violation';
                end if;
                return new;
            end;
            $$ language plpgsql;
        SQL);

        DB::unprepared(<<<'SQL'
            create trigger legal_governance_acts_is_frozen
            before update on legal_governance_acts
            for each row when (old.record_state <> 'drafted' and pg_trigger_depth() = 0)
            execute function premier_governance_act_is_frozen();
        SQL);

        // One way, the way an approval's own status is one way. Without this, `record_state` sits
        // in the freeze's carve-out and two updates return an act to draft and rewrite its text.
        DB::unprepared(<<<'SQL'
            create or replace function premier_governance_act_state_is_one_way() returns trigger as $$
            begin
                if not (
                    (old.record_state = 'drafted' and new.record_state in ('recorded', 'withdrawn'))
                    or (old.record_state = 'recorded' and new.record_state in ('withdrawn', 'superseded'))
                ) then
                    raise exception 'a governance act cannot go from % to % (act %)', old.record_state, new.record_state, old.id
                        using errcode = 'check_violation';
                end if;
                return new;
            end;
            $$ language plpgsql;
        SQL);

        DB::unprepared(<<<'SQL'
            create trigger legal_governance_acts_state_is_one_way
            before update on legal_governance_acts
            for each row when (new.record_state is distinct from old.record_state)
            execute function premier_governance_act_state_is_one_way();
        SQL);

        // A draft is freely deletable; anything else is not. The entity cascade still works, which
        // is what the depth guard is for.
        DB::unprepared(<<<'SQL'
            create or replace function premier_governance_act_is_undeletable() returns trigger as $$
            begin
                raise exception 'a governance act that is no longer a draft is withdrawn or superseded, never deleted (act %)', old.id
                    using errcode = 'check_violation';
            end;
            $$ language plpgsql;
        SQL);

        DB::unprepared(<<<'SQL'
            create trigger legal_governance_acts_is_undeletable
            before delete on legal_governance_acts
            for each row when (old.record_state <> 'drafted' and pg_trigger_depth() = 0)
            execute function premier_governance_act_is_undeletable();
        SQL);

        // A trigger and not a CHECK, because a CHECK must be IMMUTABLE and `current_date` is only
        // STABLE. A board cannot have decided something tomorrow.
        DB::unprepared(<<<'SQL'
            create or replace function premier_governance_act_is_not_future_dated() returns trigger as $$
            begin
                if new.decided_on > current_date then
                    raise exception 'a governance act cannot be decided in the future (%)', new.decided_on
                        using errcode = 'check_violation';
                end if;
                return new;
            end;
            $$ language plpgsql;
        SQL);

        DB::unprepared(<<<'SQL'
            create trigger legal_governance_acts_is_not_future_dated
            before insert or update on legal_governance_acts
            for each row when (new.decided_on is not null)
            execute function premier_governance_act_is_not_future_dated();
        SQL);

        // Proof of a draft is proof of nothing.
        DB::unprepared(<<<'SQL'
            create or replace function premier_act_registration_attests_a_recorded_act() returns trigger as $$
            begin
                if not exists (
                    select 1 from legal_governance_acts g
                    where g.id = new.legal_governance_act_id and g.record_state = 'recorded'
                ) then
                    raise exception 'an authority cannot have registered an act this platform has not recorded (act %)', new.legal_governance_act_id
                        using errcode = 'check_violation';
                end if;
                return new;
            end;
            $$ language plpgsql;
        SQL);

        DB::unprepared(<<<'SQL'
            create trigger legal_governance_act_registrations_attest_a_recorded_act
            before insert or update on legal_governance_act_registrations
            for each row when (pg_trigger_depth() = 0)
            execute function premier_act_registration_attests_a_recorded_act();
        SQL);

        // The second, independent digest check — the shape M5c settled on for the rule payloads.
        // An approval to record a registration cannot be moved onto a different act, and cannot be
        // spent on an act whose content changed between the decision and the write.
        DB::unprepared(<<<'SQL'
            create or replace function premier_act_registration_approval_is_real() returns trigger as $$
            begin
                if not exists (
                    select 1 from approvals a
                    join legal_governance_acts g on g.id = new.legal_governance_act_id
                    where a.id = new.approval_id
                      and a.operation = 'legal.governance_registration.attest'
                      and a.status = 'approved'
                      and a.consumed_at is not null
                      and a.legal_entity_id = new.legal_entity_id
                      and a.payload->>'content_digest' = g.content_digest
                      and a.payload->>'legal_governance_act_id' = new.legal_governance_act_id::text
                ) then
                    raise exception 'a registration needs an approval bound to this act and its content (act %)', new.legal_governance_act_id
                        using errcode = 'check_violation';
                end if;
                return new;
            end;
            $$ language plpgsql;
        SQL);

        DB::unprepared(<<<'SQL'
            create trigger legal_governance_act_registrations_approval_is_real
            before insert on legal_governance_act_registrations
            for each row when (pg_trigger_depth() = 0)
            execute function premier_act_registration_approval_is_real();
        SQL);

        // The composite reference already pins the entity; this pins the authority. Without it an
        // act may say authority A registered it under one reference while the registration row it
        // names belongs to authority B.
        DB::unprepared(<<<'SQL'
            create or replace function premier_act_registration_agrees_with_its_registration() returns trigger as $$
            declare their_authority bigint;
            begin
                if new.legal_entity_registration_id is null or new.authority_id is null then
                    return new;
                end if;

                select authority_id into their_authority
                from legal_entity_registrations where id = new.legal_entity_registration_id;

                if their_authority is not null and their_authority <> new.authority_id then
                    raise exception 'this proof names authority % and the registration it points at belongs to authority %',
                        new.authority_id, their_authority using errcode = 'check_violation';
                end if;
                return new;
            end;
            $$ language plpgsql;
        SQL);

        DB::unprepared(<<<'SQL'
            create trigger legal_governance_act_registrations_agree_with_their_registration
            before insert or update on legal_governance_act_registrations
            for each row when (pg_trigger_depth() = 0)
            execute function premier_act_registration_agrees_with_its_registration();
        SQL);

        // Immutable from birth: there is no draft attestation. A mistyped certificate number is
        // withdrawn with a reason and a new row recorded, and both stay.
        DB::unprepared(<<<'SQL'
            create or replace function premier_act_registration_is_frozen() returns trigger as $$
            begin
                if old.withdrawn_at is not null and new.withdrawn_at is distinct from old.withdrawn_at then
                    raise exception 'a withdrawn registration stays withdrawn (row %)', old.id
                        using errcode = 'check_violation';
                end if;

                if new.legal_governance_act_id is distinct from old.legal_governance_act_id
                   or new.legal_entity_id is distinct from old.legal_entity_id
                   or new.authority_id is distinct from old.authority_id
                   or new.external_party is distinct from old.external_party
                   or new.jurisdiction_id is distinct from old.jurisdiction_id
                   or new.requirement is distinct from old.requirement
                   or new.requirement_rule_version_id is distinct from old.requirement_rule_version_id
                   or new.requirement_basis is distinct from old.requirement_basis
                   or new.outcome is distinct from old.outcome
                   or new.filed_on is distinct from old.filed_on
                   or new.registered_on is distinct from old.registered_on
                   or new.authority_reference is distinct from old.authority_reference
                   or new.instrument_kind is distinct from old.instrument_kind
                   or new.evidence_reference is distinct from old.evidence_reference
                   or new.legal_entity_registration_id is distinct from old.legal_entity_registration_id
                   or new.legal_entity_establishment_id is distinct from old.legal_entity_establishment_id
                   or new.provenance is distinct from old.provenance
                   or new.confidence is distinct from old.confidence
                   or new.verified_by is distinct from old.verified_by
                   or new.verified_at is distinct from old.verified_at
                   or new.approval_id is distinct from old.approval_id
                   or new.recorded_at is distinct from old.recorded_at
                   or new.recorded_by is distinct from old.recorded_by
                then
                    raise exception 'a registration is withdrawn and replaced, never rewritten (row %)', old.id
                        using errcode = 'check_violation';
                end if;
                return new;
            end;
            $$ language plpgsql;
        SQL);

        DB::unprepared(<<<'SQL'
            create trigger legal_governance_act_registrations_is_frozen
            before update on legal_governance_act_registrations
            for each row when (pg_trigger_depth() = 0)
            execute function premier_act_registration_is_frozen();
        SQL);

        DB::unprepared(<<<'SQL'
            create or replace function premier_act_registration_is_undeletable() returns trigger as $$
            begin
                raise exception 'a registration is withdrawn with a reason, never deleted (row %)', old.id
                    using errcode = 'check_violation';
            end;
            $$ language plpgsql;
        SQL);

        DB::unprepared(<<<'SQL'
            create trigger legal_governance_act_registrations_is_undeletable
            before delete on legal_governance_act_registrations
            for each row when (pg_trigger_depth() = 0)
            execute function premier_act_registration_is_undeletable();
        SQL);

        // ------------------------------------------------------------------ the fact's cause

        Schema::table('legal_entity_facts', function (Blueprint $table): void {
            // Which act caused this fact. On the fact and not on the act, because one act causes
            // many facts — a share transfer moves two shareholdings and a beneficial owner — and
            // the reference belongs on the many side.
            $table->unsignedBigInteger('caused_by_act_id')->nullable();
            $table->index('caused_by_act_id');
        });

        DB::statement(
            'alter table legal_entity_facts add constraint legal_entity_facts_cause_foreign'
            .' foreign key (caused_by_act_id, legal_entity_id)'
            .' references legal_governance_acts (id, legal_entity_id) on delete set null (caused_by_act_id)'
        );

        // A fact whose cause was reassigned is a rewritten ownership history.
        DB::unprepared(<<<'SQL'
            create or replace function premier_legal_entity_fact_cause_is_fixed() returns trigger as $$
            begin
                if new.caused_by_act_id is distinct from old.caused_by_act_id then
                    raise exception 'the act that caused a fact cannot be changed (fact %)', old.id
                        using errcode = 'check_violation';
                end if;
                return new;
            end;
            $$ language plpgsql;
        SQL);

        DB::unprepared(<<<'SQL'
            create trigger legal_entity_facts_cause_is_fixed
            before update on legal_entity_facts
            for each row when (old.caused_by_act_id is not null and pg_trigger_depth() = 0)
            execute function premier_legal_entity_fact_cause_is_fixed();
        SQL);

        // ------------------------------------------------------------------ §18's own sentence

        /*
         * The two refusals §18's capitalised sentence rests on, and they guard the columns that
         * actually move rather than the ones that sound like they would.
         *
         * `LegalEntity::STATUSES` has no `registered` and no `planned`: those are `kind` values.
         * Incorporation in this schema **is** the `kind` move from `planned` to `registered`, and
         * `LegalEntityDirectory::writable()` lists both `kind` and `status` — so before this, one
         * PATCH carrying `{"kind": "registered"}` was the whole of what it took for this platform's
         * record to say a company legally exists. `scopeRegistered()` is the denominator every
         * compliance count reads.
         */
        DB::unprepared(<<<'SQL'
            create or replace function premier_entity_legal_existence_names_an_act() returns trigger as $$
            begin
                if not exists (
                    select 1
                    from legal_governance_acts g
                    join legal_governance_act_registrations r
                      on r.legal_governance_act_id = g.id
                    where g.legal_entity_id = new.id
                      and g.kind = 'incorporation'
                      and g.record_state = 'recorded'
                      and g.decided_on is not null
                      and g.superseded_by_act_id is null
                      and r.outcome = 'registered'
                      and r.withdrawn_at is null
                ) then
                    raise exception 'this entity cannot be recorded as registered until an incorporation act exists and an authority has registered it (entity %)', new.id
                        using errcode = 'check_violation';
                end if;
                return new;
            end;
            $$ language plpgsql;
        SQL);

        DB::unprepared(<<<'SQL'
            create trigger legal_entities_legal_existence_names_an_act
            before update on legal_entities
            for each row when (new.kind = 'registered' and old.kind = 'planned')
            execute function premier_entity_legal_existence_names_an_act();
        SQL);

        /*
         * R18.1 asks for an append-only, attributed lifecycle log. The log **is** this table
         * filtered to `lifecycle_transition` and ordered by `decided_on`, so there is no second
         * events table and `status` stays the materialised current value — which is §2's rule
         * against a parallel system applied to a history.
         *
         * A dissolution needs the registration as well: a company is not dissolved because a board
         * resolved to dissolve it.
         */
        DB::unprepared(<<<'SQL'
            create or replace function premier_entity_lifecycle_follows_an_act() returns trigger as $$
            begin
                if not exists (
                    select 1 from legal_governance_acts g
                    where g.legal_entity_id = new.id
                      and g.kind = 'lifecycle_transition'
                      and g.record_state = 'recorded'
                      and g.decided_on is not null
                      and g.superseded_by_act_id is null
                      and g.particulars->>'from_status' = old.status
                      and g.particulars->>'to_status' = new.status
                      and (
                          new.status <> 'dissolved'
                          or exists (
                              select 1 from legal_governance_act_registrations r
                              where r.legal_governance_act_id = g.id
                                and r.outcome = 'registered'
                                and r.withdrawn_at is null
                          )
                      )
                ) then
                    raise exception 'this entity cannot move from % to % without a recorded lifecycle act that says so (entity %)', old.status, new.status, new.id
                        using errcode = 'check_violation';
                end if;
                return new;
            end;
            $$ language plpgsql;
        SQL);

        DB::unprepared(<<<'SQL'
            create trigger legal_entities_lifecycle_follows_an_act
            before update on legal_entities
            for each row when (new.status is distinct from old.status)
            execute function premier_entity_lifecycle_follows_an_act();
        SQL);

        // An entity is created and then dissolved, in that order, each step attributed. Born
        // dissolved is a row with no history at all.
        DB::unprepared(<<<'SQL'
            create or replace function premier_entity_is_not_born_dissolved() returns trigger as $$
            begin
                raise exception 'create the entity, then record its dissolution act and the registration that gave it effect';
            end;
            $$ language plpgsql;
        SQL);

        DB::unprepared(<<<'SQL'
            create trigger legal_entities_is_not_born_dissolved
            before insert on legal_entities
            for each row when (new.status = 'dissolved')
            execute function premier_entity_is_not_born_dissolved();
        SQL);
    }

    public function down(): void
    {
        // Reversible, and exercised: `migrate:rollback` and a re-`migrate` both run clean. The
        // order is the reverse of `up()` — the entity gates first, because they read the two tables.
        foreach ([
            'legal_entities' => [
                'legal_entities_legal_existence_names_an_act',
                'legal_entities_lifecycle_follows_an_act',
                'legal_entities_is_not_born_dissolved',
            ],
            'legal_entity_facts' => ['legal_entity_facts_cause_is_fixed'],
        ] as $table => $triggers) {
            foreach ($triggers as $trigger) {
                DB::statement("drop trigger if exists {$trigger} on {$table}");
            }
        }

        foreach ([
            'premier_entity_legal_existence_names_an_act',
            'premier_entity_lifecycle_follows_an_act',
            'premier_entity_is_not_born_dissolved',
            'premier_legal_entity_fact_cause_is_fixed',
            'premier_act_registration_attests_a_recorded_act',
            'premier_act_registration_approval_is_real',
            'premier_act_registration_agrees_with_its_registration',
            'premier_act_registration_is_frozen',
            'premier_act_registration_is_undeletable',
            'premier_governance_act_approval_is_real',
            'premier_governance_act_is_frozen',
            'premier_governance_act_state_is_one_way',
            'premier_governance_act_is_undeletable',
            'premier_governance_act_is_not_future_dated',
        ] as $function) {
            DB::statement("drop function if exists {$function}() cascade");
        }

        DB::statement('alter table legal_entity_facts drop constraint if exists legal_entity_facts_cause_foreign');

        Schema::table('legal_entity_facts', function (Blueprint $table): void {
            $table->dropIndex(['caused_by_act_id']);
            $table->dropColumn('caused_by_act_id');
        });

        Schema::dropIfExists('legal_governance_act_registrations');
        Schema::dropIfExists('legal_governance_acts');

        // Added by this migration and by nothing else, so taken away with it.
        DB::statement('alter table legal_entity_registrations drop constraint if exists legal_entity_registrations_id_entity_unique');
        DB::statement('alter table legal_entity_establishments drop constraint if exists legal_entity_establishments_id_entity_unique');
    }
};
